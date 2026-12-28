<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Digitado;
use App\Core\Entrada;
use App\Core\Flash;
use App\Core\Paleta;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PdoCategoryRepository;

final class CategoryController
{
    private const TIPOS = ['fixo' => 'Despesa fixa', 'variavel' => 'Gasto variável', 'receita' => 'Receita'];

    public function __construct(private readonly PdoCategoryRepository $categorias) {}

    public function index(): void
    {
        $userId = $this->autenticar();

        Response::view('categorias', [
            'csrf' => Csrf::token(),
            'categorias' => $this->categorias->doUsuario($userId, null, true),
            'tipos' => self::TIPOS,
            'cores' => Paleta::CATEGORICAS,
            'corNeutra' => Paleta::NEUTRA,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);

        $nome = Entrada::texto($request->input('nome'), 100);
        $tipo = (string) $request->input('tipo');
        $cor = Paleta::ouPadrao((string) $request->input('cor'));
        $erros = [];

        if ($nome === null) {
            $erros[] = 'Informe o nome da categoria.';
        }
        if (!isset(self::TIPOS[$tipo])) {
            $erros[] = 'Escolha um tipo válido para a categoria.';
        }
        if ($nome !== null && isset(self::TIPOS[$tipo]) && $this->categorias->nomeJaUsado($userId, $nome, $tipo)) {
            $erros[] = 'Você já tem uma categoria "' . $nome . '" desse tipo.';
        }

        if ($erros !== []) {
            Flash::erros($erros);

            Digitado::guardar([
                'nome' => $request->input('nome'),
                'tipo' => $request->input('tipo'),
                'cor' => $request->input('cor'),
            ]);
            Response::redirect('/categorias');
        }

        $this->categorias->criar($userId, (string) $nome, $tipo, $cor);
        Flash::sucesso('Categoria criada.');
        Response::redirect('/categorias');
    }

    public function update(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);
        $id = (int) $request->input('id');
        $categoria = $this->categorias->porId($userId, $id);

        if ($categoria === null) {
            Flash::erro('Categoria não encontrada.');
            Response::redirect('/categorias');
        }

        $nome = Entrada::texto($request->input('nome'), 100);
        $cor = Paleta::ouPadrao((string) $request->input('cor'));

        if ($nome === null) {
            Flash::erro('Informe o nome da categoria.');
            Response::redirect('/categorias');
        }

        // O tipo não entra aqui de propósito: lançamentos e despesas fixas já
        // existentes contam com ele para saber se são fixos ou variáveis.
        if ($this->categorias->nomeJaUsado($userId, $nome, (string) $categoria['tipo'], $id)) {
            Flash::erro('Você já tem outra categoria "' . $nome . '" desse tipo.');
            Response::redirect('/categorias');
        }

        $this->categorias->atualizar($userId, $id, $nome, $cor);
        Flash::sucesso('Categoria atualizada.');
        Response::redirect('/categorias');
    }

    public function archive(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);
        $arquivar = (bool) $request->input('arquivar');

        if ($this->categorias->definirArquivada($userId, (int) $request->input('id'), $arquivar)) {
            Flash::sucesso($arquivar
                ? 'Categoria arquivada. Ela some dos formulários, mas o histórico fica intacto.'
                : 'Categoria reativada.');
        } else {
            Flash::erro('Categoria não encontrada.');
        }

        Response::redirect('/categorias');
    }

    public function destroy(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);
        $id = (int) $request->input('id');
        $emUso = $this->categorias->emUso($userId, $id);

        // Excluir só vale para categoria sem nenhum uso. Com histórico, o
        // caminho é arquivar — apagar reescreveria meses já fechados.
        if ($emUso > 0) {
            Flash::erro("Esta categoria tem {$emUso} registro(s) ligados a ela. Arquive em vez de excluir, para não alterar o histórico.");
            Response::redirect('/categorias');
        }

        if ($this->categorias->excluir($userId, $id)) {
            Flash::sucesso('Categoria excluída.');
        } else {
            Flash::erro('Categoria não encontrada.');
        }

        Response::redirect('/categorias');
    }

    private function autenticar(): int
    {
        AuthMiddleware::require();

        return (int) $_SESSION['user_id'];
    }

    private function iniciarEscrita(Request $request): int
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect('/categorias');
        }

        return (int) $_SESSION['user_id'];
    }
}

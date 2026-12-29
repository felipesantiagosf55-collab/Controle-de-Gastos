<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Digitado;
use App\Core\Entrada;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PdoCategoryRepository;
use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;
use App\Services\FechamentoMensalService;

final class GastoController
{
    public function __construct(
        private readonly PdoLancamentoRepository $lancamentos,
        private readonly PdoHistoricoRepository $historico,
        private readonly PdoCategoryRepository $categorias,
        private readonly FechamentoMensalService $closing
    ) {}

    public function store(Request $request): void
    {
        $userId = $this->iniciar($request);
        $dados = $this->validar($request, $userId);

        if ($dados !== null) {
            $this->lancamentos->adicionarGasto($userId, $dados['categoria'], $dados['descricao'], $dados['valor'], $dados['data']);
            Flash::sucesso('Gasto adicionado.');
        }

        // De volta ao formulário, não ao topo. O formulário fica depois do
        // saldo e dos dois gráficos — 1,2 telas abaixo no celular —, então sem
        // a âncora quem lança cinco compras de uma nota rola isso cinco vezes.
        // Vale igual no erro: a mensagem fala do formulário, e ela precisa
        // aparecer com ele à vista.
        Response::redirect('/dashboard#novo-gasto');
    }

    public function update(Request $request): void
    {
        $userId = $this->iniciar($request);
        $gasto = $this->gastoEditavel($userId, (int) $request->input('id'));
        $dados = $this->validar($request, $userId);

        if ($dados !== null) {
            $this->lancamentos->atualizarGasto(
                $userId,
                (int) $gasto['id'],
                $dados['categoria'],
                $dados['descricao'],
                $dados['valor'],
                $dados['data']
            );
            Flash::sucesso('Gasto atualizado.');
        }

        Response::redirect('/dashboard');
    }

    public function destroy(Request $request): void
    {
        $userId = $this->iniciar($request);
        $gasto = $this->gastoEditavel($userId, (int) $request->input('id'));

        $this->lancamentos->excluirGasto($userId, (int) $gasto['id']);
        Flash::sucesso('Gasto excluído.');

        Response::redirect('/dashboard');
    }

    /** Autentica, valida o CSRF e só então deixa qualquer escrita acontecer. */
    private function iniciar(Request $request): int
    {
        AuthMiddleware::require();

        // O token é conferido ANTES do fechamento mensal. Na versão anterior o
        // fechamento (que escreve no banco) rodava antes da validação.
        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect('/dashboard');
        }

        $userId = (int) $_SESSION['user_id'];
        $this->closing->executar($userId);

        return $userId;
    }

    /** @return array<string, mixed> */
    private function gastoEditavel(int $userId, int $id): array
    {
        $gasto = $this->lancamentos->acharGastoVariavel($userId, $id);

        if ($gasto === null) {
            Flash::erro('Gasto não encontrado, ou é um lançamento de despesa fixa — esse se edita na tela de despesas fixas.');
            Response::redirect('/dashboard');
        }

        if ((int) $gasto['mes_fechado'] === 1) {
            Flash::erro('O mês ' . $gasto['mes'] . ' já foi fechado no histórico e não pode mais ser alterado.');
            Response::redirect('/dashboard');
        }

        return $gasto;
    }

    /** @return array{categoria: int, descricao: string, valor: float, data: string}|null */
    private function validar(Request $request, int $userId): ?array
    {
        $erros = [];

        $descricao = Entrada::texto($request->input('descricao'));
        if ($descricao === null) {
            $erros[] = 'Informe a descrição do gasto.';
        }

        $valor = Entrada::dinheiro($request->input('valor'));
        if ($valor === null) {
            $erros[] = 'Informe um valor maior que zero, por exemplo 123,45.';
        }

        $categoria = (int) $request->input('categoria_id');
        if (!$this->categorias->pertenceAoUsuario($userId, $categoria, 'variavel')) {
            $erros[] = 'Escolha uma categoria de gasto variável.';
        }

        $data = Entrada::data($request->input('data', date('Y-m-d')));
        if ($data === null) {
            $erros[] = 'Informe uma data válida.';
        } elseif ($this->historico->mesEstaFechado($userId, substr($data, 0, 7))) {
            $erros[] = 'O mês ' . \App\Core\Mes::porExtenso(substr($data, 0, 7))
                . ' já foi fechado. Reabra ele no histórico para lançar nele.';
        }

        if ($erros !== []) {
            Flash::erros($erros);

            // O que a pessoa digitou volta com ela. Vai o valor CRU, não o
            // normalizado: se ela escreveu "abc" no valor, é "abc" que precisa
            // reaparecer, senão a mensagem aponta para um campo que já não
            // mostra o problema. Lista de permissão, campo a campo.
            Digitado::guardar([
                'categoria_id' => $request->input('categoria_id'),
                'descricao' => $request->input('descricao'),
                'valor' => $request->input('valor'),
                'data' => $request->input('data'),
            ]);

            return null;
        }

        /** @var string $descricao */
        /** @var float $valor */
        /** @var string $data */
        return ['categoria' => $categoria, 'descricao' => $descricao, 'valor' => $valor, 'data' => $data];
    }
}

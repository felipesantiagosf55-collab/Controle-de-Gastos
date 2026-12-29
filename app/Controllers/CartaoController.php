<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\CicloDeFatura;
use App\Core\CompetenciaDaFatura;
use App\Core\Csrf;
use App\Core\Digitado;
use App\Core\Entrada;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\PdoCartaoRepository;

final class CartaoController
{
    private const TAMANHO_DO_NOME = 60;

    public function __construct(private readonly PdoCartaoRepository $cartoes) {}

    public function index(): void
    {
        AuthMiddleware::require();
        $userId = (int) $_SESSION['user_id'];

        // O ciclo é calculado na hora, nunca guardado: guardar uma data de
        // fechamento no banco a deixaria velha no dia seguinte.
        $cartoes = array_map(
            static fn (array $cartao): array => $cartao + [
                'ciclo' => CicloDeFatura::de(
                    (int) $cartao['dia_fechamento'],
                    (int) $cartao['dia_vencimento']
                ),
            ],
            $this->cartoes->doUsuario($userId)
        );

        Response::view('cartoes', [
            'csrf' => Csrf::token(),
            'cartoes' => $cartoes,
        ]);
    }

    public function store(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);

        $nome = Entrada::texto($request->input('nome'), self::TAMANHO_DO_NOME);
        $fechamento = $this->dia($request->input('dia_fechamento'));
        $vencimento = $this->dia($request->input('dia_vencimento'));
        $competencia = $this->competencia($request->input('competencia'));
        $erros = $this->conferir($nome, $fechamento, $vencimento);

        if ($nome !== null && $this->cartoes->nomeJaUsado($userId, $nome)) {
            $erros[] = 'Você já tem um cartão chamado "' . $nome . '".';
        }

        if ($erros !== []) {
            Flash::erros($erros);

            Digitado::guardar([
                'nome' => $request->input('nome'),
                'dia_fechamento' => $request->input('dia_fechamento'),
                'dia_vencimento' => $request->input('dia_vencimento'),
                'competencia' => $request->input('competencia'),
            ]);
            Response::redirect('/cartoes');
        }

        $this->cartoes->criar($userId, (string) $nome, (int) $fechamento, (int) $vencimento, $competencia);
        Flash::sucesso('Cartão cadastrado.');
        Response::redirect('/cartoes');
    }

    public function update(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);
        $id = (int) $request->input('id');

        // A existência é conferida aqui, e não pelo retorno do UPDATE: salvar
        // sem mudar nada afeta zero linhas, e isso não é "não encontrado".
        if ($this->cartoes->porId($userId, $id) === null) {
            Flash::erro('Cartão não encontrado.');
            Response::redirect('/cartoes');
        }

        $nome = Entrada::texto($request->input('nome'), self::TAMANHO_DO_NOME);
        $fechamento = $this->dia($request->input('dia_fechamento'));
        $vencimento = $this->dia($request->input('dia_vencimento'));
        $competencia = $this->competencia($request->input('competencia'));
        $erros = $this->conferir($nome, $fechamento, $vencimento);

        if ($nome !== null && $this->cartoes->nomeJaUsado($userId, $nome, $id)) {
            $erros[] = 'Você já tem outro cartão chamado "' . $nome . '".';
        }

        if ($erros !== []) {
            Flash::erros($erros);
            Response::redirect('/cartoes');
        }

        $this->cartoes->atualizar($userId, $id, (string) $nome, (int) $fechamento, (int) $vencimento, $competencia);
        Flash::sucesso('Cartão atualizado.');
        Response::redirect('/cartoes');
    }

    public function toggle(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);
        $id = (int) $request->input('id');
        $ativar = (bool) $request->input('ativar');

        if ($this->cartoes->porId($userId, $id) === null) {
            Flash::erro('Cartão não encontrado.');
            Response::redirect('/cartoes');
        }

        $this->cartoes->definirAtivo($userId, $id, $ativar);
        Flash::sucesso($ativar
            ? 'Cartão reativado.'
            : 'Cartão desativado. Ele para de avisar, mas continua cadastrado.');
        Response::redirect('/cartoes');
    }

    public function destroy(Request $request): void
    {
        $userId = $this->iniciarEscrita($request);

        if ($this->cartoes->excluir($userId, (int) $request->input('id'))) {
            Flash::sucesso('Cartão excluído.');
        } else {
            Flash::erro('Cartão não encontrado.');
        }

        Response::redirect('/cartoes');
    }

    /** @return list<string> */
    private function conferir(?string $nome, ?int $fechamento, ?int $vencimento): array
    {
        $erros = [];

        if ($nome === null) {
            $erros[] = 'Dê um nome ao cartão, como "Nubank" ou "Mercado Pago".';
        }
        if ($fechamento === null) {
            $erros[] = 'O dia de fechamento precisa ser um número de 1 a 31.';
        }
        if ($vencimento === null) {
            $erros[] = 'O dia de vencimento precisa ser um número de 1 a 31.';
        }

        return $erros;
    }

    /** Dia do mês válido, ou null. */
    private function dia(mixed $valor): ?int
    {
        if (!is_numeric($valor)) {
            return null;
        }

        $dia = (int) $valor;

        return $dia >= 1 && $dia <= 31 ? $dia : null;
    }

    private function iniciarEscrita(Request $request): int
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            Flash::erro('A página ficou aberta tempo demais e o formulário expirou. Tente de novo.');
            Response::redirect('/cartoes');
        }

        return (int) $_SESSION['user_id'];
    }

    /**
     * Regra de pagamento do cartão, ou a mais comum quando vier qualquer coisa.
     *
     * Cai no padrão em vez de virar erro de validação: é uma lista fechada num
     * <select>, então valor fora dela não é usuário se enganando digitando —
     * é formulário adulterado, e aí o certo é o pedido seguir com o padrão
     * seguro em vez de ensinar quais valores existem.
     */
    private function competencia(mixed $valor): string
    {
        return CompetenciaDaFatura::regraValida($valor)
            ? (string) $valor
            : CompetenciaDaFatura::MES_DO_FECHAMENTO;
    }
}

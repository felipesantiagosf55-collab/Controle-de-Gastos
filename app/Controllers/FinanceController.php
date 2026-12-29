<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Digitado;
use App\Core\Entrada;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Mes;
use App\Core\Response;
use App\Repositories\PdoCategoryRepository;
use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoRendaRepository;
use App\Services\DespesaFixaService;
use App\Services\FechamentoMensalService;

final class FinanceController
{
    public function __construct(
        private readonly DespesaFixaService $despesasFixas,
        private readonly PdoRendaRepository $rendas,
        private readonly PdoHistoricoRepository $historico,
        private readonly PdoCategoryRepository $categorias,
        private readonly FechamentoMensalService $closing
    ) {}

    // --------------------------------------------------------- despesas fixas

    public function fixed(): void
    {
        $userId = $this->autenticar();

        Response::view('despesas-fixas', [
            'items' => $this->despesasFixas->listar($userId),
            'categories' => $this->categorias->doUsuario($userId, 'fixo'),
            'csrf' => Csrf::token(),
        ]);
    }

    public function saveFixed(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/despesas-fixas');
        $erros = [];

        $descricao = Entrada::texto($request->input('descricao'));
        if ($descricao === null) {
            $erros[] = 'Informe a descrição da despesa fixa.';
        }

        $valor = Entrada::dinheiro($request->input('valor'));
        if ($valor === null) {
            $erros[] = 'Informe um valor maior que zero, por exemplo 1.250,00.';
        }

        $dia = Entrada::inteiroEntre($request->input('dia_vencimento'), 1, 31);
        if ($dia === null) {
            $erros[] = 'O dia de vencimento precisa estar entre 1 e 31.';
        }

        $categoria = (int) $request->input('categoria_id');
        if (!$this->categorias->pertenceAoUsuario($userId, $categoria, 'fixo')) {
            $erros[] = 'Escolha uma categoria de despesa fixa.';
        }

        // Antes a validação era um if gigante sem else: falhando, nada era
        // salvo e nada era dito — o formulário voltava limpo, sem explicação.
        if ($erros !== []) {
            Flash::erros($erros);

            Digitado::guardar([
                'descricao' => $request->input('descricao'),
                'valor' => $request->input('valor'),
                'categoria_id' => $request->input('categoria_id'),
                'dia_vencimento' => $request->input('dia_vencimento'),
            ]);
            Response::redirect('/despesas-fixas');
        }

        $id = $request->input('id') !== null ? (int) $request->input('id') : null;
        $this->despesasFixas->salvar($userId, $id, $categoria, (string) $descricao, (float) $valor, (int) $dia, (bool) $request->input('ativo'));

        Flash::sucesso($id === null ? 'Despesa fixa cadastrada.' : 'Despesa fixa atualizada.');
        Response::redirect('/despesas-fixas');
    }

    public function deleteFixed(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/despesas-fixas');

        if ($this->despesasFixas->excluir($userId, (int) $request->input('id'))) {
            Flash::sucesso('Despesa fixa excluída. Os lançamentos de meses já fechados foram preservados.');
        } else {
            Flash::erro('Despesa fixa não encontrada.');
        }

        Response::redirect('/despesas-fixas');
    }

    // ------------------------------------------------------------------ renda

    public function income(): void
    {
        $userId = $this->autenticar();

        Response::view('renda', [
            'csrf' => Csrf::token(),
            'income' => $this->rendas->vigenteEm($userId),
            'incomes' => $this->rendas->doUsuario($userId),
            'hoje' => date('Y-m-d'),
        ]);
    }

    public function storeIncome(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/renda');
        $dados = $this->validarRenda($request);

        if ($dados !== null) {
            $this->rendas->criar($userId, $dados['valor'], $dados['vigente_desde']);
            Flash::sucesso('Renda registrada.');
        }

        Response::redirect('/renda');
    }

    public function updateIncome(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/renda');
        $dados = $this->validarRenda($request);

        if ($dados !== null) {
            if ($this->rendas->atualizar($userId, (int) $request->input('id'), $dados['valor'], $dados['vigente_desde'])) {
                Flash::sucesso('Renda atualizada.');
            } else {
                Flash::erro('Renda não encontrada.');
            }
        }

        Response::redirect('/renda');
    }

    public function deleteIncome(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/renda');

        if ($this->rendas->excluir($userId, (int) $request->input('id'))) {
            Flash::sucesso('Renda excluída.');
        } else {
            Flash::erro('Renda não encontrada.');
        }

        Response::redirect('/renda');
    }

    /** @return array{valor: float, vigente_desde: string}|null */
    private function validarRenda(Request $request): ?array
    {
        $erros = [];

        $valor = Entrada::dinheiro($request->input('valor'));
        if ($valor === null) {
            $erros[] = 'Informe um valor maior que zero, por exemplo 3.500,00.';
        }

        // A renda agora tem data de vigência editável. Antes era sempre hoje,
        // então não dava para registrar "meu salário mudou em janeiro".
        $vigenteDesde = Entrada::data($request->input('vigente_desde', date('Y-m-d')));
        if ($vigenteDesde === null) {
            $erros[] = 'Informe uma data de vigência válida.';
        }

        if ($erros !== []) {
            Flash::erros($erros);

            Digitado::guardar([
                'valor' => $request->input('valor'),
                'vigente_desde' => $request->input('vigente_desde'),
            ]);

            return null;
        }

        return ['valor' => (float) $valor, 'vigente_desde' => (string) $vigenteDesde];
    }

    // -------------------------------------------------------------- histórico

    public function history(): void
    {
        $userId = $this->autenticar();

        Response::view('historico', [
            'historico' => $this->historico->doUsuario($userId),
            'csrf' => Csrf::token(),
        ]);
    }

    /**
     * Destranca um mês fechado para aceitar lançamento de novo.
     *
     * Existe por causa da fatura de cartão: a que fecha dia 05 só existe no
     * dia 06, quando o mês que a paga já fechou sozinho. Reabrir é barato
     * porque o histórico é um retrato calculado — fechar de novo refaz a conta
     * inteira a partir dos lançamentos.
     */
    public function reabrir(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/historico');
        $mes = self::mesValido($request->input('mes'));

        if ($mes === null) {
            Flash::erro('Mês inválido.');
            Response::redirect('/historico');
        }

        if (!$this->historico->reabrir($userId, $mes)) {
            // Nem erro nem sucesso: ou o mês não é desta conta, ou já estava
            // aberto. Dizer qual dos dois não ajudaria em nada.
            Flash::erro('Esse mês não está fechado.');
            Response::redirect('/historico');
        }

        Flash::sucesso(Mes::porExtenso($mes) . ' foi reaberto e aceita lançamento de novo.');
        Response::redirect('/historico');
    }

    /** Fecha de novo, recalculando os totais a partir dos lançamentos. */
    public function refechar(Request $request): void
    {
        $userId = $this->iniciarEscrita($request, '/historico');
        $mes = self::mesValido($request->input('mes'));

        if ($mes === null) {
            Flash::erro('Mês inválido.');
            Response::redirect('/historico');
        }

        $this->closing->refecharMes($userId, $mes);

        Flash::sucesso(Mes::porExtenso($mes) . ' foi fechado com os valores recalculados.');
        Response::redirect('/historico');
    }

    /** 'AAAA-MM' ou nada: o valor vai direto para uma consulta por mês. */
    private static function mesValido(mixed $valor): ?string
    {
        if (!is_string($valor) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $valor) !== 1) {
            return null;
        }

        return $valor;
    }

    // ---------------------------------------------------------------- comuns

    private function autenticar(): int
    {
        AuthMiddleware::require();
        $userId = (int) $_SESSION['user_id'];
        $this->closing->executar($userId);

        return $userId;
    }

    private function iniciarEscrita(Request $request, string $voltarPara): int
    {
        AuthMiddleware::require();

        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect($voltarPara);
        }

        $userId = (int) $_SESSION['user_id'];
        $this->closing->executar($userId);

        return $userId;
    }
}

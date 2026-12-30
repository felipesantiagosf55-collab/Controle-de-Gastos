<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;

final class DashboardService
{
    public function __construct(
        private readonly PdoLancamentoRepository $lancamentos,
        private readonly PdoHistoricoRepository $historico
    ) {}

    /**
     * Dados do mês corrente.
     *
     * Saiu daqui o antigo 'saldoAtual', que chamava balance(): aquela consulta
     * somava "receita menos gasto" sobre lancamentos, mas nada no sistema jamais
     * grava tipo='receita' ali (renda mora na tabela rendas). O resultado era
     * sempre negativo, varria todos os lançamentos do usuário a cada carga da
     * página — e nem era exibido, porque a view calcula o saldo por conta.
     *
     * $mesPedido vem da URL (?mes=AAAA-MM) e é do usuário, então não se
     * confia nele: mesValido() devolve o mês corrente para qualquer coisa
     * fora do formato, inexistente no calendário ou no futuro.
     *
     * @return array{mes: string, mesFechado: bool, ehMesCorrente: bool,
     *               somenteLeitura: bool, mesAnterior: string|null,
     *               mesSeguinte: string|null, gastos: list<array<string, mixed>>,
     *               categoriaSugerida: int|null}
     */
    public function data(int $userId, ?string $mesPedido = null): array
    {
        $corrente = date('Y-m');
        $mes = self::mesValido($mesPedido, $corrente);
        $ehMesCorrente = $mes === $corrente;

        $anterior = self::somarMeses($mes, -1);
        $primeiro = $this->lancamentos->primeiroMes($userId);

        return [
            'mes' => $mes,
            'mesFechado' => $this->historico->mesEstaFechado($userId, $mes),

            'ehMesCorrente' => $ehMesCorrente,

            // Mês passado não se edita, esteja ou não fechado no histórico.
            // São coisas diferentes: fechar é um registro que o
            // FechamentoMensalService grava, e ele pode não ter rodado ainda.
            // "Já virou o mês" basta, e não depende de nada ter acontecido.
            'somenteLeitura' => !$ehMesCorrente,

            // Null esconde a seta. Para trás o limite é o lançamento mais
            // antigo (ver primeiroMes); para a frente, o mês corrente, porque
            // não há o que ver num mês que ainda não começou.
            'mesAnterior' => ($primeiro !== null && $anterior >= $primeiro) ? $anterior : null,
            'mesSeguinte' => $ehMesCorrente ? null : self::somarMeses($mes, 1),

            'gastos' => $this->lancamentos->doMes($userId, $mes),

            // Qual categoria já vem escolhida no formulário. Lançar as compras
            // de uma nota é lançar várias na mesma categoria seguidas; sem
            // isto, cada uma recomeça na primeira da lista.
            'categoriaSugerida' => $this->lancamentos->ultimaCategoriaUsada($userId),
        ];
    }

    /**
     * O mês pedido, se ele serve; senão, o corrente.
     *
     * Cai para o corrente em vez de dar erro, e sem redirecionar: um mês
     * inválido na URL só acontece quando alguém digita à mão, e o título da
     * página já diz em alto e bom som qual mês está na tela. Um erro para
     * isso seria cerimônia sem ganho.
     */
    private static function mesValido(?string $pedido, string $corrente): string
    {
        $pedido = trim((string) $pedido);

        if (preg_match('/^\d{4}-(?:0[1-9]|1[0-2])$/', $pedido) !== 1) {
            return $corrente;
        }

        // Mês futuro não: não há o que mostrar, e abriria caminho para
        // passear por milhares de meses vazios à frente.
        return $pedido > $corrente ? $corrente : $pedido;
    }

    /** "2027-01" + (-1) = "2026-12". Deixa o DateTimeImmutable virar o ano. */
    private static function somarMeses(string $mes, int $quantos): string
    {
        return (new \DateTimeImmutable($mes . '-01'))
            ->modify(($quantos >= 0 ? '+' : '-') . abs($quantos) . ' month')
            ->format('Y-m');
    }
}

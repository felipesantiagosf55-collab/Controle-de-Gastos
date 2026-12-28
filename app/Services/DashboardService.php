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
     * @return array{mes: string, mesFechado: bool, gastos: list<array<string, mixed>>,
     *               categoriaSugerida: int|null}
     */
    public function data(int $userId): array
    {
        $mes = date('Y-m');

        return [
            'mes' => $mes,
            'mesFechado' => $this->historico->mesEstaFechado($userId, $mes),
            'gastos' => $this->lancamentos->doMes($userId, $mes),

            // Qual categoria já vem escolhida no formulário. Lançar as compras
            // de uma nota é lançar várias na mesma categoria seguidas; sem
            // isto, cada uma recomeça na primeira da lista.
            'categoriaSugerida' => $this->lancamentos->ultimaCategoriaUsada($userId),
        ];
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\PdoLancamentoRepository;
use App\Repositories\PdoRendaRepository;
use DateTimeImmutable;

/**
 * Os números que os gráficos desenham.
 *
 * Fica num serviço porque a série mensal cruza lançamentos e rendas — nenhum
 * dos dois repositórios poderia produzi-la sozinho sem passar a conhecer a
 * tabela do outro.
 */
final class RelatorioService
{
    public function __construct(
        private readonly PdoLancamentoRepository $lancamentos,
        private readonly PdoRendaRepository $rendas
    ) {}

    /** @return list<array{nome: string, cor: string, total: float}> */
    public function gastoPorCategoria(int $userId, string $mes): array
    {
        return $this->lancamentos->totaisPorCategoria($userId, $mes);
    }

    /**
     * Renda e gasto de cada um dos últimos meses, do mais antigo ao mais novo.
     *
     * A lista de meses é montada aqui, e não tirada dos lançamentos, para que
     * um mês sem gasto apareça como zero em vez de sumir: um buraco na série
     * enganaria a leitura da tendência.
     *
     * @return list<array{mes: string, renda: float, gastos: float}>
     */
    public function evolucaoMensal(int $userId, int $quantidadeDeMeses = 6): array
    {
        $primeiro = (new DateTimeImmutable('first day of this month'))
            ->modify('-' . ($quantidadeDeMeses - 1) . ' months');

        $gastos = $this->lancamentos->totalPorMesDesde($userId, $primeiro->format('Y-m-d'));

        $serie = [];
        for ($i = 0; $i < $quantidadeDeMeses; $i++) {
            $mes = $primeiro->modify('+' . $i . ' months');
            $chave = $mes->format('Y-m');

            $serie[] = [
                'mes' => $chave,
                'renda' => $this->rendas->vigenteEm($userId, $mes->modify('last day of this month')->format('Y-m-d')),
                'gastos' => $gastos[$chave] ?? 0.0,
            ];
        }

        return $serie;
    }
}

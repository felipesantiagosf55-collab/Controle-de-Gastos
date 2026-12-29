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
     * Gasto por cartão no mês, com o que não é de cartão nenhum num grupo à parte.
     *
     * Devolve lista vazia quando nenhum cartão aparece no mês. Sem essa regra,
     * quem não usa cartão veria um bloco de uma linha só repetindo o total que
     * já está no topo da tela — e quem tem cartão mas não importou nada naquele
     * mês veria um bloco dizendo que 100% do gasto não é de cartão, o que é
     * verdade e é inútil.
     *
     * @return list<array{nome: string|null, total: float}>
     */
    public function gastoPorCartao(int $userId, string $mes): array
    {
        $totais = $this->lancamentos->totaisPorCartao($userId, $mes);

        foreach ($totais as $linha) {
            if ($linha['nome'] !== null) {
                return $totais;
            }
        }

        return [];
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

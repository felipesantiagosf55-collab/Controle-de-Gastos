<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\ImportacaoController;
use App\Services\ImportacaoService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Qual mês já vem escolhido na tela de importar, e quais dá para escolher.
 *
 * Nada aqui toca o banco: é decisão sobre o conteúdo do arquivo.
 */
final class MesDaFaturaTest extends TestCase
{
    /** @return array{data: string, descricao: string, valor: float, credito: bool} */
    private static function linha(string $data, bool $credito = false): array
    {
        return ['data' => $data, 'descricao' => 'X', 'valor' => 1.0, 'credito' => $credito];
    }

    /**
     * O caso real: fatura que fecha dia 05 tem um mês inteiro de dezembro
     * contra três dias de janeiro, e quem a paga é o salário de dezembro.
     */
    public function testEscolheOMesOndeEstaAMaioriaDasCompras(): void
    {
        $linhas = [
            self::linha('2026-12-08'), self::linha('2026-12-15'), self::linha('2026-12-28'),
            self::linha('2027-01-02'), self::linha('2027-01-04'),
        ];

        self::assertSame('2026-12', ImportacaoService::mesSugerido($linhas));
    }

    /** Crédito é pagamento da fatura; deixá-lo votar puxaria o palpite. */
    public function testOPagamentoDaFaturaNaoVota(): void
    {
        $linhas = [
            self::linha('2026-12-08'), self::linha('2026-12-15'),
            self::linha('2027-01-05', true), self::linha('2027-01-05', true),
            self::linha('2027-01-05', true),
        ];

        self::assertSame('2026-12', ImportacaoService::mesSugerido($linhas));
    }

    public function testEmpateVaiParaOMaisRecente(): void
    {
        $linhas = [self::linha('2026-11-20'), self::linha('2026-12-20')];

        self::assertSame('2026-12', ImportacaoService::mesSugerido($linhas));
    }

    /** Sem compra nenhuma não há palpite a dar: cai no mês corrente. */
    public function testArquivoSoComPagamentosCaiNoMesCorrente(): void
    {
        self::assertSame(date('Y-m'), ImportacaoService::mesSugerido([self::linha('2027-01-05', true)]));
        self::assertSame(date('Y-m'), ImportacaoService::mesSugerido([]));
    }

    public function testUmPadraoExplicitoVenceOMesCorrenteQuandoNaoHaCompra(): void
    {
        self::assertSame('2026-12', ImportacaoService::mesSugerido([], '2026-12'));
    }

    /** A lista precisa conter o mês das compras E o mês em que a fatura fechou. */
    public function testAListaCobreOsMesesDoArquivoComUmaFolgaDeCadaLado(): void
    {
        $meses = ImportacaoController::mesesPossiveis([
            self::linha('2026-12-08'),
            self::linha('2027-01-04'),
        ]);

        self::assertContains('2026-12', $meses, 'o mês da maioria das compras');
        self::assertContains('2027-01', $meses, 'o mês em que a fatura fechou');
        self::assertContains('2026-11', $meses, 'a folga de um mês antes');
    }

    public function testAListaVemDoMaisRecenteParaOMaisAntigo(): void
    {
        $meses = ImportacaoController::mesesPossiveis([self::linha('2026-12-08')]);
        $ordenada = $meses;
        rsort($ordenada);

        self::assertSame($ordenada, $meses);
    }

    public function testAListaNaoTemMesRepetido(): void
    {
        $meses = ImportacaoController::mesesPossiveis([
            self::linha('2026-12-08'), self::linha('2026-12-09'), self::linha('2026-12-10'),
        ]);

        self::assertSame(array_values(array_unique($meses)), $meses);
    }

    /**
     * Data maluca num arquivo não pode virar uma lista de milhares de opções
     * — nem travar a tela montando ela.
     */
    public function testDataAbsurdaNaoGeraListaInfinita(): void
    {
        $meses = ImportacaoController::mesesPossiveis([self::linha('1999-01-01')]);

        self::assertLessThanOrEqual(36, count($meses));
    }

    /**
     * O sugerido tem que ser uma das opções, senão o select abre em outro mês.
     *
     * @param list<array{data: string, descricao: string, valor: float, credito: bool}> $linhas
     */
    #[DataProvider('arquivos')]
    public function testOSugeridoSempreEstaNaLista(array $linhas): void
    {
        self::assertContains(
            ImportacaoService::mesSugerido($linhas),
            ImportacaoController::mesesPossiveis($linhas)
        );
    }

    /** @return array<string, array{list<array{data: string, descricao: string, valor: float, credito: bool}>}> */
    public static function arquivos(): array
    {
        return [
            'fatura que vira o ano' => [[self::linha('2026-12-08'), self::linha('2027-01-04')]],
            'tudo no mesmo mes' => [[self::linha('2026-12-08'), self::linha('2026-12-20')]],
            'so pagamento' => [[self::linha('2027-01-05', true)]],
            'vazio' => [[]],
            'mes corrente' => [[self::linha(date('Y-m-d'))]],
        ];
    }
}

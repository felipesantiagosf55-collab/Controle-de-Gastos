<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\CompetenciaDaFatura as Competencia;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Em que mês a fatura conta, pela regra do cartão.
 *
 * Os dois cartões dos casos são reais e é por isso que isto existe: faturas
 * com datas de compra parecidas, e meses de competência diferentes.
 */
final class RegraDoCartaoTest extends TestCase
{
    /** @return array<string, array{list<string>, int, string, string}> */
    public static function casosReais(): array
    {
        return [
            // Nubank: fecha dia 14, pago com o salário do mês do fechamento.
            'nubank, última compra antes do fechamento' => [
                ['2026-11-20', '2026-12-12'], 14, Competencia::MES_DO_FECHAMENTO, '2026-12',
            ],
            'nubank, nada comprado em dezembro' => [
                ['2026-11-30'], 14, Competencia::MES_DO_FECHAMENTO, '2026-12',
            ],

            // Mercado Pago: fecha dia 05, pago com o salário do mês anterior.
            // As duas faturas abaixo contam em dezembro, e uma delas não tem
            // compra NENHUMA em dezembro-janeiro na posição que o palpite usa.
            'mercado pago, última compra em janeiro' => [
                ['2026-12-08', '2027-01-04'], 5, Competencia::MES_ANTERIOR, '2026-12',
            ],
            'mercado pago, última compra em dezembro' => [
                ['2026-12-28'], 5, Competencia::MES_ANTERIOR, '2026-12',
            ],

            'quem paga com o salário seguinte' => [
                ['2026-12-10'], 14, Competencia::MES_SEGUINTE, '2027-01',
            ],
        ];
    }

    /** @param list<string> $datas */
    #[DataProvider('casosReais')]
    public function testOsCartoesDeVerdade(array $datas, int $dia, string $regra, string $esperado): void
    {
        self::assertSame($esperado, Competencia::paraOArquivo($datas, $dia, $regra));
    }

    /** A compra NO dia do fechamento ainda é da fatura que fecha naquele dia. */
    public function testOLimiteEODiaDoFechamentoInclusive(): void
    {
        self::assertSame('2027-01', Competencia::mesDoFechamento(['2027-01-05'], 5));
        self::assertSame('2027-02', Competencia::mesDoFechamento(['2027-01-06'], 5));
    }

    /**
     * Cartão que fecha dia 31 em mês que não tem dia 31.
     *
     * Sem encurtar o dia para o fim do mês, nenhuma compra de fevereiro seria
     * "depois do fechamento" — o que está certo — mas um cartão que fechasse
     * dia 30 em fevereiro escorregaria: dia 28 não é maior que 30, e a compra
     * de 28/02 seria jogada para a fatura de março.
     */
    public function testCartaoQueFechaNoDiaQueOMesNaoTem(): void
    {
        self::assertSame('2027-02', Competencia::mesDoFechamento(['2027-02-27'], 31));
        self::assertSame('2027-02', Competencia::mesDoFechamento(['2027-02-28'], 31));
        self::assertSame('2027-02', Competencia::mesDoFechamento(['2027-02-28'], 30));
    }

    /** Quem decide é a última compra, não a primeira nem a quantidade. */
    public function testEAUltimaCompraQueManda(): void
    {
        // Pelo palpite da maioria isto seria novembro: três compras contra uma.
        $datas = ['2026-11-20', '2026-11-21', '2026-11-22', '2026-12-10'];

        self::assertSame('2026-12', Competencia::mesDoFechamento($datas, 14));
    }

    public function testArquivoSemCompraNaoDeduzNada(): void
    {
        self::assertNull(Competencia::mesDoFechamento([], 5));
        self::assertNull(Competencia::paraOArquivo([], 5, Competencia::MES_ANTERIOR));
    }

    public function testAsTresRegrasDeslocamOMesCerto(): void
    {
        self::assertSame('2026-11', Competencia::aplicarRegra('2026-12', Competencia::MES_ANTERIOR));
        self::assertSame('2026-12', Competencia::aplicarRegra('2026-12', Competencia::MES_DO_FECHAMENTO));
        self::assertSame('2027-01', Competencia::aplicarRegra('2026-12', Competencia::MES_SEGUINTE));
    }

    /** A virada do ano é onde um cálculo ingênuo de mês erra. */
    public function testAViradaDoAno(): void
    {
        self::assertSame('2026-12', Competencia::aplicarRegra('2027-01', Competencia::MES_ANTERIOR));
        self::assertSame('2027-01', Competencia::aplicarRegra('2026-12', Competencia::MES_SEGUINTE));
    }

    public function testSoAsTresRegrasSaoAceitas(): void
    {
        self::assertTrue(Competencia::regraValida(Competencia::MES_ANTERIOR));
        self::assertFalse(Competencia::regraValida('mes_retrasado'));
        self::assertFalse(Competencia::regraValida(''));
        self::assertFalse(Competencia::regraValida(3));
        self::assertFalse(Competencia::regraValida(null));
    }

    /** O ENUM do banco e a lista da tela não podem sair de sincronia. */
    public function testAsRegrasDaTelaSaoAsDoBanco(): void
    {
        $migracao = (string) file_get_contents(__DIR__ . '/../../app/Migrations/012_regra_do_cartao.sql');

        foreach (array_keys(Competencia::regras()) as $valor) {
            self::assertStringContainsString("'" . $valor . "'", $migracao);
        }
        self::assertCount(3, Competencia::regras());
    }
}

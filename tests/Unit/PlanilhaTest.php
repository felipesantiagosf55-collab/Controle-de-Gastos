<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ExtratoCsv;
use App\Core\Planilha;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O foco aqui é o que o arquivo faz quando alguém o abre, não só o que ele
 * contém: célula de CSV vira fórmula executável em planilha, e a descrição que
 * chega aqui veio de extrato bancário, não do teclado do usuário.
 */
final class PlanilhaTest extends TestCase
{
    private const BOM = "\xEF\xBB\xBF";

    public function testComecaComBomParaOExcelNaoComerOsAcentos(): void
    {
        $csv = Planilha::csv(['Descrição'], [['Alimentação']]);

        self::assertStringStartsWith(self::BOM, $csv);
    }

    public function testSeparaPorPontoEVirgula(): void
    {
        $csv = Planilha::csv(['A', 'B'], [['1', '2']]);

        self::assertStringContainsString('"A";"B"', $csv);
        self::assertStringContainsString('"1";"2"', $csv);
    }

    /**
     * O caso que motiva esta classe. Um estabelecimento assim chega pelo
     * extrato, e sem defesa viraria fórmula ao abrir a planilha.
     */
    #[DataProvider('celulasPerigosas')]
    public function testNeutralizaCelulaQueViraFormula(string $perigosa): void
    {
        $csv = Planilha::csv(['Descrição'], [[$perigosa]]);

        self::assertStringContainsString("'" . $perigosa, $csv);
    }

    /** @return iterable<string, array{string}> */
    public static function celulasPerigosas(): iterable
    {
        yield 'formula' => ['=1+1'];
        yield 'hyperlink' => ['=HYPERLINK(http://exemplo.test)'];
        yield 'mais' => ['+SOMA(A1)'];
        yield 'arroba' => ['@IMPORTDATA(http://exemplo.test)'];
        yield 'tabulacao' => ["\tmascarado"];
    }

    /**
     * Mas número negativo não é fórmula. Marcá-lo como texto estragaria a soma
     * de quem abrir a planilha — que é justamente para o que ela serve.
     */
    public function testNaoEstragaNumeroNegativo(): void
    {
        $csv = Planilha::csv(['Valor'], [['-340,34']]);

        self::assertStringContainsString('"-340,34"', $csv);
        self::assertStringNotContainsString("'-340,34", $csv);
    }

    public function testEscapaAspasDuplas(): void
    {
        $csv = Planilha::csv(['Descrição'], [['MERCADO "DO ZE"']]);
        $linha = explode("\r\n", substr($csv, strlen(self::BOM)))[1];

        self::assertSame('MERCADO "DO ZE"', str_getcsv($linha, ';', '"', '\\')[0]);
    }

    /** Ponto-e-vírgula dentro do texto não pode partir a coluna. */
    public function testTextoComSeparadorDentroNaoQuebraAColuna(): void
    {
        $csv = Planilha::csv(['A', 'B'], [['tem ; dentro', 'simples']]);
        $lido = str_getcsv(explode("\r\n", substr($csv, strlen(self::BOM)))[1], ';', '"', '\\');

        self::assertSame('tem ; dentro', $lido[0]);
        self::assertSame('simples', $lido[1]);
    }

    public function testDinheiroSaiComVirgulaDecimalESemMilhar(): void
    {
        self::assertSame('1008,23', Planilha::dinheiro(1008.23));
        self::assertSame('0,50', Planilha::dinheiro(0.5));
    }

    public function testDataSaiNoFormatoDaqui(): void
    {
        self::assertSame('22/12/2026', Planilha::data('2026-12-22'));
        self::assertSame('', Planilha::data(''), 'o que não for data passa inteiro');
    }

    /**
     * O que sai tem de poder voltar. É o que permite levar os dados de uma
     * instalação para outra sem mexer no banco.
     */
    public function testOArquivoExportadoVoltaPeloImportador(): void
    {
        $csv = Planilha::csv(
            ['Data', 'Tipo', 'Categoria', 'Descrição', 'Valor'],
            [
                ['05/12/2026', 'gasto', 'Mercado', 'PADARIA DO ZE', '100,00'],
                ['06/12/2026', 'gasto', 'Transporte', 'POSTO SHELL', '50,08'],
            ]
        );

        $lido = ExtratoCsv::ler($csv);

        self::assertSame([], $lido['problemas']);
        self::assertCount(2, $lido['linhas']);
        self::assertSame('2026-12-05', $lido['linhas'][0]['data']);
        self::assertSame('PADARIA DO ZE', $lido['linhas'][0]['descricao']);
        self::assertSame(100.00, $lido['linhas'][0]['valor']);
        self::assertSame(50.08, $lido['linhas'][1]['valor']);
    }

    public function testPlanilhaSemLinhasAindaTrazOCabecalho(): void
    {
        $csv = Planilha::csv(['Data', 'Valor'], []);

        self::assertSame(self::BOM . '"Data";"Valor"' . "\r\n", $csv);
    }
}

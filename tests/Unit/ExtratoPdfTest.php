<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ExtratoPdf;
use PHPUnit\Framework\TestCase;

/**
 * Metade destes testes é sobre o leitor **recusar**. Importar fatura errada é
 * pior que não importar: o número entra plausível e ninguém confere de novo.
 */
final class ExtratoPdfTest extends TestCase
{
    /**
     * Uma fatura com a mesma forma da real: cabeçalho com vencimento, linhas
     * com data, estabelecimento, parcela e valor, e o total no fim.
     *
     * @param list<array{0: float, 1: list<array{0: float, 1: string}>}> $extras
     */
    private static function fatura(array $extras = [], ?string $total = 'R$ 1.008,23', bool $comVencimento = true): string
    {
        $linhas = [];

        if ($comVencimento) {
            $linhas[] = [798.0, [[435.0, 'Vencimento: 10/12/2026']]];
        }

        $linhas[] = [700.0, [[42.0, 'Data'], [94.0, 'Movimentações'], [498.0, 'Valor em R$']]];
        $linhas[] = [674.0, [[42.0, '09/09'], [94.0, 'MP*MERCADOLIVRE'], [393.0, 'Parcela 3 de 12'], [508.0, 'R$ 124,59']]];
        $linhas[] = [642.0, [[42.0, '14/11'], [94.0, 'MP*RRBURGUER'], [513.0, 'R$ 883,64']]];

        foreach ($extras as $extra) {
            $linhas[] = $extra;
        }

        if ($total !== null) {
            $linhas[] = [500.0, [[42.0, 'Total'], [513.0, $total]]];
        }

        return PdfDeMentira::com($linhas);
    }

    public function testLeOsLancamentosEFechaComOTotal(): void
    {
        $lido = ExtratoPdf::ler(self::fatura());

        self::assertCount(2, $lido['linhas']);
        self::assertSame(1008.23, $lido['total']);
        self::assertSame(1008.23, $lido['somado']);
        self::assertSame([], $lido['problemas']);
    }

    public function testONumeroDaParcelaVaiParaADescricao(): void
    {
        $lido = ExtratoPdf::ler(self::fatura());

        self::assertSame('MP*MERCADOLIVRE (parcela 3/12)', $lido['linhas'][0]['descricao']);
        self::assertSame('MP*RRBURGUER', $lido['linhas'][1]['descricao'], 'compra à vista não ganha sufixo');
    }

    /**
     * Uma fatura de dezembro traz compras de abril e setembro — são parcelas.
     * Lançar cada uma no mês da compra espalharia a fatura por meses já
     * fechados; o dinheiro sai mesmo é no vencimento.
     */
    public function testTudoEntraNaDataDeVencimentoENaoNaDaCompra(): void
    {
        $lido = ExtratoPdf::ler(self::fatura());

        self::assertSame('2026-12-10', $lido['vencimento']);
        foreach ($lido['linhas'] as $linha) {
            self::assertSame('2026-12-10', $linha['data']);
        }
    }

    /** O pagamento da fatura anterior aparece junto das compras. */
    public function testPagamentoDaFaturaEhMarcadoComoCredito(): void
    {
        $lido = ExtratoPdf::ler(self::fatura([
            [690.0, [[42.0, '06/11'], [94.0, 'Pagamento da fatura de novembro/2026'], [516.0, 'R$ 11,90']]],
        ]));

        self::assertCount(3, $lido['linhas']);

        $pagamento = array_values(array_filter(
            $lido['linhas'],
            static fn (array $l): bool => str_starts_with($l['descricao'], 'Pagamento')
        ));

        self::assertCount(1, $pagamento);
        self::assertTrue($pagamento[0]['credito']);
    }

    /** O crédito não entra na soma, senão o total nunca fecharia. */
    public function testCreditoFicaDeForaDaConferencia(): void
    {
        $lido = ExtratoPdf::ler(self::fatura([
            [690.0, [[42.0, '06/11'], [94.0, 'Pagamento da fatura de novembro/2026'], [516.0, 'R$ 11,90']]],
        ]));

        self::assertSame(1008.23, $lido['somado']);
    }

    /** A trava principal: a soma tem de bater com o total impresso. */
    public function testRecusaTudoQuandoASomaNaoBateComOTotal(): void
    {
        $lido = ExtratoPdf::ler(self::fatura(total: 'R$ 999,00'));

        self::assertSame([], $lido['linhas'], 'nenhuma linha passa quando a conta não fecha');
        self::assertStringContainsString('não fecha', $lido['problemas'][0]);
        self::assertStringContainsString('1.008,23', $lido['problemas'][0]);
        self::assertStringContainsString('999,00', $lido['problemas'][0]);
    }

    public function testRecusaQuandoNaoHaTotalParaConferir(): void
    {
        $lido = ExtratoPdf::ler(self::fatura(total: null));

        self::assertSame([], $lido['linhas']);
        self::assertStringContainsString('conferência', $lido['problemas'][0]);
    }

    /**
     * A fatura real traz dois totais: o dos lançamentos e, páginas adiante, o
     * de "lançamentos futuros" — R$ 8.669,07 contra R$ 1.008,23. Pegar o
     * último fazia a conferência falhar numa fatura perfeitamente legível.
     */
    public function testIgnoraOTotalDeLancamentosFuturos(): void
    {
        $lido = ExtratoPdf::ler(self::fatura([
            [400.0, [[42.0, 'Lançamentos futuros']]],
            [380.0, [[42.0, 'Total'], [513.0, 'R$ 8.669,07']]],
        ]));

        self::assertSame(1008.23, $lido['total']);
        self::assertCount(2, $lido['linhas']);
    }

    public function testRecusaSemDataDeVencimento(): void
    {
        $lido = ExtratoPdf::ler(self::fatura(comVencimento: false));

        self::assertSame([], $lido['linhas']);
        self::assertStringContainsString('vencimento', $lido['problemas'][0]);
    }

    public function testRecusaArquivoQueNaoEhPdf(): void
    {
        $lido = ExtratoPdf::ler("date,title,amount\n2026-12-01,LOJA,50.00\n");

        self::assertSame([], $lido['linhas']);
        self::assertStringContainsString('não é um arquivo PDF', $lido['problemas'][0]);
    }

    public function testAvisaQuandoOLayoutNaoEhReconhecido(): void
    {
        $lido = ExtratoPdf::ler(PdfDeMentira::com([
            [798.0, [[435.0, 'Vencimento: 10/12/2026']]],
            [700.0, [[42.0, 'Nada aqui parece um lançamento']]],
        ]));

        self::assertSame([], $lido['linhas']);
        self::assertStringContainsString('layout', $lido['problemas'][0]);
    }

    /** Separador de milhar no valor: 1.008,23 é mil e oito, não um e poucos. */
    public function testLeValorNaCasaDosMilhares(): void
    {
        $lido = ExtratoPdf::ler(PdfDeMentira::com([
            [798.0, [[435.0, 'Vencimento: 05/01/2027']]],
            [700.0, [[42.0, '14/11'], [94.0, 'LOJA'], [513.0, 'R$ 2.345,67']]],
            [600.0, [[42.0, 'Total'], [513.0, 'R$ 2.345,67']]],
        ]));

        self::assertSame(2345.67, $lido['linhas'][0]['valor']);
        self::assertSame('2027-01-05', $lido['linhas'][0]['data']);
    }

    /** Texto ilegível num valor seria um número errado; o usuário é avisado. */
    public function testAvisaSobreCaracteresQueNaoDeramParaLer(): void
    {
        $pdf = PdfDeMentira::com([
            [798.0, [[435.0, 'Vencimento: 10/12/2026']]],
            [700.0, [[42.0, '14/11'], [94.0, 'LOJA'], [513.0, 'R$ 10,00']]],
            [600.0, [[42.0, 'Total'], [513.0, 'R$ 10,00']]],
        ], semMapa: true);

        $lido = ExtratoPdf::ler($pdf);

        self::assertSame([], $lido['linhas']);
    }

    public function testDescricaoLongaCabeNaColunaDoBanco(): void
    {
        $nome = str_repeat('ESTABELECIMENTO ', 30);

        $lido = ExtratoPdf::ler(PdfDeMentira::com([
            [798.0, [[435.0, 'Vencimento: 10/12/2026']]],
            [700.0, [[42.0, '14/11'], [94.0, trim($nome)], [513.0, 'R$ 10,00']]],
            [600.0, [[42.0, 'Total'], [513.0, 'R$ 10,00']]],
        ]));

        self::assertLessThanOrEqual(255, mb_strlen($lido['linhas'][0]['descricao']));
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Pdf;
use PHPUnit\Framework\TestCase;

/**
 * O que importa aqui não é "saiu texto", é "saiu texto nas colunas certas".
 * Ler um PDF por ordem de escrita entrega as colunas desencontradas e gruda o
 * valor de uma compra no nome de outra — o erro silencioso que o agrupamento
 * por altura existe para impedir.
 */
final class PdfTest extends TestCase
{
    public function testJuntaNaMesmaLinhaOQueEstaNaMesmaAltura(): void
    {
        $pdf = PdfDeMentira::com([
            [700.0, [[42.0, '14/11'], [94.0, 'MP*RRBURGUER'], [500.0, 'R$ 82,30']]],
        ]);

        $paginas = Pdf::paginas($pdf);

        self::assertCount(1, $paginas);
        self::assertSame('14/11 MP*RRBURGUER R$ 82,30', Pdf::linhaEmTexto($paginas[0][0]));
    }

    /** O PDF pode escrever o valor antes do nome; a coluna é que manda. */
    public function testOrdenaDaEsquerdaParaADireitaEnaoPelaOrdemDeEscrita(): void
    {
        $pdf = PdfDeMentira::com([
            [700.0, [[500.0, 'R$ 82,30'], [42.0, '14/11'], [94.0, 'LOJA']]],
        ]);

        $paginas = Pdf::paginas($pdf);

        self::assertSame('14/11 LOJA R$ 82,30', Pdf::linhaEmTexto($paginas[0][0]));
    }

    /** No PDF o y cresce para cima, então a linha de cima tem o y maior. */
    public function testEntregaAsLinhasDeCimaParaBaixo(): void
    {
        $pdf = PdfDeMentira::com([
            [500.0, [[42.0, 'terceira']]],
            [700.0, [[42.0, 'primeira']]],
            [600.0, [[42.0, 'segunda']]],
        ]);

        $paginas = Pdf::paginas($pdf);
        $textos = array_map(static fn (array $l): string => Pdf::linhaEmTexto($l), $paginas[0]);

        self::assertSame(['primeira', 'segunda', 'terceira'], $textos);
    }

    /** Duas peças da mesma linha raramente têm o y idêntico até o centésimo. */
    public function testToleraPequenaDiferencaDeAltura(): void
    {
        $pdf = PdfDeMentira::com([
            [700.0, [[42.0, 'esquerda']]],
            [701.5, [[300.0, 'direita']]],
        ]);

        $paginas = Pdf::paginas($pdf);

        self::assertCount(1, $paginas[0], 'meio ponto de diferença não faz outra linha');
        self::assertSame('esquerda direita', Pdf::linhaEmTexto($paginas[0][0]));
    }

    public function testAlturaBemDiferenteSaoLinhasDiferentes(): void
    {
        $pdf = PdfDeMentira::com([
            [700.0, [[42.0, 'uma']]],
            [680.0, [[42.0, 'outra']]],
        ]);

        self::assertCount(2, Pdf::paginas($pdf)[0]);
    }

    public function testLeStreamComprimido(): void
    {
        $pdf = PdfDeMentira::com([[700.0, [[42.0, 'comprimido']]]], comprimido: true);

        self::assertSame('comprimido', Pdf::linhaEmTexto(Pdf::paginas($pdf)[0][0]));
    }

    public function testEntendeTextoPosicionadoPorMatriz(): void
    {
        $pdf = PdfDeMentira::comMatriz('posicionado por Tm', 42.0, 700.0);

        self::assertSame('posicionado por Tm', Pdf::linhaEmTexto(Pdf::paginas($pdf)[0][0]));
    }

    public function testLeAcentos(): void
    {
        $pdf = PdfDeMentira::com([[700.0, [[42.0, 'Movimentações no cartão']]]]);

        self::assertSame('Movimentações no cartão', Pdf::linhaEmTexto(Pdf::paginas($pdf)[0][0]));
    }

    /**
     * O zero quase passou batido: mb_chr(0x30) devolve "0", que o PHP trata
     * como falso. Com `?: '?'` todo zero do documento virava "?" e R$ 1.008,23
     * saía R$ 1.??8,23 sem erro nenhum.
     */
    public function testOZeroNaoViraInterrogacao(): void
    {
        $pdf = PdfDeMentira::com([[700.0, [[42.0, 'R$ 1.008,00 em 10/10/2020']]]]);

        self::assertSame('R$ 1.008,00 em 10/10/2020', Pdf::linhaEmTexto(Pdf::paginas($pdf)[0][0]));
    }

    /** Sem mapa, "?" denuncia o buraco em vez de inventar uma letra plausível. */
    public function testGlifoSemMapaViraInterrogacao(): void
    {
        $pdf = PdfDeMentira::com([[700.0, [[42.0, 'oculto']]]], semMapa: true);

        self::assertSame('??????', Pdf::linhaEmTexto(Pdf::paginas($pdf)[0][0]));
    }

    public function testArquivoQueNaoEhPdfNaoDerruba(): void
    {
        self::assertSame([], Pdf::paginas('isto é só um texto qualquer'));
    }

    public function testPdfSemPaginaNaoDerruba(): void
    {
        self::assertSame([], Pdf::paginas("%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF"));
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Os dois gráficos do painel ficam um embaixo do outro.
 *
 * Isto é sobre TAMANHO, não sobre arrumação. Lado a lado, cada cartão ficava
 * com 502px dentro do container de 1088px, e o SVG (viewBox de 620 de largura)
 * encolhia para 0,73: o rótulo escrito com 13px chegava à tela com 9,5px.
 * Empilhado, o cartão vai a 1024px e o mesmo desenho sobe para 1,57.
 *
 * O teste existe porque a regra antiga era `auto-fit`, que é o reflexo de quem
 * escreve uma grade: quem voltar a usá-la numa limpeza futura desfaz isto sem
 * perceber, e o painel volta a ter dois gráficos pequenos numa tela larga.
 */
final class GraficosEmpilhadosTest extends TestCase
{
    private static function css(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../public/css/style.css');
    }

    /** Falha com a razão à mostra em vez de devolver um índice que não existe. */
    private static function regraDosGraficos(): string
    {
        $css = self::css();

        if (preg_match('/\.graficos\s*\{(.+?)\}/s', $css, $achado) !== 1) {
            self::fail('não achei a regra .graficos no style.css');
        }

        // Sem os comentários: a própria regra EXPLICA por que não usa auto-fit,
        // e a primeira versão deste teste leu essa frase como se fosse código.
        return (string) preg_replace('{/\*.*?\*/}s', '', $achado[1]);
    }

    public function testFicamNumaColunaSo(): void
    {
        self::assertMatchesRegularExpression(
            '/grid-template-columns:\s*1fr\s*;/',
            self::regraDosGraficos(),
            '.graficos precisa de uma coluna só, senão os gráficos voltam a dividir a largura'
        );
    }

    public function testNaoVoltaAUsarAutoFit(): void
    {
        self::assertStringNotContainsString(
            'auto-fit',
            self::regraDosGraficos(),
            'auto-fit volta a partir em duas colunas numa tela larga, que é o que se quer evitar'
        );
    }

    /**
     * Uma coluna só vale a pena enquanto forem dois cartões: com quatro, a
     * página viraria uma fila longa e a decisão precisaria ser revista.
     */
    public function testOPainelSegueComDoisGraficos(): void
    {
        $dashboard = (string) file_get_contents(__DIR__ . '/../../app/Views/dashboard.php');

        self::assertSame(
            2,
            substr_count($dashboard, 'class="grafico-card"'),
            'mudou o número de gráficos do painel — reveja se empilhar ainda é a melhor forma'
        );
    }

    /**
     * A rolagem lateral do celular é do cartão, nunca da página — foi assim que
     * ela foi consertada antes, e empilhar não pode ter mexido nisso.
     */
    public function testACaixaQueRolaContinuaSendoADoGrafico(): void
    {
        $css = self::css();

        self::assertMatchesRegularExpression(
            '/\.grafico-rolagem\s*\{[^}]*overflow-x:\s*auto/s',
            $css,
            'quem rola é .grafico-rolagem, não o documento'
        );
        self::assertMatchesRegularExpression(
            '/\.grafico-rolagem\s*\{[^}]*min-width:\s*0/s',
            $css,
            'sem min-width: 0 a caixa não encolhe abaixo do svg e o overflow nunca entra em ação'
        );
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** As escolhas do bloco "gasto por cartão" que se perdem numa refatoração. */
final class BlocoPorCartaoTest extends TestCase
{
    private static function arquivo(string $caminho): string
    {
        return (string) file_get_contents(__DIR__ . '/../../' . $caminho);
    }

    private static function regra(string $seletor): string
    {
        $css = self::arquivo('public/css/style.css');
        $achado = [];

        // Delimitador ~ e não {}: o padrão precisa casar chaves de CSS, e com
        // {} o primeiro } de dentro fecharia a expressão.
        $padrao = '~' . preg_quote($seletor, '~') . '\s*\{([^}]*)\}~';

        if (preg_match($padrao, $css, $achado) !== 1) {
            self::fail('não achei a regra ' . $seletor);
        }

        return $achado[1];
    }

    /**
     * Texto de apoio usa a tinta média, não a fraca.
     *
     * Medido no fundo claro: a fraca dá 3,1:1 e a folha diz seguir 4,5:1 para
     * texto. Trocar de volta passaria despercebido a olho nu.
     */
    public function testOTextoDeApoioNaoUsaATintaFraca(): void
    {
        $fatia = self::regra('.lista-cartoes .fatia');

        self::assertStringContainsString('var(--tinta-media)', $fatia);
        self::assertStringNotContainsString('--tinta-fraca', $fatia);

        $css = self::arquivo('public/css/style.css');
        self::assertStringNotContainsString(
            '.lista-cartoes .sem-cartao .rotulo { font-weight: 500; color: var(--tinta-fraca); }',
            $css
        );
    }

    /**
     * Todas as barras de cartão têm a mesma cor.
     *
     * A cor aqui não identifica ninguém: cada linha tem o nome escrito do lado.
     * Dar uma cor por cartão gastaria a paleta categórica, que o gráfico de
     * categorias usa de verdade, para distinguir o que o texto já distingue.
     */
    public function testAsBarrasDeCartaoNaoUsamAPaletaCategorica(): void
    {
        $barra = self::regra('.lista-cartoes .trilho-barra > span');
        self::assertStringContainsString('var(--c-azul)', $barra);

        $resto = self::regra('.lista-cartoes .sem-cartao .trilho-barra > span');
        self::assertStringContainsString('var(--c-neutra)', $resto);

        foreach (['--c-laranja', '--c-agua', '--c-amarelo', '--c-rosa', '--c-violeta'] as $cor) {
            self::assertStringNotContainsString($cor, $barra);
        }
    }

    /** Sem cartão no mês, o bloco inteiro some em vez de virar uma linha só. */
    public function testOBlocoSoSaiQuandoHaCartao(): void
    {
        self::assertMatchesRegularExpression(
            '~if \(\$porCartao !== \[\]\).*?class="por-cartao"~s',
            self::arquivo('app/Views/dashboard.php')
        );
    }

    /** O que não é de cartão aparece nomeado, e não como faixa anônima. */
    public function testORestoTemNome(): void
    {
        $view = self::arquivo('app/Views/dashboard.php');

        self::assertStringContainsString("'Sem cartão'", $view);
        self::assertStringContainsString("\$faixa['nome'] === null", $view);
    }

    /**
     * A divisão fecha com o total do mês.
     *
     * Quem garante isso é o LEFT JOIN da consulta: com JOIN simples, tudo que
     * não tem cartão sumiria e as fatias não somariam 100%.
     */
    public function testAConsultaUsaLeftJoin(): void
    {
        $repositorio = self::arquivo('app/Repositories/PdoLancamentoRepository.php');
        $achado = [];

        if (preg_match('~totaisPorCartao.*?ORDER BY[^"]*~s', $repositorio, $achado) !== 1) {
            self::fail('não achei a consulta totaisPorCartao');
        }

        self::assertStringContainsString('LEFT JOIN cartoes', $achado[0]);
        self::assertStringContainsString('(c.nome IS NULL), total DESC', $achado[0]);
    }
}

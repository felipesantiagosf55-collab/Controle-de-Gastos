<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Alvo de toque nas células de ação.
 *
 * O que vale mesmo foi medido no app rodando, em 320, 375 e 1024 de largura:
 * nenhum alvo abaixo de 44px e nenhuma folga abaixo de 20px. CSS não se testa
 * por unidade — layout depende de fonte, viewport e do resto da cascata, e um
 * teste que finge medir isso mente.
 *
 * O que dá para garantir aqui é que as regras não sumam num refactor, e é só
 * o que este arquivo promete.
 */
final class AlvoDeToqueTest extends TestCase
{
    private const MINIMO = 44;

    private static function css(): string
    {
        return (string) file_get_contents(__DIR__ . '/../../public/css/style.css');
    }

    /**
     * Devolve o grupo capturado, ou derruba o teste dizendo o que faltou.
     *
     * self::fail() é never, então depois daqui o valor existe de verdade — em
     * vez de uma asserção que tranquiliza o leitor e não o analisador.
     */
    private static function capturar(string $padrao, string $oQueFaltou): string
    {
        if (preg_match($padrao, self::css(), $achado) !== 1 || !isset($achado[1])) {
            self::fail($oQueFaltou);
        }

        return $achado[1];
    }

    public function testBotaoESummaryDaCelulaDeAcoesTemAlturaMinimaDe44px(): void
    {
        self::assertMatchesRegularExpression(
            '/td\.acoes summary,\s*\n\s*td\.acoes button \{[^}]*min-height:\s*' . self::MINIMO . 'px/s',
            self::css(),
            'a altura mínima do alvo de toque sumiu'
        );
    }

    /**
     * min-height, nunca height.
     *
     * Com altura fixa, um rótulo que quebrasse em duas linhas vazaria para
     * fora do botão em vez de o botão crescer.
     */
    public function testAAlturaEhMinimaENaoFixa(): void
    {
        $bloco = self::capturar(
            '/td\.acoes summary,\s*\n\s*td\.acoes button \{([^}]*)\}/s',
            'a regra do alvo de toque não foi encontrada'
        );

        self::assertStringNotContainsString(
            'height: ' . self::MINIMO . 'px',
            str_replace('min-height', '', $bloco),
            'virou altura fixa'
        );
    }

    /** O destrutivo tem de ficar mais longe que as outras ações. */
    public function testOBotaoDeExcluirFicaMaisLongeQueOsOutros(): void
    {
        $comum = self::capturar(
            '/td\.acoes form \{[^}]*margin:[^;]*?([\d.]+)rem;/',
            'a folga entre ações sumiu'
        );
        $perigo = self::capturar(
            '/td\.acoes form:has\(button\.perigo\) \{[^}]*margin-left:\s*([\d.]+)rem/s',
            'a folga extra antes do destrutivo sumiu'
        );

        self::assertGreaterThan(
            (float) $comum,
            (float) $perigo,
            'o Excluir precisa ficar mais longe que as demais ações'
        );
    }

    /**
     * Com o editor aberto, o "Editar" desce e vira vizinho VERTICAL do
     * "Excluir": ali quem separa é o row-gap, não a margem lateral. Com
     * 0.5rem sobravam 8px entre os dois — medido.
     */
    public function testACelulaAbertaSeparaAsLinhasTambem(): void
    {
        $linha = self::capturar(
            '/td\.acoes:has\(details\[open\]\) \{[^}]*gap:\s*([\d.]+)rem\s+[\d.]+rem/s',
            'o gap de linha da célula aberta sumiu'
        );

        self::assertGreaterThanOrEqual(
            1.0,
            (float) $linha,
            'com row-gap pequeno sobram 8px entre o Editar e o Excluir'
        );
    }

    /** O Excluir é marcado como destrutivo em TODA tela, cartões inclusive. */
    public function testTodoExcluirEhMarcadoComoDestrutivo(): void
    {
        $semMarca = [];

        foreach (glob(__DIR__ . '/../../app/Views/*.php') ?: [] as $arquivo) {
            $fonte = (string) file_get_contents($arquivo);

            preg_match_all('/<button[^>]*>\s*Excluir\s*<\/button>/s', $fonte, $achados);

            foreach ($achados[0] as $tag) {
                if (!str_contains($tag, 'perigo') && !str_contains($tag, 'destrutivo')) {
                    $semMarca[] = basename($arquivo);
                }
            }
        }

        self::assertSame([], $semMarca, 'Excluir sem classe de destrutivo: fica igual a um botão comum');
    }
}

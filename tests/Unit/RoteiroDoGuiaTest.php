<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O passo a passo (public/js/guia.js) falha em silêncio: passo cujo seletor não
 * acha nada é PULADO de propósito, para o roteiro servir à conta vazia e à
 * cheia. A consequência é que renomear uma classe numa view não quebra nada --
 * só apaga um passo, e ninguém percebe.
 *
 * Estes testes fecham esse buraco: cada seletor de cada roteiro precisa existir
 * na view da rota correspondente.
 */
final class RoteiroDoGuiaTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    /** As views onde cada rota do guia é desenhada. */
    private const VIEW_DA_ROTA = [
        '/dashboard'  => 'dashboard.php',
        '/cartoes'    => 'cartoes.php',
        '/importar'   => 'importar.php',
        '/categorias' => 'categorias.php',
    ];

    private static function guia(): string
    {
        $js = @file_get_contents(self::RAIZ . '/public/js/guia.js');
        self::assertIsString($js, 'public/js/guia.js não foi encontrado');

        return $js;
    }

    /**
     * Lê os pares [rota, seletor] de dentro do bloco ROTEIROS.
     *
     * @return list<array{string, string}>
     */
    private static function seletores(): array
    {
        $js = self::guia();
        $pares = [];
        $rota = null;

        foreach (explode("\n", $js) as $linha) {
            if (preg_match("~\{\s*rota:\s*'([^']+)'~", $linha, $m) === 1) {
                $rota = $m[1];
                // `quando` mora na mesma linha que a rota
                if (preg_match("~quando:\s*'([^']+)'~", $linha, $q) === 1) {
                    $pares[] = [$rota, $q[1]];
                }
                continue;
            }
            if ($rota !== null && preg_match("~^\s*\['([^']+)',~", $linha, $m) === 1) {
                $pares[] = [$rota, $m[1]];
            }
        }

        return $pares;
    }

    public function testOArquivoDoGuiaExiste(): void
    {
        self::assertStringContainsString('ROTEIROS', self::guia());
    }

    public function testTodaRotaDoGuiaTemUmaViewConhecida(): void
    {
        $rotas = array_unique(array_column(self::seletores(), 0));
        sort($rotas);

        foreach ($rotas as $rota) {
            self::assertArrayHasKey(
                $rota,
                self::VIEW_DA_ROTA,
                "a rota {$rota} ganhou roteiro mas não está mapeada neste teste"
            );
        }
    }

    public function testOsRoteirosNaoEstaoVazios(): void
    {
        self::assertGreaterThan(12, count(self::seletores()));
    }

    /**
     * Cada seletor precisa casar com algo na view -- ou com o layout, no caso
     * dos que apontam para a barra lateral.
     *
     * @return list<array{string, string}>
     */
    public static function paresDeSeletor(): array
    {
        return self::seletores();
    }

    #[DataProvider('paresDeSeletor')]
    public function testOSeletorExisteNaView(string $rota, string $seletor): void
    {
        $fontes = [
            (string) @file_get_contents(self::RAIZ . '/app/Views/' . (self::VIEW_DA_ROTA[$rota] ?? 'dashboard.php')),
            (string) @file_get_contents(self::RAIZ . '/app/Views/partials/sidebar.php'),
            (string) @file_get_contents(self::RAIZ . '/app/Views/partials/header.php'),
        ];
        $fonte = implode("\n", $fontes);

        foreach (self::pedacos($seletor) as $pedaco) {
            self::assertStringContainsString(
                $pedaco,
                $fonte,
                "o passo '{$seletor}' da rota {$rota} aponta para algo que não existe: "
                . "ele seria pulado em silêncio"
            );
        }
    }

    /**
     * Quebra um seletor simples nos textos que precisam aparecer no HTML.
     * Não é um motor de CSS: é o bastante para pegar classe renomeada e erro
     * de digitação, que é o que acontece de verdade.
     *
     * @return list<string>
     */
    private static function pedacos(string $seletor): array
    {
        $pedacos = [];

        // [data-x] e [type="file"]
        if (preg_match_all('~\[([a-z-]+)(?:=\"([^\"]+)\")?\]~', $seletor, $m, PREG_SET_ORDER) > 0) {
            foreach ($m as $achado) {
                $pedacos[] = isset($achado[2]) && $achado[2] !== ''
                    ? $achado[1] . '="' . $achado[2] . '"'
                    : $achado[1];
            }
        }
        // #id
        if (preg_match_all('~#([a-z0-9-]+)~', $seletor, $m) > 0) {
            foreach ($m[1] as $id) {
                $pedacos[] = 'id="' . $id . '"';
            }
        }
        // .classe -- a view pode montar a classe com PHP no meio, então só o nome
        if (preg_match_all('~\.([a-z0-9-]+)~', $seletor, $m) > 0) {
            foreach ($m[1] as $classe) {
                $pedacos[] = $classe;
            }
        }

        return $pedacos;
    }

    public function testOBotaoExisteNoDesktopENoCelular(): void
    {
        $sidebar = (string) file_get_contents(self::RAIZ . '/app/Views/partials/sidebar.php');

        self::assertSame(
            2,
            substr_count($sidebar, 'data-guia'),
            'o botão precisa existir na barra lateral e na folha do celular'
        );
        self::assertSame(
            2,
            substr_count($sidebar, 'class="guia-abrir" data-guia hidden'),
            'os dois botões começam escondidos: o guia.js mostra só onde há roteiro'
        );
    }

    public function testAPaginaCarregaOScriptComVersao(): void
    {
        $footer = (string) file_get_contents(self::RAIZ . '/app/Views/partials/footer.php');

        self::assertStringContainsString('/js/guia.js?v=', $footer);
        self::assertStringContainsString('filemtime', $footer, 'sem ?v= pela data, a correção não chega em quem tem cache');
    }

    public function testOCssDoHolofoteExiste(): void
    {
        $css = (string) file_get_contents(self::RAIZ . '/public/css/style.css');

        foreach (['.guia-foco', '.guia-caixa', '.guia-pe', '.guia-abrir[hidden]'] as $regra) {
            self::assertStringContainsString($regra, $css);
        }
    }

    /**
     * O escuro do holofote é a sombra do próprio retângulo. Se alguém trocar por
     * uma máscara ou um overlay, o buraco iluminado some sem erro nenhum.
     */
    public function testOEscuroVemDaSombraDoFoco(): void
    {
        $css = (string) file_get_contents(self::RAIZ . '/public/css/style.css');

        self::assertMatchesRegularExpression(
            '~\.guia-foco\s*\{[^}]*box-shadow:[^;]*200vmax~s',
            $css
        );
    }

    /** O auto-abrir só pode marcar "visto" se a gravação der certo. */
    public function testOAutoAbrirDependeDaGravacao(): void
    {
        self::assertMatchesRegularExpression(
            "~ler\(VISTO\) === null && gravar\(VISTO, '1'\)~",
            self::guia(),
            'com localStorage bloqueado, o guia abriria em toda visita'
        );
    }

    public function testOAutoAbrirSoAconteceNoPainel(): void
    {
        self::assertStringContainsString("rota === '/dashboard'", self::guia());
    }
}

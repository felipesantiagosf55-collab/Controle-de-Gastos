<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\AceitePendente;
use App\Core\Termos;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O pedido de aceite para quem já tinha conta.
 *
 * Duas coisas podem dar errado aqui, e nenhuma aparece na tela:
 *
 * 1. A lista de rotas liberadas com um caminho mal escrito. A entrada não
 *    protege nada, e só se descobre quando alguém que discorda tenta exportar
 *    os próprios dados e esbarra no aviso.
 * 2. O guarda deixar de pedir o aceite depois que a versão sobe, o que
 *    quebraria em silêncio a promessa escrita na própria política.
 */
final class AceitePendenteTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    // --------------------------------------------------- quando pedir

    public function testQuemNuncaAceitouPrecisa(): void
    {
        self::assertTrue(AceitePendente::precisa(null));
    }

    public function testQuemAceitouAVersaoAtualNaoPrecisa(): void
    {
        self::assertFalse(
            AceitePendente::precisa(['versao' => Termos::VERSAO, 'aceito_em' => '2026-12-29 10:00:00'])
        );
    }

    /**
     * É isto que cumpre a promessa da política: "alteração relevante sobe a
     * versão, e o aceite é pedido novamente no próximo acesso".
     */
    public function testVersaoAntigaPrecisaDeNovoAceite(): void
    {
        self::assertTrue(
            AceitePendente::precisa(['versao' => '0.9', 'aceito_em' => '2026-01-01 10:00:00'])
        );
    }

    public function testVersaoFuturaTambemPrecisa(): void
    {
        // Banco restaurado de outra instalação, por exemplo. Qualquer coisa
        // diferente da versão em vigor volta a perguntar: o critério é
        // igualdade, não ordem, porque comparar "maior" entre strings de versão
        // é onde esse tipo de código costuma errar.
        self::assertTrue(
            AceitePendente::precisa(['versao' => '99.0', 'aceito_em' => '2027-01-01 10:00:00'])
        );
    }

    // ----------------------------------------------- rotas liberadas

    /** @return array<string, array{string}> */
    public static function rotasQueFicamAbertas(): array
    {
        return [
            'privacidade'    => ['/privacidade'],
            'termos'         => ['/termos'],
            'cookies'        => ['/cookies'],
            'a propria tela' => ['/aceite'],
            'sair'           => ['/logout'],
            'exportar'       => ['/exportar'],
            'baixar o csv'   => ['/exportar/csv'],
            'perfil'         => ['/perfil'],
            'excluir conta'  => ['/perfil/excluir'],
        ];
    }

    #[DataProvider('rotasQueFicamAbertas')]
    public function testARotaContinuaAberta(string $rota): void
    {
        self::assertTrue(
            AceitePendente::rotaLiberada($rota),
            "{$rota} precisa funcionar sem aceite: sem isso, discordar vira perder o acesso aos próprios dados"
        );
    }

    /**
     * A lista só vale se os caminhos existirem de verdade.
     *
     * Uma entrada com erro de digitação é pior que entrada nenhuma: ela parece
     * uma garantia e não é.
     */
    #[DataProvider('rotasQueFicamAbertas')]
    public function testARotaLiberadaExisteNoRoteador(string $rota): void
    {
        $bootstrap = (string) file_get_contents(self::RAIZ . '/public/index.php');

        self::assertMatchesRegularExpression(
            "~\\\$router->(get|post)\\('" . preg_quote($rota, '~') . "'~",
            $bootstrap,
            "a lista libera {$rota}, mas esse caminho não é rota nenhuma"
        );
    }

    /** @return array<string, array{string}> */
    public static function rotasQueFicamFechadas(): array
    {
        return [
            'painel'         => ['/dashboard'],
            'lancar gasto'   => ['/gastos'],
            'cartoes'        => ['/cartoes'],
            'importar'       => ['/importar'],
            'historico'      => ['/historico'],
            'categorias'     => ['/categorias'],
            'trocar a senha' => ['/perfil/senha'],
        ];
    }

    #[DataProvider('rotasQueFicamFechadas')]
    public function testARotaFicaFechada(string $rota): void
    {
        self::assertFalse(AceitePendente::rotaLiberada($rota));
    }

    public function testPerfilSenhaNaoEntraDeCaronaComPerfil(): void
    {
        // A comparação é exata, não "começa com": liberar /perfil não pode
        // abrir /perfil/senha junto.
        self::assertTrue(AceitePendente::rotaLiberada('/perfil'));
        self::assertFalse(AceitePendente::rotaLiberada('/perfil/senha'));
    }

    // ----------------------------------------------------- a tela

    /**
     * A tela não desenha a navegação.
     *
     * Quase toda rota volta para o próprio aviso, então um menu ali seria
     * composto de itens que não levam a lugar nenhum -- parece saída e não é.
     * As saídas que funcionam estão no corpo da página.
     */
    public function testATelaNaoDesenhaANavegacao(): void
    {
        $view = (string) file_get_contents(self::RAIZ . '/app/Views/aceite.php');

        self::assertMatchesRegularExpression('~\$semNavegacao\s*=\s*true~', $view);
    }

    #[DataProvider('partiaisDoLayout')]
    public function testOLayoutObedeceABandeira(string $partial): void
    {
        $arquivo = (string) file_get_contents(self::RAIZ . '/app/Views/partials/' . $partial);

        self::assertStringContainsString(
            "!empty(\$_SESSION['user_id']) && empty(\$semNavegacao)",
            $arquivo,
            "{$partial} ignora a bandeira: a tela de aceite voltaria a mostrar menu morto"
        );
    }

    /** @return array<string, array{string}> */
    public static function partiaisDoLayout(): array
    {
        return ['cabecalho' => ['header.php'], 'rodape' => ['footer.php']];
    }

    /**
     * O aviso de cookies fica calado nesta tela.
     *
     * Duas perguntas de consentimento na mesma tela fazem a pessoa responder a
     * primeira que atrapalha; no celular o aviso cobria justamente as saídas de
     * quem não quer concordar.
     */
    public function testATelaNaoMostraOAvisoDeCookies(): void
    {
        $view = (string) file_get_contents(self::RAIZ . '/app/Views/aceite.php');

        self::assertMatchesRegularExpression('~\$semAvisoCookies\s*=\s*true~', $view);
    }

    public function testORodapeObedeceABandeiraDoAviso(): void
    {
        $rodape = (string) file_get_contents(self::RAIZ . '/app/Views/partials/footer.php');

        self::assertStringContainsString('if (empty($semAvisoCookies)):', $rodape);
    }

    /**
     * Calar o aviso não pode calar o gancho.
     *
     * O script define window.cookiesNaoEssenciais ANTES de procurar o elemento
     * e desiste depois. Inverter essa ordem deixaria a tela de aceite sem o
     * gancho, e o dia em que algo não essencial entrar é o dia em que isso
     * importa.
     */
    public function testOGanchoEhDefinidoAntesDeProcurarOAviso(): void
    {
        $rodape = (string) file_get_contents(self::RAIZ . '/app/Views/partials/footer.php');

        $gancho = strpos($rodape, 'window.cookiesNaoEssenciais = function');
        $busca  = strpos($rodape, "getElementById('aviso-cookies')");

        self::assertIsInt($gancho);
        self::assertIsInt($busca);
        self::assertLessThan(
            $busca,
            $gancho,
            'o gancho precisa existir mesmo nas telas que não imprimem o aviso'
        );
    }

    public function testOCheckboxDaTelaNaoNasceMarcado(): void
    {
        $view = (string) file_get_contents(self::RAIZ . '/app/Views/aceite.php');

        self::assertStringContainsString('name="aceite_termos"', $view);
        self::assertStringNotContainsString('required checked', $view);
        self::assertMatchesRegularExpression(
            '~<input type="checkbox" name="aceite_termos"[^>]*\brequired\b~',
            $view
        );
    }

    public function testATelaOfereceSaidaParaQuemDiscorda(): void
    {
        $view = (string) file_get_contents(self::RAIZ . '/app/Views/aceite.php');

        foreach (['/exportar', '/perfil', '/logout'] as $saida) {
            self::assertStringContainsString('href="' . $saida . '"', $view);
        }
    }

    public function testATelaLevaAosDocumentos(): void
    {
        $view = (string) file_get_contents(self::RAIZ . '/app/Views/aceite.php');

        foreach (['/termos', '/privacidade', '/cookies'] as $documento) {
            self::assertStringContainsString('href="' . $documento . '"', $view);
        }
    }

    public function testOGuardaEhChamadoNoBootstrap(): void
    {
        $bootstrap = (string) file_get_contents(self::RAIZ . '/public/index.php');

        self::assertStringContainsString('AceitePendente::exigir(', $bootstrap);

        // Com o MESMO Request do dispatch: dois cálculos do caminho divergem
        // numa barra final, e aí a rota liberada deixa de ser reconhecida.
        self::assertMatchesRegularExpression(
            '~AceitePendente::exigir\(\$aceites, \$requisicao\);.*\$router->dispatch\(\$requisicao\);~s',
            $bootstrap
        );
    }

    public function testOControllerGravaAVersaoDaConstante(): void
    {
        $controller = (string) file_get_contents(self::RAIZ . '/app/Controllers/AceiteController.php');

        self::assertStringContainsString('Termos::VERSAO', $controller);
    }

    public function testOAceitePelaTelaTambemEhValidadoNoServidor(): void
    {
        $controller = (string) file_get_contents(self::RAIZ . '/app/Controllers/AceiteController.php');

        // O `required` do navegador não vale como prova aqui também.
        self::assertStringContainsString("input('aceite_termos') === null", $controller);
        self::assertStringContainsString('Csrf::valido', $controller);
    }
}

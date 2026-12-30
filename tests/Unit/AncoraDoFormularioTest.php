<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * O redirect depois de lançar aponta para uma âncora na página.
 *
 * Isso é um acoplamento entre dois arquivos que nada mais liga: se alguém
 * renomear o `id` na view ou a âncora no controller, o navegador não reclama
 * — ele simplesmente abre a página no topo. Ou seja, a falha é exatamente o
 * bug que a âncora existe para consertar, de volta e calada. Daí o teste.
 */
final class AncoraDoFormularioTest extends TestCase
{
    private const ANCORA = 'novo-gasto';

    private function ler(string $relativo): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/' . $relativo);
    }

    public function testOControllerMandaParaAAncora(): void
    {
        self::assertStringContainsString(
            "Response::redirect('/dashboard#" . self::ANCORA . "')",
            $this->ler('app/Controllers/GastoController.php')
        );
    }

    public function testAViewTemOIdQueOControllerProcura(): void
    {
        self::assertStringContainsString(
            'id="' . self::ANCORA . '"',
            $this->ler('app/Views/dashboard.php')
        );
    }

    /** Sem o campo marcado, a página rola até o formulário mas o cursor não chega nele. */
    public function testOCampoDeFocoExisteEOScriptOProcura(): void
    {
        self::assertStringContainsString('data-foco-ao-voltar', $this->ler('app/Views/dashboard.php'));

        $footer = $this->ler('app/Views/partials/footer.php');
        self::assertStringContainsString('data-foco-ao-voltar', $footer);
        self::assertStringContainsString("'#" . self::ANCORA . "'", $footer);
    }

    /** O "+" da barra do celular aponta para a mesma âncora, de um terceiro arquivo. */
    public function testOMaisDoCelularApontaParaAAncora(): void
    {
        self::assertStringContainsString(
            'href="/dashboard#' . self::ANCORA . '"',
            $this->ler('app/Views/partials/sidebar.php')
        );
    }

    /**
     * Estando já no painel, o clique no "+" não navega — o navegador não faz
     * nada com um link para a mesma URL e a mesma âncora. Quem rola e põe o
     * cursor nesse caso é o script, pela classe .lancar.
     */
    public function testOScriptAlcancaOMaisPelaClasse(): void
    {
        self::assertStringContainsString('class="lancar"', $this->ler('app/Views/partials/sidebar.php'));

        $footer = $this->ler('app/Views/partials/footer.php');
        self::assertStringContainsString('.barra-celular .lancar', $footer);
        self::assertStringContainsString("getElementById('" . self::ANCORA . "')", $footer);
    }

    /** O anel do "+" é a marca que o distingue do bloco sólido do item atual. */
    public function testOEstiloDoMaisExiste(): void
    {
        self::assertStringContainsString(
            '.barra-celular .lancar .icone',
            $this->ler('public/css/style.css')
        );
    }
}

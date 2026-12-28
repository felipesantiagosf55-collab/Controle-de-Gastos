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
}

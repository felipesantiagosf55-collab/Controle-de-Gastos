<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testRotaExataChamaOHandler(): void
    {
        $chamou = false;
        $router = new Router();
        $router->get('/dashboard', static function () use (&$chamou): void { $chamou = true; });
        $router->dispatch(new Request('GET', '/dashboard'));

        self::assertTrue($chamou);
    }

    /**
     * O id da URL tem que vencer o do corpo. Com a precedência invertida,
     * um POST para /gastos/56/excluir com "id=59" escondido no corpo apagava
     * o lançamento 59 — qualquer formulário da página virava uma arma.
     */
    public function testIdDaUrlVenceIdDoCorpo(): void
    {
        $visto = null;
        $router = new Router();
        $router->post('/gastos/{id}/excluir', static function (Request $r) use (&$visto): void {
            $visto = $r->input('id');
        });
        $router->dispatch(new Request('POST', '/gastos/56/excluir', [], ['id' => '59']));

        self::assertSame('56', $visto);
    }

    /** Antes só o último parâmetro era lido, porque o código usava end(). */
    public function testLeMaisDeUmParametroNomeado(): void
    {
        $visto = [];
        $router = new Router();
        $router->get('/u/{usuario}/mes/{mes}', static function (Request $r) use (&$visto): void {
            $visto = ['usuario' => $r->input('usuario'), 'mes' => $r->input('mes')];
        });
        $router->dispatch(new Request('GET', '/u/7/mes/2026-12'));

        self::assertSame(['usuario' => '7', 'mes' => '2026-12'], $visto);
    }

    public function testParametroNaoAtravessaBarra(): void
    {
        $chamou = false;
        $router = new Router();
        $router->get('/gastos/{id}', static function () use (&$chamou): void { $chamou = true; });
        ob_start();
        $router->dispatch(new Request('GET', '/gastos/1/extra'));
        ob_end_clean(); // o 404 escreve na saída; aqui só interessa o roteamento

        self::assertFalse($chamou, '{id} casa um segmento só');
    }

    public function testMetodoErradoNaoCasa(): void
    {
        $chamou = false;
        $router = new Router();
        $router->post('/gastos', static function () use (&$chamou): void { $chamou = true; });
        ob_start();
        $router->dispatch(new Request('GET', '/gastos'));
        ob_end_clean();

        self::assertFalse($chamou);
    }
}

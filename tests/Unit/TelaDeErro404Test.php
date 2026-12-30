<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Request;
use App\Core\Response;
use App\Core\Router;
use PHPUnit\Framework\TestCase;

/**
 * A tela de 404.
 *
 * O que mais importa aqui não é o texto: é o CABEÇALHO. Página de erro que
 * responde 200 parece certa na tela e mente para todo o resto -- buscador
 * indexa, monitoramento não acusa, cliente HTTP acha que achou. É o engano mais
 * comum deste tipo de tela, e não aparece olhando.
 */
final class TelaDeErro404Test extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    protected function setUp(): void
    {
        $_SESSION = [];
        http_response_code(200);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        unset($_SERVER['REQUEST_URI']);
        http_response_code(200);
    }

    /**
     * Despacha um caminho e devolve o HTML que saiu.
     *
     * $_SERVER['REQUEST_URI'] é preenchido junto, e não por capricho: a primeira
     * versão deste teste só montava o Request, então uma view que ecoasse
     * REQUEST_URI imprimia string vazia e o teste de "não repete o endereço"
     * passava verde contra uma tela que repetia. Falsa confiança exatamente na
     * garantia que mais importa aqui.
     */
    private function despachar(string $caminho, string $metodo = 'GET'): string
    {
        $router = new Router();
        $router->get('/existe', static fn (): null => null);

        $_SERVER['REQUEST_URI'] = $caminho;
        $_SERVER['REQUEST_METHOD'] = $metodo;

        ob_start();
        $router->dispatch(new Request($metodo, $caminho));

        return (string) ob_get_clean();
    }

    public function testRespondeComOCabecalho404(): void
    {
        $this->despachar('/nao-existe');

        self::assertSame(404, http_response_code());
    }

    public function testRotaConhecidaNaoViraErro(): void
    {
        $this->despachar('/existe');

        self::assertSame(200, http_response_code());
    }

    public function testPostParaRotaInexistenteTambemEh404(): void
    {
        $this->despachar('/nao-existe', 'POST');

        self::assertSame(404, http_response_code());
    }

    public function testMostraATelaEnaoUmTextoSeco(): void
    {
        $html = $this->despachar('/nao-existe');

        self::assertStringContainsString('Esta página não existe', $html);
        self::assertStringContainsString('<main', $html);
    }

    /**
     * O endereço pedido NÃO é repetido na página.
     *
     * Escapar resolveria o XSS, mas não o outro problema: alguém monta uma URL
     * que parece um recado do site, tira print, e usa como golpe. A barra de
     * endereço já mostra o que foi digitado -- repetir ali não acrescenta nada
     * e abre isso.
     */
    public function testNaoRepeteOEnderecoPedido(): void
    {
        $iscas = [
            '/sua-conta-foi-bloqueada-ligue-0800-123',
            '/<script>alert(1)</script>',
            '/" onload="alert(1)',
        ];

        foreach ($iscas as $isca) {
            $html = $this->despachar($isca);
            $pedaco = trim($isca, '/');

            self::assertStringNotContainsString(
                $pedaco,
                $html,
                "a tela repetiu o endereço pedido: {$isca}"
            );
        }
    }

    public function testDeslogadoRecebeOsCaminhosDeQuemEstaDeFora(): void
    {
        $html = $this->despachar('/nao-existe');

        self::assertStringContainsString('href="/login"', $html);
        self::assertStringContainsString('href="/registrar"', $html);
        self::assertStringNotContainsString('Voltar ao painel', $html);
    }

    public function testLogadoRecebeOCaminhoDeVolta(): void
    {
        $_SESSION['user_id'] = 1;
        $_SESSION['user_name'] = 'Alguém';

        $html = $this->despachar('/nao-existe');

        self::assertStringContainsString('Voltar ao painel', $html);
        self::assertStringContainsString('href="/dashboard"', $html);
    }

    /**
     * O status é definido ANTES do require da view.
     *
     * Depois do primeiro echo o cabeçalho já foi e http_response_code() falha
     * sem avisar: a tela sai bonita e a resposta sai 200. Inverter estas duas
     * linhas é uma troca que passa em qualquer revisão visual.
     */
    public function testOStatusEhDefinidoAntesDeImprimir(): void
    {
        $fonte = (string) file_get_contents(self::RAIZ . '/app/Core/Response.php');

        $posStatus  = strpos($fonte, 'http_response_code($status)');
        $posRequire = strpos($fonte, "require dirname(__DIR__) . '/Views/'");

        self::assertIsInt($posStatus);
        self::assertIsInt($posRequire);
        self::assertLessThan($posRequire, $posStatus);
    }

    public function testViewSemStatusNaoMexeNoCodigo(): void
    {
        http_response_code(201);

        ob_start();
        Response::view('404');
        ob_get_clean();

        self::assertSame(201, http_response_code(), 'view() sem status não deve alterar a resposta');
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Os botões de reabrir e fechar de novo, e o caminho que eles usam. */
final class TelaDoHistoricoTest extends TestCase
{
    private static function arquivo(string $caminho): string
    {
        return (string) file_get_contents(__DIR__ . '/../../' . $caminho);
    }

    /** Escrita é POST: um GET de reabrir mês seria disparado por um link qualquer. */
    public function testAsRotasDeReabrirEFecharSaoPost(): void
    {
        $index = self::arquivo('public/index.php');

        self::assertStringContainsString("\$router->post('/historico/reabrir'", $index);
        self::assertStringContainsString("\$router->post('/historico/refechar'", $index);
        self::assertStringNotContainsString("\$router->get('/historico/reabrir'", $index);
    }

    /** Sem o token, outro site conseguiria reabrir o mês de alguém logado. */
    public function testOsFormulariosLevamOToken(): void
    {
        $view = self::arquivo('app/Views/historico.php');

        self::assertMatchesRegularExpression(
            '{<form method="post" action="/historico/.*?<input type="hidden" name="_csrf"}s',
            $view,
            'o formulário do histórico precisa mandar o _csrf'
        );
        self::assertStringContainsString('name="mes"', $view);
    }

    /**
     * Mês reaberto não mostra os valores guardados.
     *
     * Eles são de antes da reabertura e vão mudar no fechamento: exibi-los
     * seria mostrar um número que já se sabe que não vale.
     */
    public function testOMesReabertoNaoExibeOsTotaisVelhos(): void
    {
        $view = self::arquivo('app/Views/historico.php');

        self::assertMatchesRegularExpression(
            '/if \(\$reaberto\).*?Os valores são refeitos ao fechar/s',
            $view
        );
    }

    /** A mensagem de bloqueio precisa dizer qual é a saída. */
    public function testQuemBarraOLancamentoApontaOCaminho(): void
    {
        self::assertStringContainsString(
            'Reabra ele no histórico',
            self::arquivo('app/Controllers/GastoController.php')
        );
        self::assertStringContainsString(
            'reabra ele no histórico',
            self::arquivo('app/Services/ImportacaoService.php')
        );
    }
}

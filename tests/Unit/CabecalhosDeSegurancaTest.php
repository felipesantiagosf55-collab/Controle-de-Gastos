<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\CabecalhosDeSeguranca;
use PHPUnit\Framework\TestCase;

final class CabecalhosDeSegurancaTest extends TestCase
{
    public function testMandaOsTresCabecalhos(): void
    {
        self::assertSame(
            [
                'X-Content-Type-Options' => 'nosniff',
                'X-Frame-Options' => 'DENY',
                'Referrer-Policy' => 'same-origin',
            ],
            CabecalhosDeSeguranca::lista()
        );
    }

    /**
     * DENY, não SAMEORIGIN: o app não se coloca em iframe nenhum. O teste existe
     * para que afrouxar isso seja uma decisão, e não um descuido num refactor.
     */
    public function testONaoEnquadramentoEOTotal(): void
    {
        self::assertSame('DENY', CabecalhosDeSeguranca::lista()['X-Frame-Options']);
    }

    /**
     * Mesma guarda do fuso: um ponto de entrada novo em public/ que esqueça de
     * mandar os cabeçalhos serve páginas desprotegidas sem ninguém notar.
     */
    public function testTodoPontoDeEntradaMandaOsCabecalhos(): void
    {
        $entradas = glob(dirname(__DIR__, 2) . '/public/*.php') ?: [];

        self::assertNotSame([], $entradas, 'nenhum ponto de entrada encontrado');

        foreach ($entradas as $arquivo) {
            self::assertStringContainsString(
                'CabecalhosDeSeguranca::enviar()',
                (string) file_get_contents($arquivo),
                basename($arquivo) . ' não manda os cabeçalhos de segurança'
            );
        }
    }

    /**
     * O .htaccess cobre o que o PHP não alcança (CSS, fontes, fotos enviadas).
     * Se alguém tirar o bloco, os estáticos passam a sair sem cabeçalho e nada
     * mais avisaria.
     */
    public function testOHtaccessCobreOsArquivosEstaticos(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/public/.htaccess');

        foreach (array_keys(CabecalhosDeSeguranca::lista()) as $cabecalho) {
            self::assertStringContainsString($cabecalho, $htaccess, $cabecalho . ' sumiu do .htaccess');
        }

        // setifempty, senão o Apache acrescenta ao que o PHP já mandou e a
        // resposta sai com cada cabeçalho duplicado.
        self::assertStringContainsString('setifempty', $htaccess);
        self::assertStringNotContainsString('Header always set X-Frame', $htaccess);
    }
}

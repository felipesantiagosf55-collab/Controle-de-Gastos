<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Services\DashboardService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O mês vem da URL, então vem do usuário: nada do que chega ali é confiável.
 *
 * mesValido() e somarMeses() são privados de propósito — são detalhe do
 * serviço, não API. O teste chama por reflexão em vez de afrouxar a
 * visibilidade só para poder testar.
 */
final class MesDoPainelTest extends TestCase
{
    private function valido(?string $pedido, string $corrente = '2026-12'): string
    {
        $m = new \ReflectionMethod(DashboardService::class, 'mesValido');
        return (string) $m->invoke(null, $pedido, $corrente);
    }

    private function somar(string $mes, int $quantos): string
    {
        $m = new \ReflectionMethod(DashboardService::class, 'somarMeses');
        return (string) $m->invoke(null, $mes, $quantos);
    }

    public function testAceitaUmMesPassado(): void
    {
        self::assertSame('2026-03', $this->valido('2026-03'));
        self::assertSame('2019-11', $this->valido('2019-11'));
    }

    public function testAceitaOProprioMesCorrente(): void
    {
        self::assertSame('2026-12', $this->valido('2026-12'));
    }

    /** Sem mês na URL é o caso normal: abrir /dashboard. */
    public function testSemPedidoDaOCorrente(): void
    {
        self::assertSame('2026-12', $this->valido(null));
        self::assertSame('2026-12', $this->valido(''));
    }

    /**
     * Mês futuro cai para o corrente: não há o que mostrar, e aceitar abriria
     * caminho para passear por milhares de meses vazios à frente.
     */
    public function testMesFuturoCaiNoCorrente(): void
    {
        self::assertSame('2026-12', $this->valido('2027-01'));
        self::assertSame('2026-12', $this->valido('9999-12'));
    }

    #[DataProvider('lixoQuePodeChegarNaUrl')]
    public function testLixoCaiNoCorrente(string $pedido): void
    {
        self::assertSame('2026-12', $this->valido($pedido));
    }

    /** @return array<string, array{string}> */
    public static function lixoQuePodeChegarNaUrl(): array
    {
        return [
            'mes 00' => ['2026-00'],
            'mes 13' => ['2026-13'],
            'so o ano' => ['2026'],
            'com dia' => ['2026-12-01'],
            'barra' => ['2026/12'],
            'letras' => ['dezembro'],
            'sql' => ["2026-12' OR '1'='1"],
            'script' => ['<script>alert(1)</script>'],
            'negativo' => ['-2026-12'],
            'espacos dentro' => ['2026 - 12'],
            'muito longo' => [str_repeat('9', 400)],
        ];
    }

    /** Espaço em volta é erro de digitação, não lixo: vale aparar. */
    public function testEspacoEmVoltaEAparado(): void
    {
        self::assertSame('2026-03', $this->valido('  2026-03  '));
    }

    public function testSomarMesesViraOAno(): void
    {
        self::assertSame('2026-12', $this->somar('2027-01', -1));
        self::assertSame('2027-01', $this->somar('2026-12', 1));
        self::assertSame('2026-02', $this->somar('2026-01', 1));
    }

    /**
     * Janeiro menos um mês não pode cair em "2025-12-31" e virar dezembro por
     * acidente de dia: somarMeses ancora no dia 1 justamente por isso.
     */
    public function testSomarMesesNaoTropecaEmMesCurto(): void
    {
        self::assertSame('2026-02', $this->somar('2026-03', -1));
        self::assertSame('2026-03', $this->somar('2026-02', 1));
    }
}

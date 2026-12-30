<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Entrada;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EntradaTest extends TestCase
{
    /**
     * O ponto é ambíguo em português: milhar em "1.234", decimal em "1.23".
     * Errar isso faz um gasto de mil e duzentos virar um de um e vinte e três.
     *
     * @return array<string, array{string, float}>
     */
    public static function valoresValidos(): array
    {
        return [
            'inteiro simples'          => ['1234', 1234.00],
            'decimal com vírgula'      => ['1234,56', 1234.56],
            'decimal com ponto'        => ['1234.56', 1234.56],
            'milhar e decimal'         => ['1.234,56', 1234.56],
            'milhar sem decimal'       => ['1.234', 1234.00],
            'milhão'                   => ['1.234.567,89', 1234567.89],
            'com símbolo e espaço'     => ['R$ 1.234,56', 1234.56],
            'espaços nas pontas'       => ['  99,90  ', 99.90],
            'centavos'                 => ['0,50', 0.50],
            'uma casa decimal'         => ['1.234,5', 1234.50],
        ];
    }

    #[DataProvider('valoresValidos')]
    public function testLeValoresEscritosComoBrasileiroEscreve(string $entrada, float $esperado): void
    {
        self::assertSame($esperado, Entrada::dinheiro($entrada));
    }

    /** @return array<string, array{mixed}> */
    public static function valoresInvalidos(): array
    {
        return [
            'letras no meio'      => ['1Livros'],
            'letra no fim'        => ['15o'],
            'só letras'           => ['abc'],
            'vazio'               => [''],
            'só espaço'           => ['   '],
            'zero'                => ['0'],
            'negativo'            => ['-50'],
            'vírgula dobrada'     => ['1,,'],
            'três casas decimais' => ['12,345'],
            'milhar quebrado'     => ['1.2345'],
            'formato americano'   => ['1,234.56'],
            'nulo'                => [null],
        ];
    }

    /**
     * Entrada suja tem que voltar como erro, não ser "limpa" até virar número:
     * a versão anterior apagava as letras e aceitava "1Livros" como R$ 1,00.
     */
    #[DataProvider('valoresInvalidos')]
    public function testRecusaQualquerCoisaQueNaoSejaNumero(mixed $entrada): void
    {
        self::assertNull(Entrada::dinheiro($entrada));
    }

    public function testDataAceitaIsoValidaERecusaDiaInexistente(): void
    {
        self::assertSame('2026-02-28', Entrada::data('2026-02-28'));
        self::assertNull(Entrada::data('2026-02-31'));
        self::assertNull(Entrada::data('28/02/2026'));
        self::assertNull(Entrada::data(''));
    }

    public function testTextoCortaNoLimiteERecusaVazio(): void
    {
        self::assertSame('Mercado', Entrada::texto('  Mercado  '));
        self::assertNull(Entrada::texto('   '));
        self::assertSame(5, mb_strlen((string) Entrada::texto('abcdefghij', 5)));
    }

    public function testInteiroEntreRespeitaOsLimites(): void
    {
        self::assertSame(10, Entrada::inteiroEntre('10', 1, 31));
        self::assertSame(1, Entrada::inteiroEntre('1', 1, 31));
        self::assertSame(31, Entrada::inteiroEntre('31', 1, 31));
        self::assertNull(Entrada::inteiroEntre('0', 1, 31));
        self::assertNull(Entrada::inteiroEntre('32', 1, 31));
        self::assertNull(Entrada::inteiroEntre('abc', 1, 31));
    }
}

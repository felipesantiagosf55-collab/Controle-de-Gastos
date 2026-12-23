<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Paleta;
use PHPUnit\Framework\TestCase;

final class PaletaTest extends TestCase
{
    public function testTemOitoCoresCategoricas(): void
    {
        self::assertCount(8, Paleta::CATEGORICAS);
    }

    /**
     * A ORDEM é o mecanismo de segurança para daltonismo: os pares vizinhos
     * foram escolhidos para terem separação suficiente. Reordenar quebra isso
     * em silêncio, então o teste fixa a ordem.
     */
    public function testAOrdemDasCoresEstaFixa(): void
    {
        self::assertSame(
            ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17', '#6a4ce2', '#ec4647'],
            array_keys(Paleta::CATEGORICAS)
        );
    }

    public function testAceitaCorDaPaletaEANeutra(): void
    {
        self::assertTrue(Paleta::valida('#257de0'));
        self::assertTrue(Paleta::valida('#6B7280'), 'a comparação ignora maiúsculas');
        self::assertTrue(Paleta::valida(Paleta::NEUTRA));
    }

    public function testCorDeForaViraANeutra(): void
    {
        self::assertSame(Paleta::NEUTRA, Paleta::ouPadrao('#ff00ff'));
        self::assertSame(Paleta::NEUTRA, Paleta::ouPadrao('javascript:alert(1)'));
        self::assertSame(Paleta::NEUTRA, Paleta::ouPadrao(''));
        self::assertSame('#257de0', Paleta::ouPadrao('#257DE0'));
    }

    /**
     * Cada matiz claro precisa do seu passo escuro — se faltar um, aquela
     * categoria fica com o tom claro sobre o cartão escuro e some.
     */
    public function testTodoMatizTemPassoEscuro(): void
    {
        self::assertSame(
            array_keys(Paleta::CATEGORICAS),
            array_keys(Paleta::CATEGORICAS_ESCURAS),
            'A tabela escura tem de cobrir os mesmos matizes, na mesma ordem.'
        );
    }

    /** O SVG não pode levar hex cravado: quem troca de tom é a folha de estilo. */
    public function testCorCssUsaVariavelComReserva(): void
    {
        self::assertSame('var(--c-azul, #257de0)', Paleta::corCss('#257de0'));
        self::assertSame('var(--c-vermelho, #ec4647)', Paleta::corCss('#EC4647'));
    }

    /**
     * Isto entra num atributo `style`. Cor desconhecida — ou qualquer coisa
     * que chegue no lugar dela — vira o neutro, nunca é repassada adiante.
     */
    public function testCorCssNaoRepassaValorDesconhecido(): void
    {
        foreach (['#123456', 'red; background:url(x)', '', 'var(--x)'] as $entrada) {
            self::assertSame('var(--c-neutra, ' . Paleta::NEUTRA . ')', Paleta::corCss($entrada));
        }
    }
}

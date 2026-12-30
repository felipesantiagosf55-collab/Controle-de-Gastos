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

    /**
     * --tinta-fraca não pode voltar a ser cor de texto.
     *
     * Medida contra as superfícies desta folha, ela dá 3,2:1 e 3,1:1 no tema
     * claro, 3,8:1 e 4,0:1 no escuro — texto pede 4,5:1. Ela servia de cor de
     * texto em sete pontos (cabeçalho de tabela, dica, estado vazio, linha
     * arquivada, botão de excluir, ciclo do cartão, gráfico vazio) e todos
     * foram para --tinta-media, que dá acima de 6:1 nos dois temas.
     *
     * Acima de 3:1 ela passaria em texto GRANDE (24px, ou 18,66px em negrito),
     * mas não há texto grande em cinza nesta folha: os sete usos eram de 13 a
     * 15px. Se um dia houver, este teste é o lugar de abrir a exceção —
     * deliberadamente, e não por descuido.
     */
    public function testATintaFracaNaoEhUsadaComoCorDeTexto(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/css/style.css');

        // O (^|[^-]) evita casar "border-color", que é contorno e não texto:
        // ali 3:1 basta, e o contorno do avatar usa a fraca de propósito.
        self::assertSame(
            0,
            preg_match_all('~(^|[^-])color:\s*var\(--tinta-fraca\)~m', $css),
            'texto em --tinta-fraca fica abaixo de 4,5:1; use --tinta-media'
        );
    }

    /**
     * As três tintas continuam sendo três degraus distintos.
     *
     * Levar tudo que era fraco para a média só não achata a hierarquia porque
     * a média e a tinta cheia ainda estão longe uma da outra: 6,4:1 contra
     * 15,4:1 no claro. Igualar dois tokens resolveria o contraste e apagaria a
     * diferença entre texto principal e secundário.
     */
    public function testAsTresTintasSaoDegrausDiferentes(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/css/style.css');
        $achado = [];

        preg_match_all('~--tinta(-media|-fraca)?:\s*(#[0-9a-fA-F]{6})~', $css, $achado, PREG_SET_ORDER);

        $porNome = [];
        foreach ($achado as $linha) {
            $porNome['tinta' . $linha[1]][] = strtolower($linha[2]);
        }

        self::assertCount(3, $porNome, 'esperava tinta, tinta-media e tinta-fraca');

        foreach (['tinta', 'tinta-media', 'tinta-fraca'] as $nome) {
            self::assertNotEmpty($porNome[$nome] ?? []);
        }

        // Nenhum valor se repete entre dois degraus, em nenhum tema.
        foreach ([0, 1] as $tema) {
            $doTema = [
                $porNome['tinta'][$tema] ?? null,
                $porNome['tinta-media'][$tema] ?? null,
                $porNome['tinta-fraca'][$tema] ?? null,
            ];
            self::assertSame($doTema, array_values(array_unique($doTema)));
        }
    }
}

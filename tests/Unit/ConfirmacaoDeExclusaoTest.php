<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Toda exclusão pergunta antes, e a pergunta diz o que vai sumir.
 *
 * Antes, quatro das cinco perguntavam "Excluir esta categoria?" — sem dizer
 * qual. E a única que dizia o nome o fazia dentro de uma string de JavaScript
 * no atributo, que é onde mora a armadilha: $e() vira apóstrofo em &#039;, o
 * HTML decodifica de volta para ' antes de o JavaScript compilar, e a string
 * fecha no meio. O handler não compilava, onsubmit virava null e o formulário
 * enviava sem perguntar nada.
 */
final class ConfirmacaoDeExclusaoTest extends TestCase
{
    /** Tem os dois freios próprios (senha + digitar EXCLUIR), não usa diálogo. */
    private const SEM_DIALOGO = ['/perfil/excluir'];

    private static function views(): string
    {
        return __DIR__ . '/../../app/Views/';
    }

    /** @return array<string, array{string}> */
    public static function viewsComExclusao(): array
    {
        $casos = [];

        foreach (glob(self::views() . '*.php') ?: [] as $arquivo) {
            if (str_contains((string) file_get_contents($arquivo), '/excluir')) {
                $casos[basename($arquivo)] = [basename($arquivo)];
            }
        }

        return $casos;
    }

    /**
     * Todo formulário de exclusão tem data-confirmar.
     *
     * É o teste que importa: um formulário de exclusão novo, sem pergunta,
     * para aqui em vez de ir para produção apagando no primeiro clique.
     */
    #[DataProvider('viewsComExclusao')]
    public function testTodoFormularioDeExclusaoPerguntaAntes(string $view): void
    {
        $fonte = (string) file_get_contents(self::views() . $view);

        preg_match_all('/<form\b[^>]*>/s', $fonte, $achados);

        $semPergunta = [];

        foreach ($achados[0] as $tag) {
            if (!str_contains($tag, '/excluir')) {
                continue;
            }

            foreach (self::SEM_DIALOGO as $rota) {
                if (str_contains($tag, 'action="' . $rota . '"')) {
                    continue 2;
                }
            }

            if (!str_contains($tag, 'data-confirmar=')) {
                $semPergunta[] = preg_replace('/\s+/', ' ', $tag);
            }
        }

        self::assertSame([], $semPergunta, "formulário de exclusão sem confirmação em {$view}");
    }

    /**
     * A pergunta nomeia o que apaga.
     *
     * "Excluir esta categoria?" numa tabela de oito categorias não diz nada:
     * a pessoa confirma sem saber qual linha clicou. Cada data-confirmar
     * precisa interpolar algo da linha.
     */
    #[DataProvider('viewsComExclusao')]
    public function testAPerguntaNomeiaOQueApaga(string $view): void
    {
        $fonte = (string) file_get_contents(self::views() . $view);

        preg_match_all('/data-confirmar="([^"]*)"/', $fonte, $achados);

        if ($achados[1] === []) {
            self::assertStringContainsString('/perfil/excluir', $fonte, "nenhuma confirmação em {$view}");

            return;
        }

        foreach ($achados[1] as $mensagem) {
            self::assertMatchesRegularExpression(
                '/<\?=/',
                $mensagem,
                "a confirmação de {$view} não diz o que apaga: {$mensagem}"
            );
        }
    }

    /** Nenhuma volta a pôr o texto dentro de string de JavaScript. */
    #[DataProvider('viewsComExclusao')]
    public function testNenhumaUsaConfirmInline(string $view): void
    {
        $fonte = (string) file_get_contents(self::views() . $view);

        self::assertStringNotContainsString(
            'confirm(',
            $fonte,
            "{$view} voltou a chamar confirm() no atributo — ver o apóstrofo no README"
        );
    }

    /** Sem o handler delegado, todo data-confirmar vira enfeite. */
    public function testORodapeLeODataConfirmar(): void
    {
        $rodape = (string) file_get_contents(self::views() . 'partials/footer.php');

        self::assertStringContainsString("form[data-confirmar]", $rodape);
        self::assertStringContainsString('form.dataset.confirmar', $rodape);
        // No submit, não no click: Enter dentro do formulário também envia.
        self::assertStringContainsString("addEventListener('submit'", $rodape);
    }
}

<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O site não carrega nada de terceiro, e não grava cookie além do de sessão.
 *
 * Este teste existe no lugar do aviso de cookies, que foi removido. O aviso
 * tinha dois botões onde nenhum dos dois mudava o que era carregado: não
 * protegia ninguém, e um "Rejeitar todos" que não rejeita nada ensina a clicar
 * em caixa de consentimento sem ler.
 *
 * O que o aviso prometia -- "se algo não essencial entrar, você é perguntado"
 * -- ele nunca teve como cumprir: quem colasse uma tag de analytics
 * simplesmente não chamaria o gancho, e o banner continuaria na tela sem
 * efeito. Um teste cumpre: o CI fica vermelho no mesmo commit.
 *
 * LIMITE, dito de frente: isto pega a forma como rastreamento de fato entra num
 * projeto -- uma tag colada, um @import de fonte, um iframe, um pixel. NÃO pega
 * JavaScript que monte a URL em tempo de execução. Contra isso não há teste de
 * texto que valha; vale revisão. Não confunda verde aqui com garantia.
 */
final class SemRastreamentoTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    /**
     * O único setcookie do projeto, e o que ele faz.
     *
     * Não é um cookie novo: é a linha que APAGA o de sessão no logout. Se um
     * segundo aparecer, este teste cai e alguém tem de justificar.
     */
    private const SETCOOKIE_PERMITIDO = 'app/Services/AuthService.php';

    public function testNenhumRecursoVemDeFora(): void
    {
        $achados = [];

        foreach ($this->arquivosDaInterface() as $caminho) {
            $texto = (string) file_get_contents($caminho);
            $relativo = str_replace('\\', '/', substr($caminho, strlen(self::RAIZ) + 1));

            // src= e href= apontando para outro domínio, em qualquer aspas.
            if (preg_match_all('~(?:src|href)\s*=\s*["\']https?://([^"\'/]+)~i', $texto, $m)) {
                foreach ($m[1] as $dominio) {
                    $achados[] = "{$relativo}: carrega de {$dominio}";
                }
            }

            // @import de CSS, que é como fonte de terceiro costuma entrar.
            if (preg_match_all('~@import\s+(?:url\()?["\']?https?://([^"\')\s]+)~i', $texto, $m)) {
                foreach ($m[1] as $dominio) {
                    $achados[] = "{$relativo}: @import de {$dominio}";
                }
            }
        }

        self::assertSame(
            [],
            $achados,
            "Entrou recurso de terceiro. Se for intencional, o site passou a ter cookie não "
            . "essencial: a Política de Cookies precisa mudar, Termos::VERSAO precisa subir e o "
            . "aviso de consentimento precisa voltar -- com botões que façam alguma coisa.\n"
            . implode("\n", $achados)
        );
    }

    public function testSoExisteUmSetcookieEEhODoLogout(): void
    {
        $achados = [];

        foreach ($this->arquivosPhpDaAplicacao() as $caminho) {
            $relativo = str_replace('\\', '/', substr($caminho, strlen(self::RAIZ) + 1));

            if ($relativo === self::SETCOOKIE_PERMITIDO) {
                continue;
            }

            if ($this->chamaSetcookie((string) file_get_contents($caminho))) {
                $achados[] = $relativo;
            }
        }

        self::assertSame(
            [],
            $achados,
            "setcookie fora de " . self::SETCOOKIE_PERMITIDO . ". Cookie novo precisa de base "
            . "legal declarada na Política de Cookies antes de existir.\n" . implode("\n", $achados)
        );
    }

    /** O permitido é mesmo o do logout, e não virou outra coisa com o tempo. */
    public function testOSetcookiePermitidoApagaEmVezDeGravar(): void
    {
        $texto = (string) file_get_contents(self::RAIZ . '/' . self::SETCOOKIE_PERMITIDO);

        self::assertMatchesRegularExpression(
            "~setcookie\(\\\$nomeDoCookie,\s*''~",
            $texto,
            'o setcookie do logout passou a gravar valor: isso é um cookie novo'
        );
    }

    /**
     * O gancho continua de pé mesmo sem aviso na tela.
     *
     * É o que dá a quem for introduzir algo não essencial um lugar para
     * perguntar antes, em vez de nenhum.
     */
    public function testOGanchoContinuaExistindo(): void
    {
        $rodape = (string) file_get_contents(self::RAIZ . '/app/Views/partials/footer.php');

        self::assertStringContainsString('window.cookiesNaoEssenciais = function', $rodape);
    }

    public function testNaoSobrouAvisoDeCookiesNaTela(): void
    {
        foreach ($this->arquivosDaInterface() as $caminho) {
            self::assertStringNotContainsString(
                'data-cookies=',
                (string) file_get_contents($caminho),
                'voltou um botão de consentimento: se há o que consentir, o teste de recursos '
                . 'de terceiro acima deveria estar vermelho junto'
            );
        }
    }

    /** A Política de Cookies não pode prometer um aviso que não existe. */
    #[DataProvider('frasesQueAPoliticaPrecisaTer')]
    public function testAPoliticaDescreveOQueExiste(string $frase): void
    {
        $pagina = (string) file_get_contents(self::RAIZ . '/app/Views/cookies.php');

        self::assertStringContainsString($frase, $pagina);
    }

    /** @return array<string, array{string}> */
    public static function frasesQueAPoliticaPrecisaTer(): array
    {
        return [
            'diz que nao ha aviso' => ['não há aviso de cookies neste site'],
            'diz que nao ha terceiros' => ['Cookies de terceiros'],
        ];
    }

    /** @return list<string> */
    private function arquivosDaInterface(): array
    {
        return array_merge(
            $this->varrer(self::RAIZ . '/app/Views', ['php']),
            $this->varrer(self::RAIZ . '/public/css', ['css']),
            $this->varrer(self::RAIZ . '/public/js', ['js'])
        );
    }

    /** @return list<string> */
    private function arquivosPhpDaAplicacao(): array
    {
        return array_merge(
            $this->varrer(self::RAIZ . '/app', ['php']),
            $this->varrer(self::RAIZ . '/public', ['php'])
        );
    }

    /**
     * O arquivo CHAMA setcookie, ou só fala dele?
     *
     * A primeira versão deste teste procurava a palavra, e acusou o comentário
     * que explica por que o site não tem cookie não essencial. Teste que dispara
     * em documentação ensina a parar de documentar -- ou a contornar o teste.
     * token_get_all separa código de comentário sem adivinhação.
     */
    private function chamaSetcookie(string $codigo): bool
    {
        foreach (token_get_all($codigo) as $token) {
            if (!is_array($token) || $token[0] !== T_STRING) {
                continue;
            }

            if (strtolower($token[1]) === 'setcookie') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $extensoes
     * @return list<string>
     */
    private function varrer(string $pasta, array $extensoes): array
    {
        if (!is_dir($pasta)) {
            return [];
        }

        $encontrados = [];
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($pasta));

        foreach ($iterador as $arquivo) {
            if (!$arquivo instanceof \SplFileInfo || !$arquivo->isFile()) {
                continue;
            }

            if (in_array(strtolower($arquivo->getExtension()), $extensoes, true)) {
                $encontrados[] = $arquivo->getPathname();
            }
        }

        sort($encontrados);

        return $encontrados;
    }
}

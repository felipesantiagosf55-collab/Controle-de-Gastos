<?php
declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Os três endpoints de fora do roteador têm a mesma tranca.
 *
 * migrate.php, backup.php e sonda.php não passam pelo index.php, então não
 * herdam nem sessão nem AuthMiddleware: cada um carrega a própria tranca. Um
 * deles sem ela é um buraco aberto — backup.php despeja os dados financeiros
 * de todas as contas em texto puro.
 *
 * O teste é de código-fonte, e isso é o que dá para fazer de honesto aqui:
 * executá-los de verdade exigiria HTTP, e em CLI http_response_code() não
 * produz status nenhum. O que se garante é a FORMA da tranca, que é onde o
 * erro costuma entrar num refactor.
 */
final class EndpointsProtegidosTest extends TestCase
{
    private const MINIMO = 32;

    /** @return array<string, array{string, string}> arquivo e nome do token */
    public static function endpoints(): array
    {
        return [
            'migrate.php' => ['migrate.php', 'MIGRATION_TOKEN'],
            'backup.php' => ['backup.php', 'BACKUP_TOKEN'],
            'sonda.php' => ['sonda.php', 'SONDA_TOKEN'],
        ];
    }

    private static function fonte(string $arquivo): string
    {
        $caminho = __DIR__ . '/../../public/' . $arquivo;

        self::assertFileExists($caminho, "{$arquivo} sumiu");

        return (string) file_get_contents($caminho);
    }

    #[DataProvider('endpoints')]
    public function testLeOTokenDaConfiguracaoENaoDoCodigo(string $arquivo, string $token): void
    {
        self::assertStringContainsString(
            "Config::get('{$token}'",
            self::fonte($arquivo),
            "{$arquivo} precisa ler {$token} do .env, nunca ter o valor embutido"
        );
    }

    /**
     * hash_equals, nunca === nem ==.
     *
     * === vaza o tamanho do prefixo acertado pelo tempo de comparação; == em
     * PHP ainda faz malabarismo de tipo. hash_equals compara em tempo
     * constante, e é o único aceitável para segredo.
     */
    #[DataProvider('endpoints')]
    public function testComparaOTokenEmTempoConstante(string $arquivo, string $token): void
    {
        $fonte = self::fonte($arquivo);

        self::assertStringContainsString('hash_equals($tokenEsperado, $tokenRecebido)', $fonte);
        self::assertDoesNotMatchRegularExpression(
            '/\$tokenEsperado\s*={2,3}\s*\$tokenRecebido/',
            $fonte,
            "{$arquivo} compara o token com igualdade comum"
        );
    }

    /** Token curto é token adivinhável; sem um mínimo, .env vazio liberaria tudo. */
    #[DataProvider('endpoints')]
    public function testExigeTokenLongo(string $arquivo, string $token): void
    {
        $fonte = self::fonte($arquivo);

        self::assertMatchesRegularExpression(
            '/const TAMANHO_MINIMO_TOKEN = (\d+);/',
            $fonte,
            "{$arquivo} não declara tamanho mínimo de token"
        );

        preg_match('/const TAMANHO_MINIMO_TOKEN = (\d+);/', $fonte, $achado);

        self::assertGreaterThanOrEqual(self::MINIMO, (int) ($achado[1] ?? 0));
        self::assertStringContainsString(
            'strlen($tokenEsperado) < TAMANHO_MINIMO_TOKEN',
            $fonte,
            "{$arquivo} declara o mínimo mas não o aplica"
        );
    }

    /** Todo token novo precisa aparecer no .env.example, senão ninguém o descobre. */
    #[DataProvider('endpoints')]
    public function testOTokenEstaDocumentadoNoEnvExample(string $arquivo, string $token): void
    {
        $exemplo = (string) file_get_contents(__DIR__ . '/../../.env.example');

        self::assertStringContainsString("{$token}=", $exemplo);
    }

    /** O .env de verdade nunca entra no repositório. */
    public function testOEnvContinuaIgnorado(): void
    {
        $gitignore = (string) file_get_contents(__DIR__ . '/../../.gitignore');

        self::assertMatchesRegularExpression('/^\.env\s*$/m', $gitignore);
    }
}

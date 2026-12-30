<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\BackupGeralService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * O backup geral é o oposto da exportação do usuário: aqui o certo é levar
 * tudo de todo mundo. O que precisa de guarda é o que **não** pode ir junto —
 * o hash da senha — e o fato de o arquivo não ficar ao alcance da web.
 */
final class BackupGeralServiceTest extends TestCase
{
    private PDO $pdo;
    private string $pasta;
    private BackupGeralService $backup;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;

        $this->pasta = sys_get_temp_dir() . '/backup-teste-' . bin2hex(random_bytes(6));
        $this->backup = new BackupGeralService($pdo, $this->pasta);

        $pdo->exec(
            "INSERT INTO usuarios (id, nome, email, senha)
             VALUES (1, 'Ana', 'ana@local.test', '\$2y\$10\$hashSuperSecretoDaAna1234567890abcdefghij')"
        );
        $pdo->exec(
            "INSERT INTO usuarios (id, nome, email, senha)
             VALUES (2, 'Bruno', 'bruno@local.test', '\$2y\$10\$hashSuperSecretoDoBruno123456789abcdefg')"
        );
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (10, 1, 'Mercado', 'variavel', '#00b894')");
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (20, 2, 'Lazer', 'variavel', '#f47230')");

        $this->gasto(1, 10, 'PADARIA DA ANA', 10.00);
        $this->gasto(2, 20, 'CINEMA DO BRUNO', 20.00);
    }

    protected function tearDown(): void
    {
        // setUp() pula o teste quando não há MySQL, e pula antes de definir
        // $pasta. O tearDown roda mesmo assim, e ler uma propriedade tipada
        // não inicializada é Error, não aviso: o teste pulado virava erro, e
        // a suíte inteira saía com código 2. isset() não estoura nesse caso.
        if (!isset($this->pasta)) {
            return;
        }

        foreach (glob($this->pasta . '/*') ?: [] as $arquivo) {
            @unlink($arquivo);
        }
        foreach (glob($this->pasta . '/.*') ?: [] as $oculto) {
            if (!is_dir($oculto)) {
                @unlink($oculto);
            }
        }
        @rmdir($this->pasta);
    }

    private function gasto(int $usuario, int $categoria, string $descricao, float $valor): void
    {
        $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (?, ?, ?, ?, 'gasto', '2026-12-05')"
        )->execute([$usuario, $categoria, $descricao, $valor]);
    }

    private function conteudo(string $caminho): string
    {
        $texto = file_get_contents($caminho);
        self::assertNotFalse($texto);

        return $texto;
    }

    public function testLevaTodasAsContas(): void
    {
        $feito = $this->backup->gerar();
        $json = $this->conteudo($feito['caminho']);

        self::assertSame(2, $feito['usuarios']);
        self::assertStringContainsString('PADARIA DA ANA', $json);
        self::assertStringContainsString('CINEMA DO BRUNO', $json);
    }

    /** O ponto do arquivo: ele é o que sobra se o banco se perder. */
    public function testCadaContaVemComSeusPropriosDados(): void
    {
        $dados = json_decode($this->conteudo($this->backup->gerar()['caminho']), true);

        $porEmail = array_column($dados['contas'], null, 'email');

        self::assertSame('PADARIA DA ANA', $porEmail['ana@local.test']['dados']['lancamentos'][0]['descricao']);
        self::assertSame('CINEMA DO BRUNO', $porEmail['bruno@local.test']['dados']['lancamentos'][0]['descricao']);
        self::assertCount(1, $porEmail['ana@local.test']['dados']['categorias']);
    }

    /**
     * O que separa um backup de dados de um vazamento de credenciais. Com o
     * hash dentro, o arquivo vira material para quebra de senha offline.
     */
    public function testNuncaLevaOHashDaSenha(): void
    {
        $json = $this->conteudo($this->backup->gerar()['caminho']);

        self::assertStringNotContainsString('hashSuperSecretoDaAna', $json);
        self::assertStringNotContainsString('hashSuperSecretoDoBruno', $json);
        self::assertStringNotContainsString('$2y$', $json);

        // Com aspas: é assim que uma chave aparece no JSON. Sem elas o teste
        // tropeçaria na própria nota do arquivo, que explica por que não há
        // hash de senha aqui — e passaria a testar a redação, não os dados.
        self::assertStringNotContainsString('"senha"', $json);
    }

    public function testGravaForaDaPastaPublica(): void
    {
        $caminho = $this->backup->gerar()['caminho'];

        self::assertFileExists($caminho);
        self::assertStringNotContainsString(DIRECTORY_SEPARATOR . 'public', $caminho);
    }

    /** Cinto e suspensório: se a pasta um dia for servida, o Apache nega. */
    public function testAPastaGanhaHtaccessQueNegaTudo(): void
    {
        $this->backup->gerar();

        $htaccess = $this->pasta . '/.htaccess';
        self::assertFileExists($htaccess);
        self::assertStringContainsString('denied', $this->conteudo($htaccess));
    }

    public function testNomeDoArquivoLevaSufixoAleatorio(): void
    {
        $um = $this->backup->gerar()['nome'];
        $outro = $this->backup->gerar()['nome'];

        self::assertNotSame($um, $outro);
        self::assertMatchesRegularExpression('/^backup-\d{4}-\d{2}-\d{2}-\d{6}-[0-9a-f]{8}\.json$/', $um);
    }

    public function testGuardaNoMaximoCincoEApagaOsMaisVelhos(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->backup->gerar();
        }

        self::assertCount(5, glob($this->pasta . '/backup-*.json') ?: []);
    }

    public function testIdadeDoUltimoComecaNulaEDepoisFicaPertoDeZero(): void
    {
        self::assertNull($this->backup->diasDesdeOUltimo());

        $this->backup->gerar();

        self::assertLessThan(0.01, $this->backup->diasDesdeOUltimo());
    }

    public function testContaOsRegistrosQueGuardou(): void
    {
        $feito = $this->backup->gerar();

        // 2 categorias + 2 lançamentos, somando as duas contas.
        self::assertSame(4, $feito['registros']);
        self::assertGreaterThan(0, $feito['bytes']);
    }

    public function testBackupNaoApagaNemAlteraNada(): void
    {
        $contar = function (): mixed {
            $statement = $this->pdo->prepare('SELECT COUNT(*) FROM lancamentos');
            $statement->execute();

            return $statement->fetchColumn();
        };

        $antes = $contar();

        $this->backup->gerar();

        self::assertSame($antes, $contar());
    }

    public function testUsuarioSemDadoApareceComSecoesVazias(): void
    {
        $this->pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (3, 'Vazio', 'vazio@local.test', 'x')");

        $dados = json_decode($this->conteudo($this->backup->gerar()['caminho']), true);
        $porEmail = array_column($dados['contas'], null, 'email');

        self::assertSame([], $porEmail['vazio@local.test']['dados']['lancamentos']);
        self::assertArrayHasKey('cartoes', $porEmail['vazio@local.test']['dados']);
    }
}

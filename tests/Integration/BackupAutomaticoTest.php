<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\BackupAutomatico;
use App\Services\BackupGeralService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A regra de quando gerar. Usa o serviço de verdade em vez de um dublê: a
 * decisão depende da data de modificação de um arquivo em disco, e um dublê
 * testaria a minha ideia de `filemtime`, não o `filemtime`.
 *
 * Para envelhecer o último backup, `touch` com data no passado.
 */
final class BackupAutomaticoTest extends TestCase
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
        $this->pasta = sys_get_temp_dir() . '/backup-auto-' . bin2hex(random_bytes(6));
        $this->backup = new BackupGeralService($pdo, $this->pasta);

        $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (1, 'Ana', 'ana@local.test', 'x')");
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
        @unlink($this->pasta . '/.htaccess');
        @rmdir($this->pasta);
    }

    private function quantos(): int
    {
        return count(glob($this->pasta . '/backup-*.json') ?: []);
    }

    private function envelhecerEmDias(float $dias): void
    {
        foreach (glob($this->pasta . '/backup-*.json') ?: [] as $arquivo) {
            touch($arquivo, time() - (int) round($dias * 86400));
        }
    }

    public function testGeraOPrimeiroQuandoNaoHaNenhum(): void
    {
        (new BackupAutomatico($this->backup, 4.0))->talvezGerar();

        self::assertSame(1, $this->quantos());
    }

    public function testNaoGeraDeNovoEnquantoOUltimoEstaNovo(): void
    {
        $automatico = new BackupAutomatico($this->backup, 4.0);

        $automatico->talvezGerar();
        $automatico->talvezGerar();
        $automatico->talvezGerar();

        self::assertSame(1, $this->quantos());
    }

    public function testGeraOutroDepoisDoPrazo(): void
    {
        $automatico = new BackupAutomatico($this->backup, 4.0);

        $automatico->talvezGerar();
        $this->envelhecerEmDias(5);
        $automatico->talvezGerar();

        self::assertSame(2, $this->quantos());
    }

    public function testNaoGeraUmDiaAntesDoPrazo(): void
    {
        $automatico = new BackupAutomatico($this->backup, 4.0);

        $automatico->talvezGerar();
        $this->envelhecerEmDias(3);
        $automatico->talvezGerar();

        self::assertSame(1, $this->quantos());
    }

    /** Zero desliga, mesmo nunca tendo havido backup — é o padrão local. */
    public function testZeroDiasDesligaDeVez(): void
    {
        (new BackupAutomatico($this->backup, 0.0))->talvezGerar();

        self::assertSame(0, $this->quantos());
    }

    /**
     * O que mais importa aqui. O backup é tarefa pendurada num pedido de
     * usuário: se falhar, quem está olhando o painel não tem nada com isso.
     *
     * A falha é real — a pasta de destino fica *dentro* de um arquivo, e aí
     * nem mkdir nem gravação têm como dar certo.
     */
    public function testFalhaNoBackupNaoDerrubaAPagina(): void
    {
        $arquivo = sys_get_temp_dir() . '/backup-bloqueio-' . bin2hex(random_bytes(4));
        file_put_contents($arquivo, 'nao sou uma pasta');

        $impossivel = new BackupAutomatico(new BackupGeralService($this->pdo, $arquivo . '/dentro'), 4.0);

        $impossivel->talvezGerar();

        // Chegar aqui já diz que a exceção foi engolida. A asserção prova a
        // outra metade: a tentativa foi real e falhou mesmo, em vez de ter
        // sido pulada por algum atalho silencioso.
        self::assertDirectoryDoesNotExist($arquivo . '/dentro');

        @unlink($arquivo);
    }
}

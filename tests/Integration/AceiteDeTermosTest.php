<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Core\Termos;
use App\Repositories\PdoAceiteRepository;
use App\Repositories\PdoUserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A prova de consentimento.
 *
 * A LGPD inverte o ônus aqui: não basta ter mostrado o checkbox, é preciso
 * poder mostrar depois quem aceitou o quê e quando (art. 8º, §1º). Um registro
 * sem a versão prova um "sim" a um texto desconhecido, e por isso ela entra
 * junto.
 *
 * O outro lado da moeda é o art. 16: dado sem finalidade não se guarda. Apagada
 * a conta, não resta tratamento que este consentimento autorize -- então o
 * registro vai junto, por CASCADE. Estes testes fixam as duas pontas.
 */
final class AceiteDeTermosTest extends TestCase
{
    private PDO $pdo;
    private PdoAceiteRepository $aceites;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;

        foreach ([1, 2] as $id) {
            $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES ({$id}, 'U{$id}', 'u{$id}@local.test', 'x')");
        }

        $this->aceites = new PdoAceiteRepository($pdo);
    }

    /** query() devolve false em erro; o teste tem de falhar aí, não adiante. */
    private function umaColuna(string $sql): string
    {
        $statement = $this->pdo->query($sql);
        self::assertNotFalse($statement, "consulta falhou: {$sql}");

        return (string) $statement->fetchColumn();
    }

    public function testGuardaOQueFoiAceitoEQuando(): void
    {
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');

        $ultimo = $this->aceites->ultimoDe(1);

        self::assertNotNull($ultimo);
        self::assertSame('1.0', $ultimo['versao']);
        self::assertNotSame('', $ultimo['aceito_em']);
    }

    public function testGuardaOIpPorqueEleFazParteDaProva(): void
    {
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');

        $ip = $this->umaColuna('SELECT ip FROM aceites_de_termos WHERE usuario_id = 1');

        self::assertSame('203.0.113.7', $ip);
    }

    public function testGuardaOEmailJuntoDoId(): void
    {
        // O id sozinho não diz nada numa auditoria; é o e-mail que identifica
        // quem aceitou naquele dia.
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');

        $email = $this->umaColuna('SELECT email FROM aceites_de_termos WHERE usuario_id = 1');

        self::assertSame('u1@local.test', $email);
    }

    public function testSemAceiteDevolveNull(): void
    {
        self::assertNull($this->aceites->ultimoDe(1));
    }

    public function testOAceiteDeUmaContaNaoApareceNaOutra(): void
    {
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');

        self::assertNull($this->aceites->ultimoDe(2));
    }

    public function testVersaoNovaNaoApagaAAntiga(): void
    {
        // O histórico importa: provar o consentimento à versão 1.0 na época em
        // que ela valia é diferente de provar o de agora.
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');
        $this->pdo->exec("UPDATE aceites_de_termos SET aceito_em = '2026-01-01 10:00:00' WHERE usuario_id = 1");
        $this->aceites->registrar(1, 'u1@local.test', '2.0', '203.0.113.9');

        self::assertSame(2, $this->aceites->quantosDe(1));

        $ultimo = $this->aceites->ultimoDe(1);
        self::assertNotNull($ultimo);
        self::assertSame('2.0', $ultimo['versao'], 'ultimoDe tem de devolver o mais recente');
    }

    /**
     * Direito à eliminação (art. 18, VI) ganha de "guardar a prova".
     *
     * Sem dado tratado, o consentimento não autoriza mais nada: manter o
     * e-mail de uma conta excluída seria reter dado pessoal sem finalidade.
     */
    public function testExcluirAContaApagaOAceiteJunto(): void
    {
        $this->aceites->registrar(1, 'u1@local.test', '1.0', '203.0.113.7');
        self::assertSame(1, $this->aceites->quantosDe(1));

        (new PdoUserRepository($this->pdo))->excluirConta(1);

        self::assertSame(0, $this->aceites->quantosDe(1));
        self::assertSame('0', $this->umaColuna('SELECT COUNT(*) FROM aceites_de_termos'));
    }

    public function testAVersaoGravadaEADaConstante(): void
    {
        // Se alguém gravar uma string solta em vez de Termos::VERSAO, o registro
        // deixa de apontar para um texto conhecido.
        $this->aceites->registrar(1, 'u1@local.test', Termos::VERSAO, '203.0.113.7');

        $ultimo = $this->aceites->ultimoDe(1);
        self::assertNotNull($ultimo);
        self::assertSame(Termos::VERSAO, $ultimo['versao']);
    }
}

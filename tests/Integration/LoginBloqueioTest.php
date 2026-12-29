<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoTentativaLoginRepository;
use App\Repositories\PdoUserRepository;
use App\Services\AuthService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * O login tinha três buracos pequenos que se somavam, e os três se fecham aqui.
 *
 * 1. A mensagem de bloqueio dizia "conta bloqueada" para quem errava a senha,
 *    confirmando que aquele e-mail tinha conta.
 * 2. password_verify() só rodava para conta existente, então o TEMPO de
 *    resposta dizia a mesma coisa.
 * 3. O bloqueio era da conta, não de quem errou: qualquer um que soubesse o
 *    e-mail trancava o dono.
 */
final class LoginBloqueioTest extends TestCase
{
    private const SENHA = 'senha-boa-12345';
    private const DO_ATACANTE = '203.0.113.9';
    private const DO_DONO = '198.51.100.4';

    private PDO $pdo;
    private AuthService $auth;
    private PdoTentativaLoginRepository $tentativas;
    private int $userId;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        $this->pdo = $pdo;
        $usuarios = new PdoUserRepository($pdo);
        $this->tentativas = new PdoTentativaLoginRepository($pdo);
        $this->auth = new AuthService($usuarios, $this->tentativas);

        $this->userId = $usuarios->create(
            'Dono',
            'dono@teste.local',
            password_hash(self::SENHA, PASSWORD_DEFAULT)
        );

        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        if (isset($this->pdo)) {
            BancoDeTeste::limpar($this->pdo);
        }

        $_SESSION = [];
    }

    /** Erra a senha $quantas vezes, sempre do mesmo IP. */
    private function errar(int $quantas, string $ip): void
    {
        for ($i = 0; $i < $quantas; $i++) {
            $this->auth->login('dono@teste.local', 'chute-errado-' . $i, $ip);
        }
    }

    public function testEntraComASenhaCerta(): void
    {
        self::assertTrue($this->auth->login('dono@teste.local', self::SENHA, self::DO_DONO));
        self::assertSame($this->userId, $_SESSION['user_id'] ?? null);
    }

    /** O achado 3: o dono não paga pelo erro de um terceiro. */
    public function testBloqueioPrendeOIpQueErrou(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_ATACANTE);

        self::assertNotNull(
            $this->tentativas->bloqueadoAte($this->userId, self::DO_ATACANTE),
            'quem errou cinco vezes tinha que estar bloqueado'
        );
        self::assertNull(
            $this->tentativas->bloqueadoAte($this->userId, self::DO_DONO),
            'o dono, de outro IP, não pode ser trancado pelo erro alheio'
        );
        self::assertTrue(
            $this->auth->login('dono@teste.local', self::SENHA, self::DO_DONO),
            'o dono tem que conseguir entrar enquanto o atacante está bloqueado'
        );
    }

    public function testQuemErrouDemaisNaoEntraNemComASenhaCerta(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_ATACANTE);

        self::assertFalse($this->auth->login('dono@teste.local', self::SENHA, self::DO_ATACANTE));
        self::assertArrayNotHasKey('user_id', $_SESSION);
    }

    /**
     * O achado 1. Quem erra a senha ouve sempre a mesma frase, exista a conta
     * ou não, esteja ela bloqueada ou não — senão a diferença entrega a lista
     * de e-mails cadastrados.
     */
    public function testSenhaErradaDizSempreAMesmaCoisa(): void
    {
        $this->auth->login('dono@teste.local', 'errada', self::DO_ATACANTE);
        $contaExiste = $this->auth->lastError();

        $this->auth->login('ninguem@teste.local', 'errada', self::DO_ATACANTE);
        $contaNaoExiste = $this->auth->lastError();

        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_ATACANTE);
        $this->auth->login('dono@teste.local', 'errada', self::DO_ATACANTE);
        $contaBloqueada = $this->auth->lastError();

        self::assertSame($contaExiste, $contaNaoExiste, 'a conta existente se denuncia');
        self::assertSame($contaExiste, $contaBloqueada, 'o bloqueio denuncia a conta');
        self::assertStringNotContainsStringIgnoringCase('bloquead', (string) $contaExiste);
    }

    /** Ao dono, que provou a senha, a mensagem pode e deve ser útil. */
    public function testQuemSabeASenhaOuveQuantoFaltaEsperar(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_ATACANTE);
        $this->auth->login('dono@teste.local', self::SENHA, self::DO_ATACANTE);

        self::assertMatchesRegularExpression('/\d+ min/', (string) $this->auth->lastError());
    }

    /**
     * O achado 2: sem o hash de isca, conta inexistente respondia na hora e
     * conta existente demorava o bcrypt inteiro — uns 500x de diferença.
     * A margem é folgada de propósito; o que não pode é ordem de grandeza.
     */
    public function testOTempoNaoDizSeAContaExiste(): void
    {
        $medir = function (string $email): float {
            $amostras = [];
            for ($i = 0; $i < 5; $i++) {
                $inicio = hrtime(true);
                $this->auth->login($email, 'errada-' . $i, '192.0.2.' . $i);
                $amostras[] = (hrtime(true) - $inicio) / 1e6;
            }
            sort($amostras);
            return $amostras[2];
        };

        $existe = $medir('dono@teste.local');
        $naoExiste = $medir('ninguem@teste.local');

        self::assertGreaterThan(0.0, $naoExiste);
        self::assertLessThan(
            5.0,
            max($existe, $naoExiste) / max(0.001, min($existe, $naoExiste)),
            sprintf('tempos muito diferentes: existe=%.1fms, nao existe=%.1fms', $existe, $naoExiste)
        );
    }

    /** Provou a senha atual: não fica preso a bloqueio nenhum, de IP nenhum. */
    public function testTrocarASenhaPerdoaTodosOsBloqueios(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_ATACANTE);
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS, self::DO_DONO);

        $this->tentativas->limparConta($this->userId);

        self::assertNull($this->tentativas->bloqueadoAte($this->userId, self::DO_ATACANTE));
        self::assertNull($this->tentativas->bloqueadoAte($this->userId, self::DO_DONO));
    }

    /** Acertar a senha zera o contador daquele IP, senão o próximo erro tranca. */
    public function testAcertarZeraOContadorDaqueleIp(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS - 1, self::DO_DONO);
        self::assertTrue($this->auth->login('dono@teste.local', self::SENHA, self::DO_DONO));

        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS - 1, self::DO_DONO);
        self::assertNull(
            $this->tentativas->bloqueadoAte($this->userId, self::DO_DONO),
            'o contador não tinha voltado a zero depois do acerto'
        );
    }

    /**
     * O teto é exato: trancar um erro antes é bug, e foi o que aconteceu.
     *
     * No ON DUPLICATE KEY UPDATE as atribuições valem da esquerda para a
     * direita, então o IF que decide o bloqueio já lê a contagem nova. A
     * primeira versão somava mais um ali e bloqueava no quarto erro.
     */
    public function testBloqueiaExatamenteNoTetoNemAntes(): void
    {
        $this->errar(PdoTentativaLoginRepository::MAX_TENTATIVAS - 1, self::DO_DONO);
        self::assertNull(
            $this->tentativas->bloqueadoAte($this->userId, self::DO_DONO),
            'bloqueou antes do teto'
        );

        $this->errar(1, self::DO_DONO);
        self::assertNotNull(
            $this->tentativas->bloqueadoAte($this->userId, self::DO_DONO),
            'não bloqueou ao chegar no teto'
        );
    }

    /** Conta apagada leva as tentativas junto: a FK é ON DELETE CASCADE. */
    public function testApagarAContaLevaAsTentativas(): void
    {
        $this->errar(2, self::DO_ATACANTE);
        $this->pdo->prepare('DELETE FROM usuarios WHERE id = ?')->execute([$this->userId]);

        $s = $this->pdo->prepare('SELECT COUNT(*) FROM tentativas_login WHERE usuario_id = ?');
        $s->execute([$this->userId]);

        self::assertSame(0, (int) $s->fetchColumn());
    }
}

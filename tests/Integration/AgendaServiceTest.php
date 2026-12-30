<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoCartaoRepository;
use App\Repositories\PdoUserRepository;
use App\Services\AgendaService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * O token do feed é a credencial inteira, então o que importa aqui é o ciclo
 * de vida dele — gerar, trocar, revogar — e isso vive no banco.
 */
final class AgendaServiceTest extends TestCase
{
    private PDO $pdo;
    private AgendaService $agenda;
    private int $userId;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        $this->pdo = $pdo;
        $usuarios = new PdoUserRepository($pdo);
        $cartoes = new PdoCartaoRepository($pdo);
        $this->agenda = new AgendaService($usuarios, $cartoes);

        $this->userId = $usuarios->create('Dono', 'dono@teste.local', password_hash('x', PASSWORD_DEFAULT));
        $cartoes->criar($this->userId, 'Nubank, o azul; principal', 31, 10);
    }

    public function testONovoTokenTemTamanhoEFormatoEsperados(): void
    {
        $token = $this->agenda->gerarToken($this->userId);

        self::assertSame(64, strlen($token));
        self::assertTrue(ctype_xdigit($token));
    }

    public function testDoisTokensNuncaSaemIguais(): void
    {
        $primeiro = $this->agenda->gerarToken($this->userId);
        $segundo = $this->agenda->gerarToken($this->userId);

        self::assertNotSame($primeiro, $segundo);
    }

    /** Gerar de novo tem que derrubar o anterior, senão "gerar outro" não protege. */
    public function testGerarDeNovoInvalidaOAnterior(): void
    {
        $antigo = $this->agenda->gerarToken($this->userId);
        $this->agenda->gerarToken($this->userId);

        self::assertNull($this->agenda->calendarioPorToken($antigo, 'teste.local'));
    }

    public function testRevogarDerrubaOLink(): void
    {
        $token = $this->agenda->gerarToken($this->userId);
        self::assertNotNull($this->agenda->calendarioPorToken($token, 'teste.local'));

        $this->agenda->revogar($this->userId);

        self::assertNull($this->agenda->calendarioPorToken($token, 'teste.local'));
        self::assertNull($this->agenda->tokenDe($this->userId));
    }

    public function testTokenDeFormatoErradoNemChegaAoBanco(): void
    {
        self::assertNull($this->agenda->calendarioPorToken('', 'teste.local'));
        self::assertNull($this->agenda->calendarioPorToken('curto', 'teste.local'));
        self::assertNull($this->agenda->calendarioPorToken(str_repeat('z', 64), 'teste.local'));
    }

    /**
     * O feed não leva valor nenhum. É a razão de o estrago de um link vazado
     * ser pequeno, e tem que continuar sendo verdade.
     */
    public function testOFeedNaoLevaValores(): void
    {
        $this->pdo->exec(
            // categorias.tipo é ENUM('fixo','variavel','receita') — diferente de
            // lancamentos.tipo, que é ENUM('gasto','receita'). Fácil de trocar.
            "INSERT INTO categorias (usuario_id, nome, tipo, cor, arquivada)
             VALUES ({$this->userId}, 'Mercado', 'variavel', '#111111', 0)"
        );
        $catId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES ({$this->userId}, {$catId}, 'Compra secreta', 1234.56, 'gasto', '2027-01-15')"
        );

        $token = $this->agenda->gerarToken($this->userId);
        $ics = (string) $this->agenda->calendarioPorToken($token, 'teste.local');

        self::assertStringNotContainsString('1234', $ics);
        self::assertStringNotContainsString('Compra secreta', $ics);
        self::assertStringContainsString('Nubank', $ics);
    }

    /** Cartão inativo não gera evento: a agenda ficaria avisando de cartão que não se usa. */
    public function testCartaoInativoNaoEntra(): void
    {
        $cartoes = new PdoCartaoRepository($this->pdo);
        $cartoes->criar($this->userId, 'Guardado', 15, 25);
        $lista = $cartoes->doUsuario($this->userId);
        $guardado = array_values(array_filter($lista, static fn (array $c): bool => $c['nome'] === 'Guardado'));
        $cartoes->definirAtivo($this->userId, (int) $guardado[0]['id'], false);

        $token = $this->agenda->gerarToken($this->userId);
        $ics = (string) $this->agenda->calendarioPorToken($token, 'teste.local');

        self::assertStringNotContainsString('Guardado', $ics);
        self::assertStringContainsString('Nubank', $ics);
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo)) {
            return;
        }

        BancoDeTeste::limpar($this->pdo);
    }
}

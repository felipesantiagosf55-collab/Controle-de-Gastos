<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoCartaoRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * O que importa aqui é o dono.
 *
 * Toda consulta do repositório leva `usuario_id` junto, e isso só vale alguma
 * coisa se for verdade em todas elas: basta uma esquecer para o id na URL
 * virar a chave do cartão do vizinho.
 */
final class CartaoRepositoryTest extends TestCase
{
    private PDO $pdo;
    private PdoCartaoRepository $cartoes;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;
        $this->cartoes = new PdoCartaoRepository($pdo);

        foreach ([1, 2] as $id) {
            $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES ({$id}, 'U{$id}', 'u{$id}@local.test', 'x')");
        }
    }

    private function idDoCartao(int $usuarioId, string $nome): int
    {
        $statement = $this->pdo->prepare('SELECT id FROM cartoes WHERE usuario_id = ? AND nome = ?');
        $statement->execute([$usuarioId, $nome]);

        return (int) $statement->fetchColumn();
    }

    public function testCriaEListaSoOsDoDono(): void
    {
        $this->cartoes->criar(1, 'Nubank', 5, 10);
        $this->cartoes->criar(2, 'Inter', 20, 1);

        $meus = $this->cartoes->doUsuario(1);

        self::assertCount(1, $meus);
        self::assertSame('Nubank', $meus[0]['nome']);
    }

    public function testCadaUmPodeTerUmCartaoComOMesmoNome(): void
    {
        self::assertTrue($this->cartoes->criar(1, 'Nubank', 5, 10));
        self::assertTrue($this->cartoes->criar(2, 'Nubank', 8, 15));

        self::assertFalse($this->cartoes->nomeJaUsado(1, 'Inter'));
        self::assertTrue($this->cartoes->nomeJaUsado(1, 'Nubank'));
    }

    public function testNomeRepetidoNaMesmaContaEBarradoPeloBanco(): void
    {
        $this->cartoes->criar(1, 'Nubank', 5, 10);

        $this->expectException(PDOException::class);
        $this->cartoes->criar(1, 'Nubank', 8, 15);
    }

    /** Ao editar, o próprio cartão não pode contar como nome repetido. */
    public function testNomeJaUsadoIgnoraOProprioCartao(): void
    {
        $this->cartoes->criar(1, 'Nubank', 5, 10);
        $id = $this->idDoCartao(1, 'Nubank');

        self::assertFalse($this->cartoes->nomeJaUsado(1, 'Nubank', $id));
        self::assertTrue($this->cartoes->nomeJaUsado(1, 'Nubank'));
    }

    public function testPorIdNaoEntregaOCartaoDeOutroDono(): void
    {
        $this->cartoes->criar(2, 'Inter', 20, 1);
        $alheio = $this->idDoCartao(2, 'Inter');

        self::assertNotNull($this->cartoes->porId(2, $alheio));
        self::assertNull($this->cartoes->porId(1, $alheio), 'o cartão do vizinho vazou');
    }

    public function testAtualizarNaoAtravessaODono(): void
    {
        $this->cartoes->criar(2, 'Inter', 20, 1);
        $alheio = $this->idDoCartao(2, 'Inter');

        self::assertFalse($this->cartoes->atualizar(1, $alheio, 'Sequestrado', 1, 2));

        $intacto = $this->cartoes->porId(2, $alheio);
        self::assertSame('Inter', $intacto['nome'] ?? null);
        self::assertSame(20, (int) ($intacto['dia_fechamento'] ?? 0));
    }

    public function testExcluirNaoAtravessaODono(): void
    {
        $this->cartoes->criar(2, 'Inter', 20, 1);
        $alheio = $this->idDoCartao(2, 'Inter');

        self::assertFalse($this->cartoes->excluir(1, $alheio));
        self::assertNotNull($this->cartoes->porId(2, $alheio));

        self::assertTrue($this->cartoes->excluir(2, $alheio));
        self::assertNull($this->cartoes->porId(2, $alheio));
    }

    public function testDesativarTiraDaListaDeAtivosSemApagar(): void
    {
        $this->cartoes->criar(1, 'Nubank', 5, 10);
        $id = $this->idDoCartao(1, 'Nubank');

        $this->cartoes->definirAtivo(1, $id, false);

        self::assertCount(0, $this->cartoes->doUsuario(1, false), 'desativado não deveria entrar nos ativos');
        self::assertCount(1, $this->cartoes->doUsuario(1), 'mas continua cadastrado');
    }

    public function testDesativarNaoAtravessaODono(): void
    {
        $this->cartoes->criar(2, 'Inter', 20, 1);
        $alheio = $this->idDoCartao(2, 'Inter');

        self::assertFalse($this->cartoes->definirAtivo(1, $alheio, false));
        self::assertCount(1, $this->cartoes->doUsuario(2, false));
    }

    /** O banco não aceita dia fora da faixa, nem que o PHP deixe passar. */
    public function testBancoRecusaDiaForaDaFaixa(): void
    {
        $this->expectException(PDOException::class);
        $this->cartoes->criar(1, 'Impossível', 32, 10);
    }
}

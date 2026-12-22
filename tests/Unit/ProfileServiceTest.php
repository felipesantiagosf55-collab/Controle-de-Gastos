<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\UserRepositoryInterface;
use App\Services\ProfileService;
use PHPUnit\Framework\TestCase;

/**
 * Repositório de mentira, em memória: as regras de perfil não dependem de
 * banco, então testá-las não deveria exigir um.
 */
final class UsuariosEmMemoria implements UserRepositoryInterface
{
    /** @var array<int, array<string, mixed>> */
    public array $linhas = [];

    public function __construct()
    {
        $this->linhas[1] = [
            'id' => 1,
            'nome' => 'Ana',
            'email' => 'ana@exemplo.test',
            'senha' => password_hash('senhaatual1', PASSWORD_DEFAULT),
            'foto' => null,
        ];
        $this->linhas[2] = [
            'id' => 2,
            'nome' => 'Outro',
            'email' => 'outro@exemplo.test',
            'senha' => password_hash('seja o que for', PASSWORD_DEFAULT),
            'foto' => null,
        ];
    }

    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array
    {
        return $this->linhas[$id] ?? null;
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        foreach ($this->linhas as $linha) {
            if (strcasecmp((string) $linha['email'], $email) === 0) {
                return $linha;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    public function findByLogin(string $login): ?array
    {
        return $this->findByEmail($login);
    }

    public function create(string $nome, string $email, string $senhaHash): int
    {
        return 0;
    }

    public function incrementFailedAttempts(int $id, int $tentativas): void {}

    public function lockUntil(int $id, string $bloqueadoAte): void {}

    public function resetFailedAttempts(int $id): void {}

    public function updateFoto(int $id, ?string $foto): void
    {
        $this->linhas[$id]['foto'] = $foto;
    }

    public function updateNome(int $id, string $nome): void
    {
        $this->linhas[$id]['nome'] = $nome;
    }

    public function updateEmail(int $id, string $email): void
    {
        $this->linhas[$id]['email'] = $email;
    }

    public function updateSenha(int $id, string $senhaHash): void
    {
        $this->linhas[$id]['senha'] = $senhaHash;
    }

    /** @return array{lancamentos:int, despesas_fixas:int, categorias:int, meses_fechados:int, cartoes:int} */
    public function resumoDosDados(int $id): array
    {
        return ['lancamentos' => 0, 'despesas_fixas' => 0, 'categorias' => 0, 'meses_fechados' => 0, 'cartoes' => 0];
    }

    public function excluirConta(int $id): void
    {
        unset($this->linhas[$id]);
    }
}

final class ProfileServiceTest extends TestCase
{
    private UsuariosEmMemoria $usuarios;
    private ProfileService $perfil;

    protected function setUp(): void
    {
        $this->usuarios = new UsuariosEmMemoria();
        $this->perfil = new ProfileService($this->usuarios);
    }

    public function testTrocaONome(): void
    {
        self::assertSame([], $this->perfil->trocarNome(1, '  Ana Beatriz  '));
        self::assertSame('Ana Beatriz', $this->usuarios->linhas[1]['nome']);
    }

    public function testNomeVazioNaoPassa(): void
    {
        self::assertNotSame([], $this->perfil->trocarNome(1, '   '));
        self::assertSame('Ana', $this->usuarios->linhas[1]['nome'], 'Nada pode ter sido gravado.');
    }

    /** O e-mail é a credencial de entrada: sem a senha, não se troca. */
    public function testEmailExigeASenhaAtual(): void
    {
        $erros = $this->perfil->trocarEmail(1, 'novo@exemplo.test', 'senha errada');

        self::assertNotSame([], $erros);
        self::assertSame('ana@exemplo.test', $this->usuarios->linhas[1]['email']);
    }

    public function testEmailDeOutraContaNaoPassa(): void
    {
        $erros = $this->perfil->trocarEmail(1, 'outro@exemplo.test', 'senhaatual1');

        self::assertNotSame([], $erros);
        self::assertSame('ana@exemplo.test', $this->usuarios->linhas[1]['email']);
    }

    /** Reenviar o próprio e-mail não é colisão — é um formulário sem mudança. */
    public function testReenviarOProprioEmailNaoEErro(): void
    {
        self::assertSame([], $this->perfil->trocarEmail(1, 'ANA@exemplo.test', 'senhaatual1'));
    }

    public function testEmailInvalidoNaoPassa(): void
    {
        self::assertNotSame([], $this->perfil->trocarEmail(1, 'nao é e-mail', 'senhaatual1'));
        self::assertSame('ana@exemplo.test', $this->usuarios->linhas[1]['email']);
    }

    public function testTrocaOEmail(): void
    {
        self::assertSame([], $this->perfil->trocarEmail(1, 'nova@exemplo.test', 'senhaatual1'));
        self::assertSame('nova@exemplo.test', $this->usuarios->linhas[1]['email']);
    }

    public function testSenhaExigeAAtualCorreta(): void
    {
        $antes = $this->usuarios->linhas[1]['senha'];
        $erros = $this->perfil->trocarSenha(1, 'chute', 'outrasenha9', 'outrasenha9');

        self::assertNotSame([], $erros);
        self::assertSame($antes, $this->usuarios->linhas[1]['senha']);
    }

    public function testSenhaCurtaNaoPassa(): void
    {
        self::assertNotSame([], $this->perfil->trocarSenha(1, 'senhaatual1', 'curta', 'curta'));
    }

    public function testConfirmacaoDiferenteNaoPassa(): void
    {
        self::assertNotSame([], $this->perfil->trocarSenha(1, 'senhaatual1', 'outrasenha9', 'outrasenha8'));
    }

    /** Trocar pela mesma dá a impressão de ter trocado sem ter trocado nada. */
    public function testSenhaIgualAAtualNaoPassa(): void
    {
        $erros = $this->perfil->trocarSenha(1, 'senhaatual1', 'senhaatual1', 'senhaatual1');

        self::assertNotSame([], $erros);
    }

    public function testTrocaASenhaEGravaUmHash(): void
    {
        self::assertSame([], $this->perfil->trocarSenha(1, 'senhaatual1', 'outrasenha9', 'outrasenha9'));

        $guardada = (string) $this->usuarios->linhas[1]['senha'];
        self::assertNotSame('outrasenha9', $guardada, 'A senha nunca é guardada em claro.');
        self::assertTrue(password_verify('outrasenha9', $guardada));
        self::assertFalse(password_verify('senhaatual1', $guardada));
    }

    public function testContaInexistenteNaoEstoura(): void
    {
        self::assertNotSame([], $this->perfil->trocarSenha(99, 'x', 'outrasenha9', 'outrasenha9'));
        self::assertNotSame([], $this->perfil->trocarEmail(99, 'a@b.test', 'x'));
    }

    public function testExclusaoExigeASenhaAtual(): void
    {
        $erros = $this->perfil->excluirConta(1, 'chute', 'EXCLUIR');

        self::assertNotSame([], $erros);
        self::assertArrayHasKey(1, $this->usuarios->linhas, 'A conta não pode ter sumido.');
    }

    /**
     * A senha sozinha não basta: ela se digita no automático. A palavra é o
     * freio contra o clique sem querer.
     */
    public function testExclusaoExigeAPalavraDigitada(): void
    {
        $erros = $this->perfil->excluirConta(1, 'senhaatual1', '');

        self::assertNotSame([], $erros);
        self::assertArrayHasKey(1, $this->usuarios->linhas);
    }

    public function testPalavraErradaNaoPassa(): void
    {
        self::assertNotSame([], $this->perfil->excluirConta(1, 'senhaatual1', 'excluir a conta'));
        self::assertArrayHasKey(1, $this->usuarios->linhas);
    }

    /** Digitar a palavra é a prova de intenção; segurar o shift não é. */
    public function testPalavraAceitaQualquerCaixaEEspacoSobrando(): void
    {
        self::assertSame([], $this->perfil->excluirConta(1, 'senhaatual1', '  excluir  '));
        self::assertArrayNotHasKey(1, $this->usuarios->linhas);
    }

    public function testExcluiComOsDoisFreios(): void
    {
        self::assertSame([], $this->perfil->excluirConta(1, 'senhaatual1', 'EXCLUIR'));

        self::assertArrayNotHasKey(1, $this->usuarios->linhas);
        self::assertArrayHasKey(2, $this->usuarios->linhas, 'A outra conta não pode ser tocada.');
    }

    public function testExclusaoDeContaInexistenteNaoEstoura(): void
    {
        self::assertNotSame([], $this->perfil->excluirConta(99, 'x', 'EXCLUIR'));
    }
}

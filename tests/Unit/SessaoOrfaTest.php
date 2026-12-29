<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\UserRepositoryInterface;
use App\Core\AuthMiddleware;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O cookie de sessão sobrevivia à conta.
 *
 * Apagar a linha em `usuarios` não apagava sessão nenhuma: quem estava dentro
 * continuava navegando com um id inexistente, e excluir a conta num aparelho
 * não derrubava o outro.
 *
 * Aqui se testa a DECISÃO (`sessaoEstaOrfa`), não a ação: derrubar a sessão
 * termina em Response::redirect(), que chama exit e levaria o processo do
 * PHPUnit junto. A ação foi conferida no app rodando.
 */
final class SessaoOrfaTest extends TestCase
{
    /** Repositório onde só os ids informados existem. */
    private static function usuariosExistentes(int ...$ids): UserRepositoryInterface
    {
        // array_values: com argumento nomeado o variádico pode trazer chave de
        // texto, e aí deixa de ser uma lista.
        return new class(array_values($ids)) implements UserRepositoryInterface {
            /** @param list<int> $ids */
            public function __construct(private readonly array $ids) {}

            public function findById(int $id): ?array
            {
                return in_array($id, $this->ids, true) ? ['id' => $id, 'nome' => 'Fulano'] : null;
            }

            public function findByLogin(string $login): ?array { return null; }
            public function findByEmail(string $email): ?array { return null; }
            public function create(string $nome, string $email, string $senhaHash): int { return 1; }
            public function registrarAcesso(int $id): void {}
            public function updateFoto(int $id, ?string $foto): void {}
            public function updateNome(int $id, string $nome): void {}
            public function updateEmail(int $id, string $email): void {}
            public function updateSenha(int $id, string $senhaHash): void {}
            public function resumoDosDados(int $id): array
            {
                return ['lancamentos' => 0, 'despesas_fixas' => 0, 'categorias' => 0,
                        'meses_fechados' => 0, 'cartoes' => 0];
            }
            public function excluirConta(int $id): void {}
        };
    }

    public function testContaQueExisteNaoEhOrfa(): void
    {
        self::assertFalse(AuthMiddleware::sessaoEstaOrfa(7, self::usuariosExistentes(7)));
    }

    public function testContaApagadaEhOrfa(): void
    {
        self::assertTrue(AuthMiddleware::sessaoEstaOrfa(7, self::usuariosExistentes(8, 9)));
    }

    /** O id vem da sessão como inteiro, mas pode voltar do disco como texto. */
    public function testIdEmTextoAindaEncontraAConta(): void
    {
        self::assertFalse(AuthMiddleware::sessaoEstaOrfa('7', self::usuariosExistentes(7)));
    }

    /**
     * Sem sessão não é órfã, é anônima — e aí nem se consulta o banco. Senão
     * cada visita de quem não entrou pagaria um SELECT à toa.
     */
    #[DataProvider('semSessao')]
    public function testSessaoAnonimaNaoEhOrfaENaoConsultaOBanco(mixed $valor): void
    {
        $usuarios = new class implements UserRepositoryInterface {
            public function findById(int $id): ?array
            {
                throw new \LogicException('não era para consultar o banco sem sessão');
            }

            public function findByLogin(string $login): ?array { return null; }
            public function findByEmail(string $email): ?array { return null; }
            public function create(string $nome, string $email, string $senhaHash): int { return 1; }
            public function registrarAcesso(int $id): void {}
            public function updateFoto(int $id, ?string $foto): void {}
            public function updateNome(int $id, string $nome): void {}
            public function updateEmail(int $id, string $email): void {}
            public function updateSenha(int $id, string $senhaHash): void {}
            public function resumoDosDados(int $id): array
            {
                return ['lancamentos' => 0, 'despesas_fixas' => 0, 'categorias' => 0,
                        'meses_fechados' => 0, 'cartoes' => 0];
            }
            public function excluirConta(int $id): void {}
        };

        self::assertFalse(AuthMiddleware::sessaoEstaOrfa($valor, $usuarios));
    }

    /** @return array<string, array{mixed}> */
    public static function semSessao(): array
    {
        return ['null' => [null], 'texto vazio' => ['']];
    }

    /**
     * Valor estranho na sessão conta como órfão, de propósito.
     *
     * require() só olha empty(): a string "abc" passaria pela porta, e os
     * controllers fariam (int)"abc" = 0, consultando a conta 0. Melhor
     * derrubar a sessão quebrada do que navegar com ela.
     *
     * @param mixed $valor
     */
    #[DataProvider('valoresQuebrados')]
    public function testValorQueNaoViraIdPositivoEhOrfa(mixed $valor): void
    {
        self::assertTrue(AuthMiddleware::sessaoEstaOrfa($valor, self::usuariosExistentes(1, 7)));
    }

    /** @return array<string, array{mixed}> */
    public static function valoresQuebrados(): array
    {
        return [
            'texto' => ['abc'],
            'zero' => [0],
            'negativo' => [-5],
            'array' => [[7]],
            'booleano' => [true],
            'injeção' => ["7 OR 1=1"],
        ];
    }

    /** A fiação existe: sem a chamada no front controller, nada disso roda. */
    public function testOFrontControllerDerrubaASessaoOrfa(): void
    {
        $fonte = (string) file_get_contents(__DIR__ . '/../../public/index.php');

        self::assertStringContainsString('AuthMiddleware::derrubarSessaoOrfa($usuarios)', $fonte);
    }
}

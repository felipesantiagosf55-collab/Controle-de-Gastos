<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Contracts\UserRepositoryInterface;
use App\Seeders\CategoriaSeeder;
use App\Services\RegisterService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O mínimo da senha é em CARACTERES, não em bytes.
 *
 * O formulário manda minlength="8", que o navegador conta em caracteres. O
 * servidor contava com strlen(), que conta bytes — e em UTF-8 cada letra
 * acentuada ocupa dois. "açúcaré" tem 7 letras e 10 bytes: o navegador
 * recusava e o servidor aceitava. Quem posta na mão nem passa pelo navegador,
 * então quem valia era o servidor, pelo lado errado.
 */
final class MinimoDaSenhaTest extends TestCase
{
    private RegisterService $registro;

    protected function setUp(): void
    {
        $users = new class implements UserRepositoryInterface {
            public function findByLogin(string $login): ?array { return null; }
            public function findById(int $id): ?array { return null; }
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

        // O seeder exige um PDO que validate() nem chega a usar. Ele é final,
        // então não dá para dublar; e sqlite em memória não serve porque o CI
        // só instala pdo_mysql. Instanciar sem construtor resolve: a conexão
        // fica sem valor, e ninguém neste caminho vai lê-la.
        /** @var CategoriaSeeder $seeder */
        $seeder = (new \ReflectionClass(CategoriaSeeder::class))->newInstanceWithoutConstructor();

        // null: este teste olha só o mínimo da senha, e não cria conta nenhuma.
        $this->registro = new RegisterService($users, $seeder, null);
    }

    /** @return array<string, array{string, int, int}> senha, letras, bytes */
    public static function senhasCurtasEmLetras(): array
    {
        return [
            'sete letras acentuadas' => ['açúcaré', 7, 10],
            'sete letras simples' => ['abcdefg', 7, 7],
            'sete com cedilha' => ['çççççç1', 7, 13],
            'sete emoji' => ['🔑🔑🔑🔑🔑🔑🔑', 7, 28],
        ];
    }

    #[DataProvider('senhasCurtasEmLetras')]
    public function testSenhaDeSeteLetrasEhRecusadaMesmoTendoBytesDeSobra(
        string $senha,
        int $letras,
        int $bytes
    ): void {
        self::assertSame($letras, mb_strlen($senha), 'o caso de teste mede o que diz');
        self::assertSame($bytes, strlen($senha), 'o caso de teste mede o que diz');

        $erros = $this->registro->validate('Fulano', 'f@teste.local', $senha, $senha, true);

        self::assertContains('A senha precisa ter pelo menos 8 caracteres.', $erros);
    }

    /** @return array<string, array{string}> */
    public static function senhasDeOitoLetras(): array
    {
        return [
            'oito acentuadas' => ['açúcaréé'],
            'oito simples' => ['abcdefgh'],
        ];
    }

    #[DataProvider('senhasDeOitoLetras')]
    public function testOitoLetrasPassam(string $senha): void
    {
        self::assertSame(8, mb_strlen($senha));

        $erros = $this->registro->validate('Fulano', 'f@teste.local', $senha, $senha, true);

        self::assertNotContains('A senha precisa ter pelo menos 8 caracteres.', $erros);
    }

    /** Se voltar a strlen, este teste é o que avisa. */
    public function testOCodigoContaCaracteresENaoBytes(): void
    {
        $fonte = (string) file_get_contents(__DIR__ . '/../../app/Services/RegisterService.php');

        self::assertStringContainsString('mb_strlen($senha)', $fonte);
        self::assertDoesNotMatchRegularExpression('/[^_]strlen\(\$senha\)/', $fonte);
    }
}

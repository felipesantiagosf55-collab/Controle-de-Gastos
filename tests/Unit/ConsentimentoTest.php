<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Termos;
use App\Seeders\CategoriaSeeder;
use App\Services\RegisterService;
use App\Contracts\UserRepositoryInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * As peças de conformidade que falham caladas.
 *
 * Nenhuma destas quebra a tela se der errado: um checkbox pré-marcado, uma
 * validação que só existe no HTML ou um link de rodapé que sumiu continuam
 * renderizando bonito. O prejuízo só aparece quando alguém pergunta.
 */
final class ConsentimentoTest extends TestCase
{
    private const RAIZ = __DIR__ . '/../..';

    private static function arquivo(string $caminho): string
    {
        $texto = @file_get_contents(self::RAIZ . '/' . $caminho);
        self::assertIsString($texto, "não achei {$caminho}");

        return $texto;
    }

    private function servico(): RegisterService
    {
        // Mesmo dublê do MinimoDaSenhaTest: validate() não toca no repositório,
        // mas a interface exige o conjunto completo.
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

        /** @var CategoriaSeeder $seeder */
        $seeder = (new ReflectionClass(CategoriaSeeder::class))->newInstanceWithoutConstructor();

        return new RegisterService($users, $seeder, null);
    }

    // ------------------------------------------------- validação no servidor

    public function testCadastroSemAceiteERecusado(): void
    {
        $erros = $this->servico()->validate('Fulano', 'f@teste.local', 'senha12345', 'senha12345', false);

        self::assertNotSame([], $erros);
        self::assertStringContainsString('aceitar', implode(' ', $erros));
    }

    public function testCadastroComAceitePassa(): void
    {
        $erros = $this->servico()->validate('Fulano', 'f@teste.local', 'senha12345', 'senha12345', true);

        self::assertSame([], $erros);
    }

    /**
     * O default é "não aceitou".
     *
     * Um caminho novo que esqueça o argumento tem de falhar fechado. Se o
     * default virar true, criar conta sem consentimento passa a ser possível
     * por omissão.
     */
    public function testODefaultEhRecusar(): void
    {
        $erros = $this->servico()->validate('Fulano', 'f@teste.local', 'senha12345', 'senha12345');

        self::assertNotSame([], $erros);
    }

    // ------------------------------------------------------- o checkbox

    public function testOCheckboxExisteEhObrigatorio(): void
    {
        $view = self::arquivo('app/Views/register.php');

        self::assertStringContainsString('name="aceite_termos"', $view);
        self::assertMatchesRegularExpression(
            '~<input type="checkbox" name="aceite_termos"[^>]*\brequired\b~',
            $view
        );
    }

    /**
     * Pré-marcar o aceite invalida o consentimento (art. 8º, §4º: tem de ser
     * inequívoco). A única marcação permitida é a que devolve a escolha da
     * própria pessoa depois de outro campo falhar.
     */
    public function testOCheckboxNaoNasceMarcado(): void
    {
        $view = self::arquivo('app/Views/register.php');

        $achou = preg_match('~<input type="checkbox" name="aceite_termos".*?>~s', $view, $m);
        self::assertSame(1, $achou, 'não achei o checkbox');

        $tag = $m[0];
        self::assertStringContainsString("'checked' : ''", $tag, 'o checked tem de ser condicional');
        self::assertStringNotContainsString(
            '<input type="checkbox" name="aceite_termos" value="1" required checked',
            $view,
            'checkbox pré-marcado não é consentimento'
        );
    }

    public function testOCheckboxLevaAosDoisDocumentos(): void
    {
        $view = self::arquivo('app/Views/register.php');

        self::assertStringContainsString('href="/termos"', $view);
        self::assertStringContainsString('href="/privacidade"', $view);
    }

    // ------------------------------------------------------ páginas legais

    /** @return array<string, array{string, string}> */
    public static function paginasLegais(): array
    {
        return [
            'privacidade' => ['app/Views/privacidade.php', '/privacidade'],
            'termos'      => ['app/Views/termos.php', '/termos'],
            'cookies'     => ['app/Views/cookies.php', '/cookies'],
        ];
    }

    /** @dataProvider paginasLegais */
    #[\PHPUnit\Framework\Attributes\DataProvider('paginasLegais')]
    public function testAPaginaMostraAVersaoAceita(string $caminho, string $rota): void
    {
        $view = self::arquivo($caminho);

        // Sem a versão na tela, a pessoa não tem como saber a que texto disse sim.
        self::assertStringContainsString('Termos::VERSAO', $view);
    }

    /** @dataProvider paginasLegais */
    #[\PHPUnit\Framework\Attributes\DataProvider('paginasLegais')]
    public function testCadaPaginaLevaAsOutrasDuas(string $caminho, string $rota): void
    {
        $view = self::arquivo($caminho);

        foreach (['/privacidade', '/termos', '/cookies'] as $outra) {
            self::assertStringContainsString('href="' . $outra . '"', $view);
        }
    }

    /** @dataProvider paginasLegais */
    #[\PHPUnit\Framework\Attributes\DataProvider('paginasLegais')]
    public function testAsRotasSaoPublicas(string $caminho, string $rota): void
    {
        $bootstrap = self::arquivo('public/index.php');

        // Ler a política de privacidade não pode exigir conta: quem ainda não
        // criou é justamente quem precisa dela para decidir.
        self::assertStringContainsString("\$router->get('{$rota}'", $bootstrap);
    }

    public function testSemControladorAPaginaAvisaEmVezDeInventar(): void
    {
        self::assertFalse(
            Termos::identificado(),
            'com LEGAL_CONTROLADOR preenchido no .env, este teste precisa ser revisto junto'
        );

        foreach (array_column(self::paginasLegais(), 0) as $caminho) {
            self::assertStringContainsString('Termos::identificado()', self::arquivo($caminho));
        }
    }

    // ----------------------------------------------- rodapé e aviso

    public function testORodapeTemOsTresLinksEEstaNoPartialCompartilhado(): void
    {
        // No partial, e não em cada view: assim nenhuma tela nova nasce sem eles.
        $footer = self::arquivo('app/Views/partials/footer.php');

        self::assertStringContainsString('rodape-legal', $footer);
        foreach (['/privacidade', '/termos', '/cookies'] as $rota) {
            self::assertStringContainsString('href="' . $rota . '"', $footer);
        }
    }

    public function testOAvisoDeCookiesTemAsTresSaidas(): void
    {
        $footer = self::arquivo('app/Views/partials/footer.php');

        self::assertStringContainsString('data-cookies="aceitar"', $footer);
        self::assertStringContainsString('data-cookies="rejeitar"', $footer);
        self::assertMatchesRegularExpression(
            '~aviso-cookies.*?href="/cookies"~s',
            $footer,
            'o aviso precisa levar à Política de Cookies'
        );
    }

    public function testOAvisoNasceEscondidoEQuemDecideEhOScript(): void
    {
        $footer = self::arquivo('app/Views/partials/footer.php');

        // Sem o hidden no HTML, o aviso pisca na tela de quem já respondeu.
        self::assertMatchesRegularExpression('~id="aviso-cookies"[^>]*\bhidden\b~', $footer);
    }

    /**
     * O gancho para o dia em que entrar algo não essencial.
     *
     * Hoje nenhum dos dois botões muda o que é carregado, porque não há cookie
     * não essencial. Esta função é o que obriga quem acrescentar um a perguntar
     * antes, em vez de só pôr a tag e esquecer o aviso.
     */
    public function testExisteOGanchoParaCookieNaoEssencial(): void
    {
        self::assertStringContainsString(
            'window.cookiesNaoEssenciais',
            self::arquivo('app/Views/partials/footer.php')
        );
    }
}

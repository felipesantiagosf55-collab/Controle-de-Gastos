<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Digitado;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DigitadoTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
        $this->zerarCache();
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $this->zerarCache();
    }

    /** O cache estático existe para a view ler vários campos; entre testes atrapalha. */
    private function zerarCache(): void
    {
        $propriedade = new \ReflectionProperty(Digitado::class, 'carregado');
        $propriedade->setValue(null, null);
    }

    public function testDevolveOQueFoiGuardado(): void
    {
        Digitado::guardar(['descricao' => 'Padaria', 'valor' => '18,50']);

        self::assertSame('Padaria', Digitado::de('descricao'));
        self::assertSame('18,50', Digitado::de('valor'));
    }

    public function testCampoAusenteCaiNoPadrao(): void
    {
        Digitado::guardar(['descricao' => 'Padaria']);

        self::assertSame('', Digitado::de('valor'));
        self::assertSame('0,00', Digitado::de('valor', '0,00'));
    }

    /**
     * A leitura limpa a sessão, senão o formulário voltaria preenchido na
     * próxima visita — inclusive depois de um lançamento bem-sucedido.
     */
    public function testSoValeParaARequisicaoSeguinte(): void
    {
        Digitado::guardar(['descricao' => 'Padaria']);
        Digitado::de('descricao');

        self::assertArrayNotHasKey('digitado', $_SESSION);
    }

    /** Dois campos na mesma página: o segundo não pode vir vazio por causa do primeiro. */
    public function testLerUmCampoNaoApagaOsOutros(): void
    {
        Digitado::guardar(['descricao' => 'Padaria', 'valor' => '18,50']);

        self::assertSame('Padaria', Digitado::de('descricao'));
        self::assertSame('18,50', Digitado::de('valor'));
        self::assertSame('Padaria', Digitado::de('descricao'));
    }

    /**
     * A tranca que mais importa. Senha em texto puro na sessão ficaria em
     * arquivo no disco do servidor e voltaria preenchida no HTML seguinte.
     */
    #[DataProvider('camposQueNuncaSaoGuardados')]
    public function testNuncaGuardaSegredo(string $campo): void
    {
        Digitado::guardar([$campo => 'nao-deveria-ficar-aqui', 'nome' => 'Felipe']);

        self::assertSame('', Digitado::de($campo));
        self::assertSame('Felipe', Digitado::de('nome'), 'o resto tem que continuar passando');
        self::assertStringNotContainsString(
            'nao-deveria-ficar-aqui',
            json_encode($_SESSION) ?: '',
            'o segredo chegou à sessão'
        );
    }

    /** @return array<string, array{string}> */
    public static function camposQueNuncaSaoGuardados(): array
    {
        return [
            'senha' => ['senha'],
            'senha atual' => ['senha_atual'],
            'senha nova' => ['senha_nova'],
            'confirmar senha' => ['confirmar_senha'],
            'password' => ['password'],
            'maiúsculas' => ['Password'],
            'csrf' => ['_csrf'],
            'token' => ['token_agenda'],
            'secret' => ['client_secret'],
        ];
    }

    public function testCortaValorLongoDemais(): void
    {
        Digitado::guardar(['descricao' => str_repeat('a', 900)]);

        self::assertSame(500, mb_strlen(Digitado::de('descricao')));
    }

    /** Corta por caractere, não por byte: cortar um acento ao meio sujaria o HTML. */
    public function testOCorteNaoParteAcento(): void
    {
        Digitado::guardar(['descricao' => str_repeat('ã', 900)]);

        $guardado = Digitado::de('descricao');
        self::assertSame(500, mb_strlen($guardado));
        self::assertTrue(mb_check_encoding($guardado, 'UTF-8'));
    }

    public function testIgnoraValorQueNaoEEscalar(): void
    {
        Digitado::guardar(['arquivo' => ['tmp_name' => '/tmp/x'], 'nome' => 'Felipe']);

        self::assertSame('', Digitado::de('arquivo'));
        self::assertSame('Felipe', Digitado::de('nome'));
    }

    public function testExisteDizSeHouveErroAntes(): void
    {
        self::assertFalse(Digitado::existe());

        Digitado::guardar(['descricao' => 'Padaria']);
        $this->zerarCache();

        self::assertTrue(Digitado::existe());
    }
}

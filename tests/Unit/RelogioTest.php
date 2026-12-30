<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Relogio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O fuso errado não quebra nada de forma visível: ele só grava a data errada,
 * à noite, de vez em quando. Por isso tem teste.
 */
final class RelogioTest extends TestCase
{
    private string $original;
    private string $logAnterior;
    private string $logDoTeste;

    protected function setUp(): void
    {
        $this->original = date_default_timezone_get();

        // O aviso de APP_TIMEZONE inválido vai para o error_log, e no CLI isso
        // é a saída de erro: sem desviar, testar o caminho do valor torto suja
        // o log do CI com quatro linhas que parecem problema e não são.
        $this->logDoTeste = (string) tempnam(sys_get_temp_dir(), 'relogio');
        $this->logAnterior = (string) ini_get('error_log');
        ini_set('error_log', $this->logDoTeste);
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->original);
        ini_set('error_log', $this->logAnterior);
        @unlink($this->logDoTeste);
    }

    public function testAceitaUmIdentificadorValido(): void
    {
        self::assertSame('Europe/Lisbon', Relogio::escolhido('Europe/Lisbon'));
    }

    /**
     * O que não pode acontecer é o app seguir no fuso do php.ini por causa de
     * um valor torto no .env: seria voltar silenciosamente ao bug.
     */
    #[DataProvider('valoresQueNaoServem')]
    public function testValorInvalidoCaiNoPadrao(string $pedido): void
    {
        self::assertSame(Relogio::PADRAO, Relogio::escolhido($pedido));
    }

    /** @return array<string, array{string}> */
    public static function valoresQueNaoServem(): array
    {
        return [
            'vazio' => [''],
            'nome inventado' => ['America/Atlantida'],
            'sigla antiga' => ['BRT'],
            'deslocamento em vez de nome' => ['-03:00'],
            'lixo' => ['; DROP TABLE'],
        ];
    }

    public function testAplicarMudaOFusoDoProcesso(): void
    {
        date_default_timezone_set('Europe/Berlin');

        Relogio::aplicar();

        self::assertNotSame('Europe/Berlin', date_default_timezone_get());
        self::assertSame(Relogio::escolhido(), date_default_timezone_get());
    }

    /**
     * O MySQL recusa nome de fuso quando as tabelas de fuso não estão
     * carregadas, o que é comum. O formato numérico funciona em qualquer uma.
     */
    public function testODeslocamentoSaiNoFormatoQueOMysqlAceita(): void
    {
        date_default_timezone_set('America/Sao_Paulo');
        self::assertSame('-03:00', Relogio::deslocamentoSql());

        date_default_timezone_set('Asia/Tokyo');
        self::assertSame('+09:00', Relogio::deslocamentoSql());

        date_default_timezone_set('UTC');
        self::assertSame('+00:00', Relogio::deslocamentoSql());
    }

    /**
     * A regressão concreta: às 23h em São Paulo, Berlim já é o dia seguinte.
     * Era disso que vinha o gasto nascendo com a data de amanhã.
     */
    public function testONoitePauloNaoViraODiaSeguinte(): void
    {
        $instante = new \DateTimeImmutable('2026-12-23 23:30', new \DateTimeZone('America/Sao_Paulo'));

        $emBerlim = $instante->setTimezone(new \DateTimeZone('Europe/Berlin'));
        $emSaoPaulo = $instante->setTimezone(new \DateTimeZone('America/Sao_Paulo'));

        self::assertSame('2026-12-24', $emBerlim->format('Y-m-d'), 'Berlim já virou o dia');
        self::assertSame('2026-12-23', $emSaoPaulo->format('Y-m-d'), 'e é por isso que o fuso importa');
    }

    /**
     * Guarda contra o tiro no pé futuro: um ponto de entrada novo em public/
     * que esqueça de aplicar o fuso reintroduz o bug só nele, e ninguém
     * perceberia até alguém lançar um gasto tarde da noite por aquele caminho.
     */
    public function testTodoPontoDeEntradaAplicaOFuso(): void
    {
        $entradas = glob(dirname(__DIR__, 2) . '/public/*.php') ?: [];

        self::assertNotSame([], $entradas, 'nenhum ponto de entrada encontrado');

        foreach ($entradas as $arquivo) {
            self::assertStringContainsString(
                'Relogio::aplicar()',
                (string) file_get_contents($arquivo),
                basename($arquivo) . ' não aplica o fuso'
            );
        }
    }
}

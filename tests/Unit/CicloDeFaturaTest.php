<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\CicloDeFatura;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * O ciclo de fatura é aritmética de calendário, e calendário tem buraco:
 * fevereiro, meses de 30 dias, viradas de ano. Estes testes existem porque
 * cada um desses casos já quebraria uma implementação ingênua.
 */
final class CicloDeFaturaTest extends TestCase
{
    private function em(string $data): DateTimeImmutable
    {
        return new DateTimeImmutable($data);
    }

    /**
     * Caso real, conferido contra uma fatura de verdade do Mercado Pago:
     * ela imprime fechamento 05/12/2026, vencimento 10/12/2026 e próximo
     * fechamento 05/01/2027.
     */
    public function testBateComUmaFaturaDeVerdade(): void
    {
        $ciclo = CicloDeFatura::de(5, 10, $this->em('2026-12-22'));

        self::assertSame('2026-12-05', $ciclo->fechamento->format('Y-m-d'));
        self::assertSame('2026-12-10', $ciclo->vencimento->format('Y-m-d'));
        self::assertSame('2027-01-05', $ciclo->proximoFechamento->format('Y-m-d'));
    }

    public function testNoDiaDoFechamentoAFaturaJaEstaFechada(): void
    {
        $ciclo = CicloDeFatura::de(5, 10, $this->em('2026-12-05'));

        self::assertSame('2026-12-05', $ciclo->fechamento->format('Y-m-d'));
        self::assertTrue($ciclo->fechada);
    }

    public function testAntesDoDiaDoFechamentoAFaturaQueFechouEADoMesPassado(): void
    {
        $ciclo = CicloDeFatura::de(5, 10, $this->em('2026-12-04'));

        self::assertSame('2026-11-05', $ciclo->fechamento->format('Y-m-d'));
        self::assertSame('2026-12-05', $ciclo->proximoFechamento->format('Y-m-d'));
    }

    public function testDepoisDeVencerAFaturaDeixaDeContarComoFechada(): void
    {
        $aberta = CicloDeFatura::de(5, 10, $this->em('2026-12-10'));
        $passada = CicloDeFatura::de(5, 10, $this->em('2026-12-11'));

        self::assertTrue($aberta->fechada, 'no dia do vencimento ainda vale avisar');
        self::assertFalse($passada->fechada);
    }

    /** Fecha dia 28 e vence dia 5: o vencimento cai no mês seguinte. */
    public function testVencimentoAntesDoFechamentoCaiNoMesSeguinte(): void
    {
        $ciclo = CicloDeFatura::de(28, 5, $this->em('2026-12-29'));

        self::assertSame('2026-12-28', $ciclo->fechamento->format('Y-m-d'));
        self::assertSame('2027-01-05', $ciclo->vencimento->format('Y-m-d'));
    }

    /**
     * O caso que quebra implementação ingênua: dia 31 em fevereiro.
     * Um `modify('-1 month')` sobre 31/03 devolve 03/03, não 28/02.
     */
    #[DataProvider('mesesCurtos')]
    public function testDiaTrintaEUmNuncaTransbordaParaOMesSeguinte(string $hoje, string $fechamento, string $proximo): void
    {
        $ciclo = CicloDeFatura::de(31, 10, $this->em($hoje));

        self::assertSame($fechamento, $ciclo->fechamento->format('Y-m-d'));
        self::assertSame($proximo, $ciclo->proximoFechamento->format('Y-m-d'));
    }

    /** @return array<string, array{string, string, string}> */
    public static function mesesCurtos(): array
    {
        return [
            'meio de fevereiro'   => ['2027-02-15', '2027-01-31', '2027-02-28'],
            'último de fevereiro' => ['2027-02-28', '2027-02-28', '2027-03-31'],
            'início de março'     => ['2027-03-01', '2027-02-28', '2027-03-31'],
            'mês de 30 dias'      => ['2027-04-15', '2027-03-31', '2027-04-30'],
            'ano bissexto'        => ['2028-02-29', '2028-02-29', '2028-03-31'],
        ];
    }

    public function testViradaDeAno(): void
    {
        $ciclo = CicloDeFatura::de(5, 10, $this->em('2027-01-03'));

        self::assertSame('2026-12-05', $ciclo->fechamento->format('Y-m-d'));
        self::assertSame('2026-12-10', $ciclo->vencimento->format('Y-m-d'));
        self::assertSame('2027-01-05', $ciclo->proximoFechamento->format('Y-m-d'));
    }

    public function testContagemDeDiasTemSinal(): void
    {
        $antes = CicloDeFatura::de(5, 10, $this->em('2026-12-06'));
        $depois = CicloDeFatura::de(5, 10, $this->em('2026-12-22'));

        self::assertSame(4, $antes->diasAteVencer);
        self::assertSame(-12, $depois->diasAteVencer, 'vencimento passado conta negativo');
        self::assertSame(14, $depois->diasAteFechar);
    }

    /**
     * A hora do dia não pode entrar na conta: com ela, "hoje é o dia do
     * fechamento" seria falso durante as 24 horas do próprio dia.
     */
    public function testAHoraDoDiaNaoAfetaOResultado(): void
    {
        $manha = CicloDeFatura::de(5, 10, $this->em('2026-12-05 00:01:00'));
        $noite = CicloDeFatura::de(5, 10, $this->em('2026-12-05 23:59:59'));

        self::assertSame('2026-12-05', $manha->fechamento->format('Y-m-d'));
        self::assertEquals($manha->fechamento, $noite->fechamento);
        self::assertSame($manha->diasAteVencer, $noite->diasAteVencer);
    }

    public function testFechamentoEVencimentoNoMesmoDia(): void
    {
        $ciclo = CicloDeFatura::de(10, 10, $this->em('2026-12-15'));

        self::assertSame('2026-12-10', $ciclo->fechamento->format('Y-m-d'));
        self::assertSame('2026-12-10', $ciclo->vencimento->format('Y-m-d'));
        self::assertFalse($ciclo->fechada, 'venceu no mesmo dia em que fechou, e isso já passou');
    }
}

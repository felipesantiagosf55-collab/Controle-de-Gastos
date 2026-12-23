<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Ics;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

/**
 * O .ics é lido por programa, não por gente: um detalhe de formato errado não
 * aparece torto na tela, aparece como "não foi possível adicionar o calendário"
 * sem dizer por quê. Por isso cada regra do formato tem teste.
 */
final class IcsTest extends TestCase
{
    private function calendario(): Ics
    {
        return new Ics('Faturas', 'gastos.local');
    }

    public function testTodaLinhaTerminaEmCrlf(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura fecha');

        $saida = $ics->render();

        // Nenhum \n solto: todo \n tem que vir precedido de \r.
        self::assertSame(
            substr_count($saida, "\r\n"),
            substr_count($saida, "\n"),
            'há quebra de linha sem CR'
        );
        self::assertStringEndsWith("END:VCALENDAR\r\n", $saida);
    }

    public function testEnvelopeMinimo(): void
    {
        $saida = $this->calendario()->render();

        foreach (['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:', 'END:VCALENDAR'] as $obrigatorio) {
            self::assertStringContainsString($obrigatorio, $saida);
        }
    }

    /** DTEND é exclusivo: um evento de um dia termina no dia seguinte. */
    public function testEventoDeUmDiaTerminaNoDiaSeguinte(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-31'), 'Fatura fecha');

        $saida = $ics->render();

        self::assertStringContainsString('DTSTART;VALUE=DATE:20270131', $saida);
        self::assertStringContainsString('DTEND;VALUE=DATE:20270201', $saida);
    }

    /**
     * Um cartão chamado "Nubank, o azul; o outro" sem escape vira vários campos
     * e o evento sai torto — ou o arquivo inteiro é recusado.
     */
    public function testEscapaOQueQuebrariaOCampo(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Vírgula, ponto; barra \\ fim');

        $saida = $ics->render();

        self::assertStringContainsString('Vírgula\\, ponto\\; barra \\\\ fim', $saida);
    }

    public function testQuebraDeLinhaNoTextoViraONDoFormato(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura', "Linha 1\nLinha 2");

        self::assertStringContainsString('DESCRIPTION:Linha 1\\nLinha 2', $ics->render());
    }

    /**
     * A dobra conta OCTETOS, não caracteres — é o que a RFC diz. E não pode
     * cortar no meio de um acento: dois octetos partidos ao meio são bytes
     * inválidos, e o leitor recusa o arquivo.
     */
    public function testDobraLinhaLongaSemPartirAcento(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), str_repeat('ãé ', 40));

        $saida = $ics->render();

        foreach (explode("\r\n", $saida) as $linha) {
            self::assertLessThanOrEqual(75, strlen($linha), 'linha passou de 75 octetos: ' . $linha);
        }

        // Se algum acento tivesse sido partido, o resultado deixaria de ser
        // UTF-8 válido — e é isso que derruba o leitor.
        self::assertTrue(mb_check_encoding($saida, 'UTF-8'), 'a dobra partiu um caractere');

        // E a continuação tem que começar com espaço, senão vira outra propriedade.
        $linhas = explode("\r\n", $saida);
        $dobradas = array_filter($linhas, static fn (string $l): bool => str_starts_with($l, ' '));
        self::assertNotSame([], $dobradas, 'nada foi dobrado');
    }

    public function testLinhaCurtaNaoEDobrada(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura fecha');

        self::assertStringContainsString("SUMMARY:Fatura fecha\r\n", $ics->render());
    }

    /**
     * O alarme é o que de fato notifica no celular. Sem ele o evento aparece no
     * calendário e não avisa ninguém — que é o oposto do objetivo.
     */
    public function testOAlarmeSaiComOAvisoPedido(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura fecha', '', 3);

        $saida = $ics->render();

        self::assertStringContainsString('BEGIN:VALARM', $saida);
        self::assertStringContainsString('TRIGGER:-P3D', $saida);
        self::assertStringContainsString('ACTION:DISPLAY', $saida);
    }

    public function testSemAvisoNaoSaiAlarme(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura fecha');

        self::assertStringNotContainsString('VALARM', $ics->render());
    }

    /**
     * O leitor reconhece o evento pelo UID. Se ele mudasse a cada busca, cada
     * atualização do feed empilharia uma cópia nova no calendário.
     */
    public function testOMesmoEventoSaiIdenticoDuasVezes(): void
    {
        $gerar = function (): string {
            $ics = $this->calendario();
            $ics->evento('fatura-7-fecha-202701', new DateTimeImmutable('2027-01-26'), 'Fatura fecha');
            return $ics->render();
        };

        self::assertSame($gerar(), $gerar(), 'o feed mudou sem nada ter mudado');
    }

    public function testOEventoNaoOcupaODia(): void
    {
        $ics = $this->calendario();
        $ics->evento('a1', new DateTimeImmutable('2027-01-26'), 'Fatura fecha');

        self::assertStringContainsString('TRANSP:TRANSPARENT', $ics->render());
    }
}

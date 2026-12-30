<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Monta um calendário iCalendar (RFC 5545).
 *
 * Escrito à mão porque o formato que o app precisa é pequeno — eventos de dia
 * inteiro com um alarme — e porque o runtime não tem dependência nenhuma, o que
 * é propriedade do projeto, não acaso.
 *
 * O formato tem três armadilhas que não perdoam, e é por elas que isto é uma
 * classe com teste em vez de um punhado de concatenações espalhadas:
 *
 * 1. As linhas terminam em CRLF. Só \n faz parte dos leitores recusar o arquivo
 *    inteiro, sem dizer por quê.
 * 2. Linha passou de 75 octetos, dobra — e a continuação começa com um espaço.
 *    O limite é em OCTETOS, não caracteres: "ã" ocupa dois, e dobrar no meio de
 *    um deles entrega um arquivo corrompido.
 * 3. Vírgula, ponto e vírgula, barra invertida e quebra de linha dentro de um
 *    texto precisam de escape. Um cartão chamado "Nubank, azul" sem isso vira
 *    dois campos e o evento sai torto.
 */
final class Ics
{
    /** @var list<string> */
    private array $linhas = [];

    public function __construct(
        private readonly string $nome,
        private readonly string $dominio
    ) {
    }

    /**
     * Um evento de dia inteiro.
     *
     * Dia inteiro, e não horário, de propósito: evento com hora carrega fuso, e
     * fuso é exatamente o que acabou de dar trabalho neste projeto. "A fatura
     * fecha dia 26" não tem hora — forçar uma só criaria chance de erro.
     *
     * @param string $uid Precisa ser estável entre duas buscas do mesmo feed:
     *                    o leitor usa ele para saber que já viu este evento. Um
     *                    uid novo a cada busca duplicaria tudo no calendário.
     * @param int    $avisarDiasAntes 0 não cria alarme.
     */
    public function evento(
        string $uid,
        DateTimeImmutable $dia,
        string $titulo,
        string $descricao = '',
        int $avisarDiasAntes = 0
    ): void {
        $this->linhas[] = 'BEGIN:VEVENT';
        $this->linhas[] = 'UID:' . $uid . '@' . $this->dominio;

        // Sem DTSTAMP o evento não é válido. Fixo no dia do evento, e não em
        // "agora", para o arquivo não mudar a cada busca sem nada ter mudado.
        $this->linhas[] = 'DTSTAMP:' . $dia->format('Ymd') . 'T000000Z';
        $this->linhas[] = 'DTSTART;VALUE=DATE:' . $dia->format('Ymd');

        // DTEND é exclusivo: um evento de um dia termina no dia seguinte. Sem
        // isto alguns leitores mostram dois dias, outros nenhum.
        $this->linhas[] = 'DTEND;VALUE=DATE:' . $dia->modify('+1 day')->format('Ymd');

        $this->linhas[] = 'SUMMARY:' . self::escapar($titulo);

        if ($descricao !== '') {
            $this->linhas[] = 'DESCRIPTION:' . self::escapar($descricao);
        }

        // Ocupado o dia todo por causa de uma fatura seria mentira na agenda de
        // quem compartilha disponibilidade.
        $this->linhas[] = 'TRANSP:TRANSPARENT';

        if ($avisarDiasAntes > 0) {
            $this->linhas[] = 'BEGIN:VALARM';
            $this->linhas[] = 'ACTION:DISPLAY';
            $this->linhas[] = 'DESCRIPTION:' . self::escapar($titulo);
            $this->linhas[] = 'TRIGGER:-P' . $avisarDiasAntes . 'D';
            $this->linhas[] = 'END:VALARM';
        }

        $this->linhas[] = 'END:VEVENT';
    }

    public function render(): string
    {
        $tudo = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Controle de Gastos//Agenda de faturas//PT',
            'CALSCALE:GREGORIAN',
            // PUBLISH: é um feed para ler, não um convite para responder.
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . self::escapar($this->nome),
            // Quanto esperar antes de buscar de novo. É pedido, não ordem: cada
            // leitor decide, e na prática buscam de poucas horas a um dia.
            'REFRESH-INTERVAL;VALUE=DURATION:PT12H',
            'X-PUBLISHED-TTL:PT12H',
            ...$this->linhas,
            'END:VCALENDAR',
        ];

        $saida = '';
        foreach ($tudo as $linha) {
            $saida .= self::dobrar($linha) . "\r\n";
        }

        return $saida;
    }

    /** A ordem importa: a barra invertida primeiro, senão ela escaparia os escapes. */
    private static function escapar(string $texto): string
    {
        return str_replace(
            ['\\', "\r\n", "\n", "\r", ';', ','],
            ['\\\\', '\\n', '\\n', '\\n', '\\;', '\\,'],
            $texto
        );
    }

    /**
     * Dobra em 75 octetos, continuando com espaço.
     *
     * Conta em octetos porque é isso que a RFC diz, e porque cortar no meio de
     * um caractere multibyte (todo acento daqui) entregaria bytes inválidos.
     * mb_strcut corta respeitando o caractere; substr cortaria no meio.
     */
    private static function dobrar(string $linha): string
    {
        if (strlen($linha) <= 75) {
            return $linha;
        }

        $pedacos = [];
        $resto = $linha;
        $limite = 75;

        while (strlen($resto) > $limite) {
            $pedaco = mb_strcut($resto, 0, $limite, 'UTF-8');
            $pedacos[] = $pedaco;
            $resto = substr($resto, strlen($pedaco));
            // A continuação gasta um octeto com o espaço da dobra.
            $limite = 74;
        }

        $pedacos[] = $resto;

        return implode("\r\n ", $pedacos);
    }
}

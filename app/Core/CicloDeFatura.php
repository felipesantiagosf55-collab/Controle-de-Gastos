<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Onde o cartão está no seu ciclo de fatura, hoje.
 *
 * Não toca no banco de propósito: recebe dois números e uma data, devolve o
 * ciclo. É o que torna a regra testável sem MySQL — e a regra aqui tem mais
 * armadilha do que parece.
 *
 * A principal: o dia guardado é o dia do MÊS, e nem todo mês tem o dia 31.
 * Um cartão que fecha dia 31 fecha dia 28 em fevereiro. Somar "-1 mês" a uma
 * data no dia 31 também não funciona: o PHP estoura 31/03 menos um mês em
 * 03/03, não em 28/02. Por isso todo salto de mês aqui passa pelo primeiro dia
 * do mês e só depois escolhe o dia, limitado ao último dia daquele mês.
 */
final class CicloDeFatura
{
    private function __construct(
        /** Data em que a fatura mais recente fechou (já passou, ou é hoje). */
        public readonly DateTimeImmutable $fechamento,
        /** Vencimento dessa fatura que fechou. */
        public readonly DateTimeImmutable $vencimento,
        /** Quando a fatura em aberto vai fechar. */
        public readonly DateTimeImmutable $proximoFechamento,
        /** Estamos entre o fechamento e o vencimento — a fatura está fechada e a pagar. */
        public readonly bool $fechada,
        /** Negativo quando o vencimento já passou. */
        public readonly int $diasAteVencer,
        public readonly int $diasAteFechar
    ) {}

    public static function de(int $diaFechamento, int $diaVencimento, ?DateTimeImmutable $hoje = null): self
    {
        // Sem hora: com hora, "hoje é o dia do fechamento" daria falso durante
        // o dia inteiro, porque 05/12 14:30 é maior que 05/12 00:00.
        $hoje = ($hoje ?? new DateTimeImmutable())->setTime(0, 0);

        $fechamentoDesteMes = self::diaDoMes($hoje, $diaFechamento);
        $fechamento = $fechamentoDesteMes <= $hoje
            ? $fechamentoDesteMes
            : self::diaDoMes($hoje->modify('first day of last month'), $diaFechamento);

        // O vencimento é o próximo dia-de-vencimento a partir do fechamento.
        // Cai no mesmo mês quando se vence depois de fechar (fecha dia 5, vence
        // dia 10), e no mês seguinte quando não (fecha dia 28, vence dia 5).
        $vencimentoNoMesDoFechamento = self::diaDoMes($fechamento, $diaVencimento);
        $vencimento = $vencimentoNoMesDoFechamento >= $fechamento
            ? $vencimentoNoMesDoFechamento
            : self::diaDoMes($fechamento->modify('first day of next month'), $diaVencimento);

        $proximoFechamento = self::diaDoMes($fechamento->modify('first day of next month'), $diaFechamento);

        return new self(
            $fechamento,
            $vencimento,
            $proximoFechamento,
            $hoje <= $vencimento,
            (int) $hoje->diff($vencimento)->format('%r%a'),
            (int) $hoje->diff($proximoFechamento)->format('%r%a')
        );
    }

    /**
     * Falta pouco para fechar, e ainda não fechou.
     *
     * O `!$this->fechada` não é redundante. Entre o fechamento e o vencimento o
     * cartão já tem uma fatura esperando pagamento, e essa cobra uma ação com
     * data — avisar ali que a *próxima* fecha logo seria empurrar o aviso que
     * importa para baixo. Quando as duas coisas valem ao mesmo tempo, pagar
     * ganha.
     *
     * `diasAteFechar` nunca é zero: no dia do fechamento a fatura já conta como
     * fechada, e o próximo fechamento é o do mês seguinte. Então "fecha hoje" é
     * assunto de `fechada`, não daqui.
     */
    public function prestesAFechar(int $dias): bool
    {
        return !$this->fechada && $this->diasAteFechar <= $dias;
    }

    /** O dia pedido dentro do mês desta data, sem nunca transbordar para o mês seguinte. */
    private static function diaDoMes(DateTimeImmutable $referencia, int $dia): DateTimeImmutable
    {
        $ultimoDia = (int) $referencia->format('t');

        return $referencia->setDate(
            (int) $referencia->format('Y'),
            (int) $referencia->format('m'),
            min(max($dia, 1), $ultimoDia)
        )->setTime(0, 0);
    }
}

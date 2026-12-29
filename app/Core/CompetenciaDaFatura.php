<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Em que mês uma fatura conta, pela regra do cartão.
 *
 * A pergunta que isto responde não está no arquivo: está em como a pessoa
 * paga aquele cartão. Dois cartões podem ter faturas com as MESMAS datas de
 * compra e contarem em meses diferentes.
 *
 * São duas contas em sequência, e separá-las é o que torna isto testável:
 *
 *   1. em que mês esta fatura fechou?   (vem das compras + o dia de fechamento)
 *   2. qual salário paga esse fechamento? (vem da regra do cartão)
 */
final class CompetenciaDaFatura
{
    public const MES_ANTERIOR = 'mes_anterior';
    public const MES_DO_FECHAMENTO = 'mes_do_fechamento';
    public const MES_SEGUINTE = 'mes_seguinte';

    /**
     * Valor => rótulo, para montar o formulário.
     *
     * Os rótulos NÃO repetem "o salário do": esse pedaço é igual nos três e
     * vive no rótulo do campo ("Pago com o salário do"), onde aparece inteiro
     * uma vez só.
     *
     * Medido no <select>, que corta o texto à direita. Com o prefixo, nenhuma
     * das três opções cabia em largura nenhuma: num telefone de 375px saía
     * "o salário do mês anterior ao fechamen". Sem ele, as três cabem
     * inteiras no telefone e também em 320px. No desktop ainda corta — a
     * grade do formulário dá só 198px ao campo, menos que o telefone dá —
     * mas o que some agora é a cauda de "fechamento", e não a palavra que
     * distingue uma opção da outra.
     *
     * (Com o prefixo essa palavra também aparecia, no fim do que cabia:
     * "o salário do mês seguint". Dava para escolher. O ganho aqui é folga,
     * não um erro consertado.)
     *
     * @return array<string, string>
     */
    public static function regras(): array
    {
        return [
            self::MES_ANTERIOR => 'mês anterior ao fechamento',
            self::MES_DO_FECHAMENTO => 'mês em que a fatura fecha',
            self::MES_SEGUINTE => 'mês seguinte ao fechamento',
        ];
    }

    public static function regraValida(mixed $valor): bool
    {
        return is_string($valor) && isset(self::regras()[$valor]);
    }

    /**
     * Mês em que a fatura fechou, deduzido da última compra.
     *
     * A última compra de uma fatura cai dentro do ciclo, ou seja, entre o dia
     * seguinte ao fechamento anterior e o próprio dia do fechamento. Então:
     *
     *   compra em 04/01, cartão fecha dia 05  -> ainda é a fatura de 05/01
     *   compra em 28/12, cartão fecha dia 05  -> já é a fatura de 05/01
     *
     * Ou seja: dia da compra depois do dia de fechamento quer dizer que ela
     * pegou o ciclo que fecha no mês SEGUINTE.
     *
     * @param list<string> $datasDeCompra datas 'AAAA-MM-DD'; créditos não entram
     */
    public static function mesDoFechamento(array $datasDeCompra, int $diaFechamento): ?string
    {
        if ($datasDeCompra === []) {
            return null;
        }

        $ultima = new DateTimeImmutable(max($datasDeCompra));

        // min() por causa do cartão que fecha dia 31: em fevereiro ele fecha
        // no dia 28, e sem isto nenhuma compra de fevereiro seria "depois do
        // fechamento" -- o ciclo inteiro escorregaria um mês.
        $diaEfetivo = min($diaFechamento, (int) $ultima->format('t'));

        $mes = $ultima->modify('first day of this month');

        if ((int) $ultima->format('j') > $diaEfetivo) {
            $mes = $mes->modify('+1 month');
        }

        return $mes->format('Y-m');
    }

    /** Aplica a regra do cartão ao mês do fechamento. */
    public static function aplicarRegra(string $mesDoFechamento, string $regra): string
    {
        $mes = new DateTimeImmutable($mesDoFechamento . '-01');

        $mes = match ($regra) {
            self::MES_ANTERIOR => $mes->modify('-1 month'),
            self::MES_SEGUINTE => $mes->modify('+1 month'),
            default => $mes,
        };

        return $mes->format('Y-m');
    }

    /**
     * As duas contas juntas. Devolve null quando não dá para deduzir —
     * arquivo sem compra nenhuma, por exemplo — e aí quem chama decide.
     *
     * @param list<string> $datasDeCompra
     */
    public static function paraOArquivo(array $datasDeCompra, int $diaFechamento, string $regra): ?string
    {
        $fechamento = self::mesDoFechamento($datasDeCompra, $diaFechamento);

        return $fechamento === null ? null : self::aplicarRegra($fechamento, $regra);
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Transforma uma fatura de cartão em PDF nas mesmas linhas que o CSV produz,
 * para seguirem pelo mesmo caminho de revisão e gravação.
 *
 * ## A conferência que torna isso aceitável
 *
 * A fatura imprime o próprio total. Somamos o que foi lido e comparamos: se
 * não bater, a leitura é recusada inteira. Sem isso, um erro de layout entraria
 * como um número plausível e ninguém notaria. Com isso, ou está certo ou falha
 * alto.
 *
 * ## Em que mês o gasto entra
 *
 * Uma fatura de dezembro traz compras de abril, agosto e setembro — são
 * parcelas. Lançar cada uma no mês da compra espalharia uma fatura por oito
 * meses, a maioria já fechada no histórico, e não responderia a pergunta que
 * importa: quanto esta fatura custa.
 *
 * Por isso a competência de todas as linhas é o **vencimento da fatura**: é
 * quando o dinheiro sai. O número da parcela vai para a descrição, para a
 * linha continuar dizendo a verdade sobre o que é.
 *
 * Essa escolha também dissolve um problema: as datas das compras vêm sem ano
 * ("29/04"), e adivinhar o ano de uma parcela 8 de 21 seria chute. O
 * vencimento, esse, vem completo no cabeçalho de todas as páginas.
 */
final class ExtratoPdf
{
    /** `14/11  MP*RRBURGUER  [Parcela 3 de 12]  R$ 82,30` */
    private const LINHA = '/^(\d{2})\/(\d{2})\s+(.+?)\s+(?:Parcela\s+(\d+)\s+de\s+(\d+)\s+)?R\$\s*([\d.]+,\d{2})$/u';

    private const TOTAL = '/^Total\s+R\$\s*([\d.]+,\d{2})$/u';

    private const VENCIMENTO = '/Vencimento:\s*(\d{2})\/(\d{2})\/(\d{4})/u';

    /** Centavos de folga na conferência, para arredondamento. */
    private const FOLGA = 0.01;

    /**
     * @return array{
     *   linhas: list<array{data: string, descricao: string, valor: float, credito: bool}>,
     *   problemas: list<string>,
     *   total: float|null,
     *   somado: float,
     *   vencimento: string|null
     * }
     */
    public static function ler(string $bytes): array
    {
        if (!str_starts_with($bytes, '%PDF-')) {
            return self::vazio(['Isso não é um arquivo PDF.']);
        }

        $paginas = Pdf::paginas($bytes);

        if ($paginas === []) {
            return self::vazio(['Não consegui abrir este PDF. Se ele pede senha, não dá para ler.']);
        }

        $textoDasLinhas = [];
        foreach ($paginas as $pagina) {
            foreach ($pagina as $linha) {
                $textoDasLinhas[] = Pdf::linhaEmTexto($linha);
            }
        }

        $vencimento = self::vencimento($textoDasLinhas);

        if ($vencimento === null) {
            return self::vazio([
                'Não achei a data de vencimento na fatura. '
                . 'Sem ela não dá para saber em que mês lançar — importe esse extrato em CSV.',
            ]);
        }

        // Texto ilegível vira "?"; num valor isso seria um número errado.
        $ilegiveis = 0;
        foreach ($textoDasLinhas as $linha) {
            $ilegiveis += substr_count($linha, '?');
        }

        [$linhas, $total] = self::transacoes($textoDasLinhas, $vencimento);

        if ($linhas === []) {
            return self::vazio([
                'Não reconheci nenhum lançamento neste PDF. '
                . 'O leitor foi escrito para a fatura do Mercado Pago; outro banco provavelmente usa outro layout.',
            ]);
        }

        $somado = 0.0;
        foreach ($linhas as $linha) {
            if (!$linha['credito']) {
                $somado += $linha['valor'];
            }
        }
        $somado = round($somado, 2);

        $problemas = [];

        if ($ilegiveis > 0) {
            $problemas[] = $ilegiveis . ' caractere(s) do PDF não puderam ser lidos. Confira os valores com atenção.';
        }

        // A trava: ou a soma bate com o total impresso, ou nada passa.
        if ($total === null) {
            return self::vazio(array_merge($problemas, [
                'A fatura não traz um total para eu conferir a leitura. '
                . 'Sem essa conferência eu não importo — o risco de lançar valor errado é grande demais.',
            ]));
        }

        if (abs($somado - $total) > self::FOLGA) {
            return self::vazio(array_merge($problemas, [
                sprintf(
                    'A leitura não fecha: somei R$ %s e a fatura diz R$ %s. '
                    . 'Alguma linha foi lida errado, então não importo nada.',
                    number_format($somado, 2, ',', '.'),
                    number_format($total, 2, ',', '.')
                ),
            ]));
        }

        return [
            'linhas' => $linhas,
            'problemas' => $problemas,
            'total' => $total,
            'somado' => $somado,
            'vencimento' => $vencimento,
        ];
    }

    /**
     * @param list<string> $textoDasLinhas
     * @return array{0: list<array{data: string, descricao: string, valor: float, credito: bool}>, 1: float|null}
     */
    private static function transacoes(array $textoDasLinhas, string $vencimento): array
    {
        $linhas = [];
        $total = null;

        foreach ($textoDasLinhas as $texto) {
            if (preg_match(self::TOTAL, $texto, $achado)) {
                // A fatura tem mais de um "Total": o dos lançamentos, e depois
                // o de "lançamentos futuros", que é bem maior e não fecha com
                // nada aqui. O que vale é o primeiro depois das transações.
                if ($linhas !== [] && $total === null) {
                    $total = Entrada::dinheiro($achado[1]);
                }

                continue;
            }

            if (!preg_match(self::LINHA, $texto, $achado)) {
                continue;
            }

            $valor = Entrada::dinheiro($achado[6]);
            $descricao = trim($achado[3]);

            if ($valor === null || $descricao === '') {
                continue;
            }

            if ($achado[4] !== '') {
                $descricao .= ' (parcela ' . $achado[4] . '/' . $achado[5] . ')';
            }

            $linhas[] = [
                'data' => $vencimento,
                'descricao' => mb_substr($descricao, 0, 255),
                'valor' => $valor,
                // Pagamento da fatura anterior aparece junto das compras e não
                // entra no total; lançá-lo contaria o dinheiro duas vezes.
                'credito' => self::ehPagamento($descricao),
            ];
        }

        return [$linhas, $total];
    }

    private static function ehPagamento(string $descricao): bool
    {
        return (bool) preg_match('/^(pagamento|cr[ée]dito|estorno)\b/iu', $descricao);
    }

    /** @param list<string> $textoDasLinhas */
    private static function vencimento(array $textoDasLinhas): ?string
    {
        foreach ($textoDasLinhas as $texto) {
            if (preg_match(self::VENCIMENTO, $texto, $achado)) {
                [, $dia, $mes, $ano] = $achado;

                return checkdate((int) $mes, (int) $dia, (int) $ano)
                    ? $ano . '-' . $mes . '-' . $dia
                    : null;
            }
        }

        return null;
    }

    /**
     * @param list<string> $problemas
     * @return array{linhas: list<array{data: string, descricao: string, valor: float, credito: bool}>, problemas: list<string>, total: float|null, somado: float, vencimento: string|null}
     */
    private static function vazio(array $problemas): array
    {
        return ['linhas' => [], 'problemas' => $problemas, 'total' => null, 'somado' => 0.0, 'vencimento' => null];
    }
}

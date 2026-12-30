<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Monta o CSV que sai do sistema. É o par de `ExtratoCsv`, que lê o que entra.
 *
 * ## Por que não é só implode(';', ...)
 *
 * **Injeção de fórmula.** Uma célula que começa com `=`, `+`, `-` ou `@` é
 * executada como fórmula ao abrir no Excel ou no Google Sheets, não exibida
 * como texto. Isso importa aqui mais do que na maioria dos sistemas: as
 * descrições vêm de extrato bancário e de fatura em PDF, texto que o usuário
 * não escreveu e não revisou linha a linha. Um estabelecimento chamado
 * `=HYPERLINK(...)` viraria um link clicável na planilha de quem exportou.
 *
 * A defesa é prefixar com apóstrofo, que o Excel lê como "isto é texto".
 * Número negativo escapa da regra: `-50` não é fórmula, é um valor, e marcá-lo
 * como texto estragaria a soma na planilha.
 *
 * ## Dois detalhes de Excel em português
 *
 * - Separador `;`, não vírgula: o Excel em pt-BR abre arquivo de vírgula tudo
 *   numa coluna só. (`ExtratoCsv` aceita os dois, então o arquivo exportado
 *   continua podendo ser reimportado aqui.)
 * - BOM no começo. Sem ele o Excel assume a codificação do sistema e os
 *   acentos chegam quebrados.
 */
final class Planilha
{
    /** O Excel lê isto como "trate como texto". */
    private const ESCUDO = "'";

    /** Caracteres que fazem uma célula virar fórmula. */
    private const PERIGOSOS = ['=', '+', '-', '@', "\t", "\r"];

    private const SEPARADOR = ';';

    /** Sem isto o Excel erra a codificação e come os acentos. */
    private const BOM = "\xEF\xBB\xBF";

    /**
     * @param list<string> $cabecalho
     * @param list<list<string>> $linhas
     */
    public static function csv(array $cabecalho, array $linhas): string
    {
        $saida = self::BOM;

        foreach (array_merge([$cabecalho], $linhas) as $linha) {
            $saida .= implode(self::SEPARADOR, array_map(self::celula(...), $linha)) . "\r\n";
        }

        return $saida;
    }

    /** Dinheiro como a planilha em português espera: vírgula decimal, sem milhar. */
    public static function dinheiro(float $valor): string
    {
        return number_format($valor, 2, ',', '');
    }

    /** AAAA-MM-DD vira DD/MM/AAAA; o que não for data passa inteiro. */
    public static function data(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $achado) === 1
            ? $achado[3] . '/' . $achado[2] . '/' . $achado[1]
            : $iso;
    }

    private static function celula(string $valor): string
    {
        $valor = self::protegerDeFormula($valor);

        // Aspas duplas dentro de campo entre aspas se escrevem dobradas.
        return '"' . str_replace('"', '""', $valor) . '"';
    }

    private static function protegerDeFormula(string $valor): string
    {
        if ($valor === '' || !in_array($valor[0], self::PERIGOSOS, true)) {
            return $valor;
        }

        // Um número negativo não é fórmula. Marcá-lo como texto quebraria a
        // soma de quem abrir a planilha, que é justamente para o que ela serve.
        if (is_numeric(str_replace(',', '.', $valor))) {
            return $valor;
        }

        return self::ESCUDO . $valor;
    }
}

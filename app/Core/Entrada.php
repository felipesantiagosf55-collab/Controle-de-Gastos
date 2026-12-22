<?php
declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/**
 * Conversão e validação dos campos que chegam dos formulários.
 *
 * Estava duplicada e torta dentro dos controllers. O pior caso era o dinheiro:
 * (float) str_replace(',', '.', '1.234,56') resulta em "1.234.56", que o PHP
 * lê como 1.234 — um gasto de mil e duzentos reais virava um de um real e
 * vinte e três centavos, sem erro nenhum.
 */
final class Entrada
{
    /**
     * Interpreta valor monetário digitado em português.
     *
     * Regra: havendo vírgula, ela é o separador decimal e os pontos são de
     * milhar ("1.234,56" => 1234.56). Sem vírgula, o ponto é decimal
     * ("10.50" => 10.5). Devolve null quando não dá para ler ou não é positivo.
     */
    /**
     * Lê um valor em dinheiro escrito como brasileiro escreve.
     *
     * O ponto é ambíguo em pt-BR: em "1.234" ele separa milhar, em "1.23" ele é
     * decimal. A regra aqui é o tamanho do grupo — exatamente 3 dígitos depois
     * do ponto, e sem vírgula na string, significa milhar. Sem isso "1.234"
     * entrava como R$ 1,23, errando por mil vezes em silêncio.
     *
     * Qualquer coisa que não seja um número inteiro é recusada, e não limpa:
     * um "15o" digitado por engano tem que voltar como erro, não virar R$ 15.
     */
    public static function dinheiro(mixed $valor): ?float
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        // Só o enfeite de moeda sai: símbolo e espaços (normal, fino, NBSP).
        $texto = preg_replace('/(?:R\$)|\s|\x{00A0}/u', '', $texto) ?? '';

        if (str_contains($texto, ',')) {
            // Com vírgula ela é o decimal, com 1 ou 2 casas; pontos só milhar.
            if (!preg_match('/^-?\d{1,3}(?:\.\d{3})*,\d{1,2}$|^-?\d+,\d{1,2}$/', $texto)) {
                return null;
            }
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        } elseif (preg_match('/^-?\d{1,3}(?:\.\d{3})+$/', $texto)) {
            // "1.234" e "1.234.567": grupos de 3, então é milhar.
            $texto = str_replace('.', '', $texto);
        } elseif (!preg_match('/^-?\d+(?:\.\d{1,2})?$/', $texto)) {
            return null;
        }

        $numero = round((float) $texto, 2);

        return $numero > 0 ? $numero : null;
    }

    /** Data no formato Y-m-d que exista de verdade (31/02 não passa). */
    public static function data(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);

        return $data !== false && $data->format('Y-m-d') === $texto ? $texto : null;
    }

    /** Texto obrigatório, já aparado e limitado. */
    public static function texto(mixed $valor, int $maximo = 255): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : mb_substr($texto, 0, $maximo);
    }

    /** Inteiro dentro de uma faixa. */
    public static function inteiroEntre(mixed $valor, int $minimo, int $maximo): ?int
    {
        if (!is_numeric($valor)) {
            return null;
        }

        $numero = (int) $valor;

        return $numero >= $minimo && $numero <= $maximo ? $numero : null;
    }
}

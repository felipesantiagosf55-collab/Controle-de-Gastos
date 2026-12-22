<?php
declare(strict_types=1);

namespace Tests\Unit;

use RuntimeException;

/**
 * Monta PDFs pequenos para os testes.
 *
 * A fatura de verdade é documento financeiro de alguém e não entra no
 * repositório. Gerar o arquivo aqui também deixa escrever o caso difícil de
 * propósito — total que não fecha, glifo sem mapa, stream comprimido — que
 * um arquivo de exemplo não traria.
 *
 * O PDF sai igual ao que o gerador da fatura real produz: fonte Type0 com
 * Identity-H, texto em índices de glifo e um /ToUnicode com faixas bfrange.
 */
final class PdfDeMentira
{
    /** O primeiro código de glifo; qualquer número serve, este imita o real. */
    private const PRIMEIRO_CODIGO = 0x0004;

    /**
     * @param list<array{0: float, 1: list<array{0: float, 1: string}>}> $linhas
     *        cada linha: [y, [[x, texto], ...]]
     */
    public static function com(array $linhas, bool $comprimido = false, bool $semMapa = false): string
    {
        [$codigos, $cmap] = self::mapa($linhas, $semMapa);

        $conteudo = '';
        foreach ($linhas as [$y, $pecas]) {
            foreach ($pecas as [$x, $texto]) {
                $conteudo .= sprintf(
                    "BT\n%.2f %.2f TD\n/F1 10 Tf\n[<%s>] TJ\nET\n",
                    $x,
                    $y,
                    self::emGlifos($texto, $codigos)
                );
            }
        }

        return self::montar($conteudo, $cmap, $comprimido);
    }

    /** Texto posicionado por matriz (`Tm`) em vez de `TD`. */
    public static function comMatriz(string $texto, float $x, float $y): string
    {
        [$codigos, $cmap] = self::mapa([[$y, [[$x, $texto]]]], false);

        $conteudo = sprintf(
            "BT\n1 0 0 1 %.2f %.2f Tm\n/F1 10 Tf\n[<%s>] TJ\nET\n",
            $x,
            $y,
            self::emGlifos($texto, $codigos)
        );

        return self::montar($conteudo, $cmap, false);
    }

    /**
     * @param list<array{0: float, 1: list<array{0: float, 1: string}>}> $linhas
     * @return array{0: array<string, int>, 1: string}
     */
    private static function mapa(array $linhas, bool $semMapa): array
    {
        $caracteres = [];
        foreach ($linhas as [, $pecas]) {
            foreach ($pecas as [, $texto]) {
                foreach (preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caractere) {
                    $caracteres[$caractere] = true;
                }
            }
        }

        $codigos = [];
        $faixas = '';
        $codigo = self::PRIMEIRO_CODIGO;

        // Cast de propósito: chave de array "0" o PHP guarda como int 0.
        foreach (array_keys($caracteres) as $chave) {
            $caractere = (string) $chave;
            $codigos[$caractere] = $codigo;
            $faixas .= sprintf("<%04X><%04X><%04X>\n", $codigo, $codigo, mb_ord($caractere, 'UTF-8'));
            $codigo++;
        }

        $quantas = count($codigos);

        return [
            $codigos,
            "/CIDInit /ProcSet findresource begin\nbegincmap\n"
            . ($semMapa ? "0 beginbfrange\nendbfrange\n" : "{$quantas} beginbfrange\n{$faixas}endbfrange\n")
            . "endcmap end\n",
        ];
    }

    /** @param array<string, int> $codigos */
    private static function emGlifos(string $texto, array $codigos): string
    {
        $hexadecimal = '';

        foreach (preg_split('//u', $texto, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $caractere) {
            // Sem código conhecido, escreve um glifo que o mapa não cobre: é
            // assim que o leitor encontra texto que não sabe ler.
            $hexadecimal .= sprintf('%04X', $codigos[$caractere] ?? 0xFFFF);
        }

        return $hexadecimal;
    }

    private static function montar(string $conteudo, string $cmap, bool $comprimido): string
    {
        $fluxo = $conteudo;

        if ($comprimido) {
            $comprimidoOuFalso = gzcompress($conteudo);

            if ($comprimidoOuFalso === false) {
                throw new RuntimeException('gzcompress falhou ao montar o PDF de teste.');
            }

            $fluxo = $comprimidoOuFalso;
        }
        $filtro = $comprimido ? ' /Filter /FlateDecode' : '';

        return "%PDF-1.4\n"
            . "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n"
            . "2 0 obj << /Type /Pages /Kids [4 0 R] /Count 1 >> endobj\n"
            . "3 0 obj << /ProcSet [/PDF /Text] /Font << /F1 6 0 R >> >> endobj\n"
            . "4 0 obj << /Type /Page /Parent 2 0 R /Resources 3 0 R /Contents 5 0 R >> endobj\n"
            . '5 0 obj << /Length ' . strlen($fluxo) . $filtro . " >>\nstream\n" . $fluxo . "\nendstream endobj\n"
            . "6 0 obj << /Type /Font /Subtype /Type0 /Encoding /Identity-H /ToUnicode 7 0 R >> endobj\n"
            . '7 0 obj << /Length ' . strlen($cmap) . " >>\nstream\n" . $cmap . "\nendstream endobj\n"
            . "%%EOF\n";
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lê o CSV de fatura que o banco exporta e devolve linhas limpas.
 *
 * Não toca em banco de dados nem em sessão: recebe texto, devolve estrutura.
 * É o que permite testar contra arquivos de verdade sem subir nada.
 *
 * O formato não é padronizado entre bancos, então aqui se lida com o que
 * aparece na prática: cabeçalho em português ou inglês, vírgula ou
 * ponto-e-vírgula separando as colunas, vírgula decimal, BOM no começo do
 * arquivo e valor negativo significando pagamento (crédito), não gasto.
 */
final class ExtratoCsv
{
    /** Nomes de coluna já vistos, por campo. */
    private const COLUNAS = [
        'data' => ['date', 'data', 'data da compra', 'data de compra', 'dia'],
        'descricao' => ['title', 'descricao', 'descrição', 'estabelecimento', 'lancamento', 'lançamento', 'historico', 'histórico'],
        'valor' => ['amount', 'valor', 'valor (r$)', 'value', 'montante'],
    ];

    private const LIMITE_DE_LINHAS = 2000;

    /**
     * @return array{linhas: list<array{data: string, descricao: string, valor: float, credito: bool}>, problemas: list<string>}
     */
    public static function ler(string $conteudo): array
    {
        $problemas = [];

        // BOM do Excel: invisível, mas gruda no primeiro cabeçalho e faz
        // "date" virar algo que não casa com nada.
        $conteudo = preg_replace('/^\xEF\xBB\xBF/', '', $conteudo) ?? $conteudo;

        if (!mb_check_encoding($conteudo, 'UTF-8')) {
            // Exportação do Excel em pt-BR costuma sair em Latin-1.
            $conteudo = mb_convert_encoding($conteudo, 'UTF-8', 'ISO-8859-1');
        }

        $linhasDeTexto = preg_split('/\r\n|\r|\n/', trim($conteudo)) ?: [];

        if ($linhasDeTexto === [] || $linhasDeTexto === ['']) {
            return ['linhas' => [], 'problemas' => ['O arquivo está vazio.']];
        }

        $separador = self::descobrirSeparador($linhasDeTexto[0]);
        $cabecalho = str_getcsv(array_shift($linhasDeTexto), $separador, '"', '\\');
        $onde = self::mapearColunas($cabecalho);

        foreach (['data', 'descricao', 'valor'] as $campo) {
            if (!isset($onde[$campo])) {
                return [
                    'linhas' => [],
                    'problemas' => ['Não encontrei a coluna de ' . $campo . ' no arquivo. '
                        . 'O cabeçalho lido foi: ' . implode(', ', array_map(static fn (?string $c): string => trim((string) $c), $cabecalho)) . '.'],
                ];
            }
        }

        $linhas = [];

        foreach ($linhasDeTexto as $numero => $texto) {
            if (trim($texto) === '') {
                continue;
            }

            if (count($linhas) >= self::LIMITE_DE_LINHAS) {
                $problemas[] = 'O arquivo passa de ' . self::LIMITE_DE_LINHAS . ' linhas; o resto foi ignorado.';
                break;
            }

            $celulas = str_getcsv($texto, $separador, '"', '\\');
            $linhaHumana = $numero + 2; // +1 pelo cabeçalho, +1 porque gente conta do 1

            $data = self::lerData($celulas[$onde['data']] ?? '');
            $descricao = Entrada::texto($celulas[$onde['descricao']] ?? '', 255);
            $valor = self::lerValor($celulas[$onde['valor']] ?? '');

            if ($data === null || $descricao === null || $valor === null) {
                $problemas[] = 'Linha ' . $linhaHumana . ' ignorada: '
                    . ($data === null ? 'data inválida' : ($descricao === null ? 'sem descrição' : 'valor inválido'))
                    . '.';
                continue;
            }

            $linhas[] = [
                'data' => $data,
                'descricao' => $descricao,
                // O sinal já foi lido; daqui para frente o valor é sempre positivo
                // e quem diz o que ele é são os campos, não o sinal.
                'valor' => abs($valor),
                'credito' => $valor < 0,
            ];
        }

        return ['linhas' => $linhas, 'problemas' => $problemas];
    }

    /** Vírgula ou ponto-e-vírgula: vence quem aparece mais no cabeçalho. */
    private static function descobrirSeparador(string $cabecalho): string
    {
        return substr_count($cabecalho, ';') > substr_count($cabecalho, ',') ? ';' : ',';
    }

    /**
     * @param list<string> $cabecalho
     * @return array<string, int>
     */
    private static function mapearColunas(array $cabecalho): array
    {
        $onde = [];

        foreach ($cabecalho as $posicao => $nome) {
            $limpo = mb_strtolower(trim($nome));

            foreach (self::COLUNAS as $campo => $apelidos) {
                if (!isset($onde[$campo]) && in_array($limpo, $apelidos, true)) {
                    $onde[$campo] = $posicao;
                }
            }
        }

        return $onde;
    }

    /** Aceita 2026-12-22 e 22/12/2026; devolve sempre no formato do banco. */
    private static function lerData(string $bruta): ?string
    {
        $bruta = trim($bruta);

        foreach (['Y-m-d', 'd/m/Y', 'd/m/y', 'd-m-Y'] as $formato) {
            $data = \DateTimeImmutable::createFromFormat('!' . $formato, $bruta);

            // createFromFormat aceita 31/02 e "corrige" para 03/03 calado.
            // A volta ao texto original é o que denuncia isso.
            if ($data !== false && $data->format($formato) === $bruta) {
                return $data->format('Y-m-d');
            }
        }

        return null;
    }

    /** "- 340,34" → -340.34 · "1.008,23" → 1008.23 · "50.08" → 50.08 */
    private static function lerValor(string $bruto): ?float
    {
        $texto = trim($bruto);

        if ($texto === '') {
            return null;
        }

        $negativo = str_starts_with($texto, '-') || str_ends_with($texto, '-');
        $texto = preg_replace('/[^0-9.,]/', '', $texto) ?? '';

        if ($texto === '') {
            return null;
        }

        // Com vírgula presente ela é o decimal e o ponto é milhar (1.008,23).
        // Sem vírgula, o ponto é o decimal (50.08).
        if (str_contains($texto, ',')) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        }

        if (!is_numeric($texto)) {
            return null;
        }

        $numero = round((float) $texto, 2);

        if ($numero == 0.0) {
            return null;
        }

        return $negativo ? -$numero : $numero;
    }
}

<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Tira de um PDF o texto com a posição de cada pedaço, e remonta as linhas.
 *
 * Por que isto existe em vez de uma biblioteca: o trabalho que uma faria é
 * exatamente este, e o parser do layout da fatura seria meu de qualquer jeito.
 * Medido no PDF real do Mercado Pago, 6.694 caracteres, nenhum sem decodificar.
 *
 * Quanto é preciso entender de PDF para isso:
 *
 * 1. O arquivo é uma lista de objetos "N 0 obj ... endobj". Alguns carregam
 *    streams, quase sempre comprimidos com Flate (zlib, que o PHP já tem).
 * 2. O conteúdo de uma página é um stream de operadores. Texto aparece entre
 *    `BT` e `ET`, posicionado por `Td`/`TD`/`Tm` e escrito por `Tj`/`TJ`.
 * 3. O texto não são letras: são **índices de glifo** da fonte embutida. Quem
 *    traduz é o `/ToUnicode` da fonte, um CMap com faixas `bfrange`/`bfchar`.
 *
 * O passo 3 é o que derruba a leitura ingênua: sem o CMap, extrair o stream
 * devolve lixo binário que *parece* texto corrompido.
 *
 * O que esta classe NÃO faz: PDF protegido por senha, texto em imagem
 * (precisaria de OCR) e streams em formatos fora o Flate. Em todos esses casos
 * ela devolve o que conseguiu, e quem chama confere se faz sentido.
 */
final class Pdf
{
    /** Um PDF de fatura tem dezenas de KB; muito acima disso é outra coisa. */
    private const LIMITE_DESCOMPRIMIDO = 20971520; // 20 MB

    /** Diferença de altura, em pontos, para dois pedaços serem a mesma linha. */
    private const TOLERANCIA_DA_LINHA = 3.0;

    /**
     * Páginas, cada uma com suas linhas; cada linha com os pedaços já ordenados
     * da esquerda para a direita.
     *
     * @return list<list<list<array{x: float, texto: string}>>>
     */
    public static function paginas(string $bytes): array
    {
        $objetos = self::objetos($bytes);
        $fontes = self::fontes($objetos);
        $paginas = [];

        foreach (self::numerosDasPaginas($objetos) as $numeroDaPagina) {
            $conteudo = self::conteudoDaPagina($objetos, $numeroDaPagina);

            if ($conteudo === null) {
                continue;
            }

            $paginas[] = self::emLinhas(self::pedacos($conteudo, $fontes));
        }

        return $paginas;
    }

    /**
     * O texto de uma linha, com os pedaços separados por espaço.
     *
     * @param list<array{x: float, texto: string}> $linha
     */
    public static function linhaEmTexto(array $linha): string
    {
        return implode(' ', array_map(static fn (array $p): string => $p['texto'], $linha));
    }

    /**
     * Pedaços de texto com coordenada, na ordem em que aparecem no stream.
     *
     * @param array<string, array<int, int>> $fontes
     * @return list<array{x: float, y: float, texto: string}>
     */
    private static function pedacos(string $conteudo, array $fontes): array
    {
        $pedacos = [];

        if (!preg_match_all('/BT(.*?)ET/s', $conteudo, $blocos)) {
            return [];
        }

        foreach ($blocos[1] as $bloco) {
            $posicao = self::posicao($bloco);

            if ($posicao === null) {
                continue;
            }

            preg_match('/\/(F\d+)\s/', $bloco, $nomeDaFonte);
            $mapa = $fontes[$nomeDaFonte[1] ?? ''] ?? [];

            $texto = '';
            if (preg_match_all('/<([0-9A-Fa-f]+)>/', $bloco, $hexadecimais)) {
                foreach ($hexadecimais[1] as $hexadecimal) {
                    $texto .= self::decodificar($hexadecimal, $mapa);
                }
            }

            if (trim($texto) !== '') {
                $pedacos[] = ['x' => $posicao[0], 'y' => $posicao[1], 'texto' => trim($texto)];
            }
        }

        return $pedacos;
    }

    /**
     * `x y Td`, `x y TD` ou a matriz `a b c d x y Tm`: em todas, x e y vêm
     * por último.
     *
     * @return array{0: float, 1: float}|null
     */
    private static function posicao(string $bloco): ?array
    {
        if (preg_match('/(-?[\d.]+)\s+(-?[\d.]+)\s+T[dD]\b/', $bloco, $m)) {
            return [(float) $m[1], (float) $m[2]];
        }

        if (preg_match('/(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+Tm\b/', $bloco, $m)) {
            return [(float) $m[5], (float) $m[6]];
        }

        return null;
    }

    /**
     * Identity-H escreve dois bytes por glifo.
     *
     * @param array<int, int> $mapa
     */
    private static function decodificar(string $hexadecimal, array $mapa): string
    {
        $texto = '';

        foreach (str_split($hexadecimal, 4) as $par) {
            if (strlen($par) < 4) {
                continue;
            }

            $codigo = (int) hexdec($par);
            $unicode = $mapa[$codigo] ?? null;

            if ($unicode === null) {
                // Sem mapa não há como adivinhar: um "?" denuncia o buraco em
                // vez de inventar uma letra plausível.
                $texto .= '?';
                continue;
            }

            $caractere = mb_chr($unicode, 'UTF-8');

            // Comparação estrita de propósito: mb_chr(0x30) devolve "0", que o
            // PHP considera falsy. Com `?:` todo zero do documento virava "?" —
            // e R$ 1.008,23 virava R$ 1.??8,23 sem nada reclamar.
            $texto .= $caractere === false ? '?' : $caractere;
        }

        return $texto;
    }

    /**
     * Agrupa por altura: o que está na mesma faixa de y é a mesma linha visual.
     *
     * É este passo que resolve o problema que derruba a leitura por texto
     * corrido — ela entrega as colunas desencontradas e gruda o valor de uma
     * compra no nome de outra.
     *
     * @param list<array{x: float, y: float, texto: string}> $pedacos
     * @return list<list<array{x: float, texto: string}>>
     */
    private static function emLinhas(array $pedacos): array
    {
        // A altura fica num campo, não na chave: "700.0" viraria a chave
        // inteira 700 e duas alturas próximas se confundiriam.
        $grupos = [];

        foreach ($pedacos as $pedaco) {
            $peca = ['x' => $pedaco['x'], 'texto' => $pedaco['texto']];

            foreach ($grupos as $posicao => $grupo) {
                if (abs($grupo['y'] - $pedaco['y']) <= self::TOLERANCIA_DA_LINHA) {
                    $grupos[$posicao]['pecas'][] = $peca;
                    continue 2;
                }
            }

            $grupos[] = ['y' => $pedaco['y'], 'pecas' => [$peca]];
        }

        // De cima para baixo: no PDF o y cresce para cima.
        usort($grupos, static fn (array $a, array $b): int => $b['y'] <=> $a['y']);

        $linhas = [];
        foreach ($grupos as $grupo) {
            $linha = $grupo['pecas'];
            usort($linha, static fn (array $a, array $b): int => $a['x'] <=> $b['x']);
            $linhas[] = $linha;
        }

        return $linhas;
    }

    /** @return array<int, string> número do objeto => corpo */
    private static function objetos(string $bytes): array
    {
        $objetos = [];

        if (preg_match_all('/(\d+)\s+\d+\s+obj\b(.*?)\bendobj/s', $bytes, $achados, PREG_SET_ORDER)) {
            foreach ($achados as $achado) {
                $objetos[(int) $achado[1]] = $achado[2];
            }
        }

        return $objetos;
    }

    /** @param array<int, string> $objetos */
    private static function stream(array $objetos, int $numero): ?string
    {
        $corpo = $objetos[$numero] ?? null;

        if ($corpo === null) {
            return null;
        }

        $inicio = strpos($corpo, 'stream');
        $fim = strrpos($corpo, 'endstream');

        if ($inicio === false || $fim === false || $fim <= $inicio) {
            return null;
        }

        $cabecalho = substr($corpo, 0, $inicio);
        $inicio += 6;

        while (in_array($corpo[$inicio] ?? '', ["\r", "\n"], true)) {
            $inicio++;
        }

        $cru = substr($corpo, $inicio, $fim - $inicio);

        if (!str_contains($cabecalho, 'FlateDecode')) {
            return $cru;
        }

        // Stream comprimido vindo de fora pode inflar muito mais do que ocupa.
        // O teto evita que um arquivo pequeno engula a memória do processo.
        $inflado = @gzuncompress($cru, self::LIMITE_DESCOMPRIMIDO);

        if ($inflado === false) {
            $inflado = @gzinflate($cru, self::LIMITE_DESCOMPRIMIDO);
        }

        return $inflado === false ? null : $inflado;
    }

    /**
     * Nome da fonte no stream (/F1, /F2…) => mapa de glifo para Unicode.
     *
     * @param array<int, string> $objetos
     * @return array<string, array<int, int>>
     */
    private static function fontes(array $objetos): array
    {
        $fontes = [];

        foreach ($objetos as $corpo) {
            if (!preg_match('/\/Font\s*<<(.*?)>>/s', $corpo, $dicionario)) {
                continue;
            }

            preg_match_all('/\/(F\d+)\s+(\d+)\s+\d+\s+R/', $dicionario[1], $achados, PREG_SET_ORDER);

            foreach ($achados as $achado) {
                $fonte = $objetos[(int) $achado[2]] ?? '';

                if (preg_match('/\/ToUnicode\s+(\d+)\s+\d+\s+R/', $fonte, $referencia)) {
                    $mapa = self::cmap((string) self::stream($objetos, (int) $referencia[1]));

                    // Fonte declarada com mapa vazio existe neste PDF; não pode
                    // apagar o mapa bom de outra com o mesmo nome em outra página.
                    if ($mapa !== [] || !isset($fontes[$achado[1]])) {
                        $fontes[$achado[1]] = $mapa === [] ? ($fontes[$achado[1]] ?? []) : $mapa;
                    }
                }
            }
        }

        return $fontes;
    }

    /**
     * Lê um CMap /ToUnicode.
     *
     * Dois formatos: `bfchar` mapeia código a código, `bfrange` mapeia faixas —
     * e faixa vem de dois jeitos, com um início de contagem ou com a lista
     * explícita de destinos.
     *
     * @return array<int, int>
     */
    private static function cmap(string $texto): array
    {
        $mapa = [];

        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $texto, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                preg_match_all(
                    '/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:<([0-9A-Fa-f]+)>|\[(.*?)\])/s',
                    $bloco,
                    $achados,
                    PREG_SET_ORDER
                );

                foreach ($achados as $achado) {
                    $de = (int) hexdec($achado[1]);
                    $ate = (int) hexdec($achado[2]);

                    if (($achado[3] ?? '') !== '') {
                        $primeiro = (int) hexdec($achado[3]);
                        for ($codigo = $de; $codigo <= $ate; $codigo++) {
                            $mapa[$codigo] = $primeiro + ($codigo - $de);
                        }
                        continue;
                    }

                    preg_match_all('/<([0-9A-Fa-f]+)>/', $achado[4] ?? '', $destinos);
                    foreach ($destinos[1] as $posicao => $hexadecimal) {
                        $mapa[$de + $posicao] = (int) hexdec($hexadecimal);
                    }
                }
            }
        }

        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $texto, $blocos)) {
            foreach ($blocos[1] as $bloco) {
                preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $bloco, $achados, PREG_SET_ORDER);

                foreach ($achados as $achado) {
                    $mapa[(int) hexdec($achado[1])] = (int) hexdec($achado[2]);
                }
            }
        }

        return $mapa;
    }

    /**
     * @param array<int, string> $objetos
     * @return list<int>
     */
    private static function numerosDasPaginas(array $objetos): array
    {
        $paginas = [];

        foreach ($objetos as $numero => $corpo) {
            if (preg_match('/\/Type\s*\/Page\b/', $corpo)) {
                $paginas[] = $numero;
            }
        }

        sort($paginas);

        return $paginas;
    }

    /** @param array<int, string> $objetos */
    private static function conteudoDaPagina(array $objetos, int $pagina): ?string
    {
        $corpo = $objetos[$pagina] ?? '';

        // /Contents pode ser um objeto só ou uma lista deles.
        if (preg_match('/\/Contents\s+(\d+)\s+\d+\s+R/', $corpo, $referencia)) {
            return self::stream($objetos, (int) $referencia[1]);
        }

        if (preg_match('/\/Contents\s*\[(.*?)\]/s', $corpo, $lista)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $lista[1], $referencias);

            $junto = '';
            foreach ($referencias[1] as $numero) {
                $junto .= (string) self::stream($objetos, (int) $numero) . "\n";
            }

            return $junto === '' ? null : $junto;
        }

        return null;
    }
}

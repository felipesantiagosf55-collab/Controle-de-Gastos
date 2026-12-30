<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Gráficos em SVG gerados no servidor.
 *
 * Sem CDN e sem biblioteca: o projeto não tem build step nem dependências, e a
 * aplicação roda local. SVG puro mantém isso, funciona offline e imprime bem.
 *
 * Decisões que não são estéticas:
 * - Gasto por categoria é parte-do-todo, então vira BARRA ORDENADA, não pizza:
 *   comparar comprimentos é muito mais preciso do que comparar fatias.
 * - No máximo 7 categorias; o resto vira "Outras", em cinza. Acima disso a
 *   leitura por cor deixa de funcionar.
 * - Cada barra leva o nome e o valor escritos. Quatro das cores da paleta ficam
 *   abaixo de 3:1 de contraste no fundo claro, e a regra de alívio exige rótulo
 *   visível ou tabela — aqui tem os dois.
 * - Cada forma tem <title>, que o navegador mostra como tooltip nativa, sem JS.
 */
final class Grafico
{
    private const MAXIMO_DE_FATIAS = 7;
    /** Mesmas famílias da folha de estilo: rótulo em sans, número em mono. */
    private const SANS = "'Plex Sans', system-ui, sans-serif";
    private const MONO = "'Plex Mono', ui-monospace, monospace";
    /* Cores como CSS, não como hex cravado: o SVG é montado no servidor e não
       sabe se quem olha está no claro ou no escuro. Quem troca é a folha. */
    private const TINTA = 'var(--g-tinta, #22252b)';
    private const TINTA_FRACA = 'var(--g-tinta-fraca, #8a9099)';
    private const GRADE = 'var(--g-grade, #eceae4)';
    /* O trilho atrás da barra dá escala, então pede um pouco mais de presença
       que as linhas de grade — no escuro a diferença é o que o torna visível. */
    private const TRILHO = 'var(--g-trilho, #eceae4)';

    private static function esc(string $texto): string
    {
        return htmlspecialchars($texto, ENT_QUOTES, 'UTF-8');
    }

    private static function moeda(float $valor): string
    {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }

    private static function cortar(string $texto, int $maximo): string
    {
        return mb_strlen($texto) > $maximo ? mb_substr($texto, 0, $maximo - 1) . '…' : $texto;
    }

    /** Barra horizontal com a ponta de dados arredondada (4px) e a base reta. */
    private static function barraHorizontal(float $x, float $y, float $largura, float $altura, string $cor, string $titulo): string
    {
        $r = 4.0;
        $titulo = '<title>' . self::esc($titulo) . '</title>';

        if ($largura <= $r) {
            return sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" style="fill:%s">%s</rect>',
                $x, $y, max($largura, 1), $altura, self::esc($cor), $titulo);
        }

        $d = sprintf(
            'M%.1f,%.1f H%.1f Q%.1f,%.1f %.1f,%.1f V%.1f Q%.1f,%.1f %.1f,%.1f H%.1f Z',
            $x, $y,
            $x + $largura - $r,
            $x + $largura, $y, $x + $largura, $y + $r,
            $y + $altura - $r,
            $x + $largura, $y + $altura, $x + $largura - $r, $y + $altura,
            $x
        );

        return sprintf('<path d="%s" style="fill:%s">%s</path>', $d, self::esc($cor), $titulo);
    }

    /** Coluna vertical com o topo arredondado e a base ancorada no eixo. */
    private static function colunaVertical(float $x, float $topo, float $largura, float $base, string $cor, string $titulo): string
    {
        $r = 4.0;
        $altura = $base - $topo;
        $titulo = '<title>' . self::esc($titulo) . '</title>';

        if ($altura <= $r) {
            return sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" style="fill:%s">%s</rect>',
                $x, $base - max($altura, 1), $largura, max($altura, 1), self::esc($cor), $titulo);
        }

        $d = sprintf(
            'M%.1f,%.1f V%.1f Q%.1f,%.1f %.1f,%.1f H%.1f Q%.1f,%.1f %.1f,%.1f V%.1f Z',
            $x, $base,
            $topo + $r,
            $x, $topo, $x + $r, $topo,
            $x + $largura - $r,
            $x + $largura, $topo, $x + $largura, $topo + $r,
            $base
        );

        return sprintf('<path d="%s" style="fill:%s">%s</path>', $d, self::esc($cor), $titulo);
    }

    /**
     * Gasto por categoria no mês: barras ordenadas da maior para a menor.
     *
     * @param list<array{nome: string, cor: string, total: float}> $dados já ordenado desc
     */
    public static function porCategoria(array $dados): string
    {
        if ($dados === []) {
            return '<p class="grafico-vazio">Nenhum gasto neste mês ainda — lance o primeiro para ver o gráfico.</p>';
        }

        // Acima de 7 classes a leitura por cor quebra: o excedente vira "Outras".
        if (count($dados) > self::MAXIMO_DE_FATIAS) {
            $visiveis = array_slice($dados, 0, self::MAXIMO_DE_FATIAS);
            $resto = array_slice($dados, self::MAXIMO_DE_FATIAS);
            $visiveis[] = [
                'nome' => 'Outras (' . count($resto) . ')',
                'cor' => Paleta::NEUTRA,
                'total' => array_sum(array_column($resto, 'total')),
            ];
            $dados = $visiveis;
        }

        $maior = max(array_column($dados, 'total')) ?: 1.0;
        $total = array_sum(array_column($dados, 'total'));

        $gutter = 150.0;      // nome da categoria
        $valorEspaco = 110.0; // valor escrito à direita
        $largura = 620.0;
        $alturaBarra = 18.0;
        $espaco = 12.0;       // folga entre barras, bem acima dos 2px mínimos
        $topo = 8.0;
        $trilho = $largura - $gutter - $valorEspaco;
        $altura = (int) ($topo * 2 + count($dados) * ($alturaBarra + $espaco) - $espaco);

        $svg = sprintf(
            '<svg viewBox="0 0 %d %d" width="100%%" height="%d" role="img" xmlns="http://www.w3.org/2000/svg" font-family="%s" aria-label="Gasto por categoria no mês">',
            (int) $largura, $altura, $altura, self::SANS
        );

        $y = $topo;
        foreach ($dados as $fatia) {
            $comprimento = $trilho * ($fatia['total'] / $maior);
            $fatiaDoTotal = $total > 0 ? ($fatia['total'] / $total) * 100 : 0;
            $titulo = sprintf('%s: %s (%.1f%% do mês)', $fatia['nome'], self::moeda($fatia['total']), $fatiaDoTotal);

            $svg .= sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="end" font-size="13" style="fill:%s">%s</text>',
                $gutter - 10, $y + $alturaBarra - 4, self::TINTA, self::esc(self::cortar($fatia['nome'], 20))
            );

            // trilho recessivo, para dar escala à barra
            $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="4" style="fill:%s"/>',
                $gutter, $y, $trilho, $alturaBarra, self::TRILHO);

            $svg .= self::barraHorizontal($gutter, $y, $comprimento, $alturaBarra, Paleta::corCss($fatia['cor']), $titulo);

            $svg .= sprintf(
                '<text x="%.1f" y="%.1f" text-anchor="end" font-family="%s" font-size="12.5" style="fill:%s">%s</text>',
                $largura, $y + $alturaBarra - 4, self::MONO, self::TINTA, self::esc(self::moeda($fatia['total']))
            );

            $y += $alturaBarra + $espaco;
        }

        return $svg . '</svg>';
    }

    /**
     * Renda x gasto nos últimos meses, em colunas agrupadas.
     *
     * Duas séries distintas pedem cor categórica: azul (slot 1) e laranja
     * (slot 2), par vizinho validado para daltonismo. Um eixo só — nunca dois,
     * porque as duas séries são a mesma grandeza, em reais.
     *
     * @param list<array{mes: string, renda: float, gastos: float}> $serie
     */
    public static function evolucao(array $serie): string
    {
        if ($serie === []) {
            return '<p class="grafico-vazio">Ainda não há meses para comparar.</p>';
        }

        $azul = Paleta::corCss('#257de0');
        $laranja = Paleta::corCss('#f47230');
        $abreviacoes = ['01' => 'jan', '02' => 'fev', '03' => 'mar', '04' => 'abr',
                        '05' => 'mai', '06' => 'jun', '07' => 'jul', '08' => 'ago',
                        '09' => 'set', '10' => 'out', '11' => 'nov', '12' => 'dez'];

        $largura = 620.0;
        $altura = 240.0;
        $margemEsquerda = 60.0;
        $margemBaixo = 42.0;
        $margemTopo = 16.0;
        $base = $altura - $margemBaixo;
        $areaLargura = $largura - $margemEsquerda - 16.0;

        $maior = 0.0;
        foreach ($serie as $ponto) {
            $maior = max($maior, $ponto['renda'], $ponto['gastos']);
        }

        // Tudo zero não é uma escala de zero a um: é não ter o que mostrar.
        // Sem isto o eixo saía "1, 1, 0, 0", rótulos de uma grandeza inventada.
        if ($maior <= 0.0) {
            return '<p class="grafico-vazio">Ainda não há renda nem gastos para comparar.</p>';
        }

        $svg = sprintf(
            '<svg viewBox="0 0 %d %d" width="100%%" height="%d" role="img" xmlns="http://www.w3.org/2000/svg" aria-label="Renda e gastos dos últimos meses">',
            (int) $largura, (int) $altura, (int) $altura
        );

        // Grade recessiva, três níveis. A escala do eixo é decidida UMA vez,
        // pelo maior valor: sem isso o mesmo eixo mostrava "1.2k" em cima e
        // "823" embaixo, duas notações para a mesma grandeza.
        $emMilhares = $maior >= 1000;

        for ($i = 0; $i <= 3; $i++) {
            $valor = $maior * $i / 3;
            $y = $base - ($base - $margemTopo) * ($i / 3);
            $rotulo = $emMilhares
                ? rtrim(rtrim(number_format($valor / 1000, 1, ',', '.'), '0'), ',') . 'k'
                : number_format($valor, 0, ',', '.');

            $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" style="stroke:%s" stroke-width="1"/>',
                $margemEsquerda, $y, $largura - 16, $y, self::GRADE);
            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="end" font-size="11" style="fill:%s">%s</text>',
                $margemEsquerda - 8, $y + 4, self::TINTA_FRACA, self::esc($rotulo));
        }

        $passo = $areaLargura / count($serie);
        $larguraBarra = min(22.0, ($passo - 10) / 2);
        $ultimo = count($serie) - 1;

        foreach ($serie as $indice => $ponto) {
            $centro = $margemEsquerda + $passo * $indice + $passo / 2;
            $mesRotulo = $abreviacoes[substr($ponto['mes'], 5, 2)] ?? $ponto['mes'];

            // 2px de folga entre as duas barras do mesmo mês
            $xRenda = $centro - $larguraBarra - 1;
            $xGastos = $centro + 1;

            // Zero não desenha nada. Um tracinho de 1px no lugar de zero seria
            // lido como "gastou pouco", que é diferente de "não gastou".
            if ($ponto['renda'] > 0) {
                $svg .= self::colunaVertical(
                    $xRenda, $base - ($base - $margemTopo) * ($ponto['renda'] / $maior),
                    $larguraBarra, $base, $azul,
                    sprintf('%s — renda: %s', $mesRotulo, self::moeda($ponto['renda']))
                );
            }
            if ($ponto['gastos'] > 0) {
                $svg .= self::colunaVertical(
                    $xGastos, $base - ($base - $margemTopo) * ($ponto['gastos'] / $maior),
                    $larguraBarra, $base, $laranja,
                    sprintf('%s — gastos: %s', $mesRotulo, self::moeda($ponto['gastos']))
                );
            }

            $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-size="12" style="fill:%s">%s</text>',
                $centro, $base + 18, self::TINTA_FRACA, self::esc($mesRotulo));

            // Rótulo direto só no mês corrente: número em todo ponto polui.
            if ($indice === $ultimo && $ponto['gastos'] > 0) {
                $svg .= sprintf('<text x="%.1f" y="%.1f" text-anchor="middle" font-size="11" style="fill:%s">%s</text>',
                    $centro, $base + 34, self::TINTA,
                    self::esc(self::moeda($ponto['gastos']) . ' gastos'));
            }
        }

        $svg .= sprintf('<line x1="%.1f" y1="%.1f" x2="%.1f" y2="%.1f" style="stroke:%s" stroke-width="1"/>',
            $margemEsquerda, $base, $largura - 16, $base, '#dadce0');

        return $svg . '</svg>';
    }
}

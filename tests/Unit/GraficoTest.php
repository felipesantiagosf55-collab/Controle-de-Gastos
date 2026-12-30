<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Grafico;
use App\Core\Paleta;
use PHPUnit\Framework\TestCase;

final class GraficoTest extends TestCase
{
    /** @return list<array{nome: string, cor: string, total: float}> */
    private function categorias(int $quantidade): array
    {
        $dados = [];
        for ($i = $quantidade; $i >= 1; $i--) {
            $dados[] = ['nome' => "Cat {$i}", 'cor' => '#257de0', 'total' => (float) ($i * 10)];
        }

        return $dados;
    }

    public function testSemDadosMostraRecadoEmVezDeGraficoVazio(): void
    {
        $svg = Grafico::porCategoria([]);

        self::assertStringContainsString('grafico-vazio', $svg);
        self::assertStringNotContainsString('<svg', $svg);
    }

    public function testDesenhaUmaBarraPorCategoriaComASuaCor(): void
    {
        $svg = Grafico::porCategoria([
            ['nome' => 'Mercado', 'cor' => '#00b894', 'total' => 450.80],
            ['nome' => 'Transporte', 'cor' => '#f47230', 'total' => 210.00],
        ]);

        self::assertStringContainsString('fill:var(--c-agua, #00b894)', $svg);
        self::assertStringContainsString('fill:var(--c-laranja, #f47230)', $svg);
        self::assertStringContainsString('Mercado', $svg);
        self::assertStringContainsString('R$ 450,80', $svg);
    }

    /** Acima de sete classes a leitura por cor deixa de funcionar. */
    public function testAgrupaOExcedenteEmOutras(): void
    {
        $svg = Grafico::porCategoria($this->categorias(10));

        self::assertStringContainsString('Outras (3)', $svg);
        // 10, 20 e 30 são as três menores
        self::assertStringContainsString('R$ 60,00', $svg);
        self::assertStringContainsString('fill:var(--c-neutra, ' . Paleta::NEUTRA . ')', $svg);
    }

    public function testNaoAgrupaQuandoCabeTudo(): void
    {
        self::assertStringNotContainsString('Outras', Grafico::porCategoria($this->categorias(7)));
    }

    /** Um tracinho de 1px no lugar de zero se lê como "gastou pouco". */
    public function testMesZeradoNaoDesenhaBarra(): void
    {
        $svg = Grafico::evolucao([
            ['mes' => '2026-11', 'renda' => 0.0, 'gastos' => 0.0],
            ['mes' => '2026-12', 'renda' => 1000.0, 'gastos' => 400.0],
        ]);

        // só o mês com valor desenha: duas barras, não quatro
        self::assertSame(2, substr_count($svg, '<path'));
        self::assertStringContainsString('nov', $svg);
    }

    public function testCadaBarraTemTooltip(): void
    {
        $svg = Grafico::porCategoria([['nome' => 'Mercado', 'cor' => '#00b894', 'total' => 100.0]]);

        self::assertStringContainsString('<title>Mercado: R$ 100,00 (100.0% do mês)</title>', $svg);
    }

    public function testNomeDeCategoriaNaoInjetaMarcacao(): void
    {
        $svg = Grafico::porCategoria([
            ['nome' => '</text><script>alert(1)</script>', 'cor' => '#257de0', 'total' => 10.0],
        ]);

        self::assertStringNotContainsString('<script>', $svg);
        self::assertStringContainsString('&lt;script&gt;', $svg);
    }

    /** O eixo não pode misturar "1.2k" com "823": é a mesma grandeza. */
    public function testEixoUsaUmaNotacaoSo(): void
    {
        $svg = Grafico::evolucao([['mes' => '2026-12', 'renda' => 0.0, 'gastos' => 1234.56]]);

        self::assertStringContainsString('>1,2k<', $svg);
        self::assertStringNotContainsString('>823<', $svg);

        $pequeno = Grafico::evolucao([['mes' => '2026-12', 'renda' => 0.0, 'gastos' => 90.0]]);
        self::assertStringContainsString('>90<', $pequeno);
        self::assertStringNotContainsString('k<', $pequeno);
    }

    public function testSerieVaziaNaEvolucao(): void
    {
        self::assertStringContainsString('grafico-vazio', Grafico::evolucao([]));
    }

    /**
     * Conta nova tem meses na série, todos zerados. Antes isso caía num
     * fallback de escala 0..1 e desenhava um eixo "1, 1, 0, 0" — rótulos de
     * uma grandeza que não existe. Série só de zeros é estado vazio.
     */
    public function testSerieSoDeZerosNaoDesenhaEixo(): void
    {
        $svg = Grafico::evolucao([
            ['mes' => '2026-11', 'renda' => 0.0, 'gastos' => 0.0],
            ['mes' => '2026-12', 'renda' => 0.0, 'gastos' => 0.0],
        ]);

        self::assertStringContainsString('grafico-vazio', $svg);
        self::assertStringNotContainsString('<svg', $svg);
        self::assertStringNotContainsString('>1<', $svg);
    }
}

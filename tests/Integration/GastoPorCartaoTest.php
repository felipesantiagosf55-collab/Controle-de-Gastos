<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoLancamentoRepository;
use App\Repositories\PdoRendaRepository;
use App\Services\RelatorioService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Quanto foi gasto em cada cartão no mês.
 *
 * Precisa do banco porque o agrupamento é SQL e a parte delicada é o LEFT
 * JOIN: o que não tem cartão não pode sumir da conta.
 */
final class GastoPorCartaoTest extends TestCase
{
    private PDO $pdo;
    private RelatorioService $relatorios;

    private const MES = '2026-12';
    private const CATEGORIA = 10;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;

        $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (1, 'U1', 'u1@local.test', 'x')");
        $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (2, 'U2', 'u2@local.test', 'x')");
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor)
                    VALUES (10, 1, 'Mercado', 'variavel', '#00b894')");
        $pdo->exec("INSERT INTO cartoes (id, usuario_id, nome, dia_fechamento, dia_vencimento)
                    VALUES (1, 1, 'Nubank', 14, 20), (2, 1, 'Mercado Pago', 5, 12)");

        $this->relatorios = new RelatorioService(
            new PdoLancamentoRepository($pdo),
            new PdoRendaRepository($pdo)
        );
    }

    private function gasto(float $valor, ?int $cartao, string $competencia = self::MES, int $dono = 1): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, categoria_id, cartao_id, descricao, valor, tipo, data_competencia)
             VALUES (?, ?, ?, 'Compra', ?, 'gasto', ?)"
        );
        $statement->execute([$dono, self::CATEGORIA, $cartao, $valor, $competencia . '-01']);
    }

    public function testSomaCadaCartaoEOrdenaDoMaior(): void
    {
        $this->gasto(100.00, 1);
        $this->gasto(50.00, 1);
        $this->gasto(400.00, 2);

        $faixas = $this->relatorios->gastoPorCartao(1, self::MES);

        self::assertSame(
            [['nome' => 'Mercado Pago', 'total' => 400.0], ['nome' => 'Nubank', 'total' => 150.0]],
            $faixas
        );
    }

    /**
     * O que foi digitado à mão aparece como faixa sem nome.
     *
     * É o ponto da divisão somar o total do mês: faltando as linhas sem cartão,
     * a pessoa procuraria na tela um dinheiro que o bloco escondeu.
     */
    public function testOQueNaoEhDeCartaoEntraComoFaixaSemNome(): void
    {
        $this->gasto(300.00, 1);
        $this->gasto(200.00, null);

        $faixas = $this->relatorios->gastoPorCartao(1, self::MES);

        self::assertCount(2, $faixas);
        self::assertSame(['Nubank', null], array_column($faixas, 'nome'));
        self::assertSame(500.0, array_sum(array_column($faixas, 'total')));
    }

    /** Sem cartão nenhum no mês, o bloco não aparece. */
    public function testMesSoComGastoDigitadoNaoRendeBloco(): void
    {
        $this->gasto(90.00, null);
        $this->gasto(10.00, null);

        self::assertSame([], $this->relatorios->gastoPorCartao(1, self::MES));
    }

    public function testMesVazioNaoRendeBloco(): void
    {
        self::assertSame([], $this->relatorios->gastoPorCartao(1, self::MES));
    }

    /**
     * Gasto de um cartão apagado vira faixa sem nome, e não some.
     *
     * A chave estrangeira é SET NULL, então o lançamento continua e perde só o
     * vínculo. Se um dia virar CASCADE, este teste cai junto com o dinheiro.
     */
    public function testCartaoApagadoViraFaixaSemNome(): void
    {
        $this->gasto(70.00, 1);
        $this->gasto(30.00, 2);

        $this->pdo->exec('DELETE FROM cartoes WHERE id = 1');

        $faixas = $this->relatorios->gastoPorCartao(1, self::MES);

        // 70 contra 30: a faixa sem nome é a MAIOR e mesmo assim vai por
        // último, que é a regra de ordenação do bloco.
        self::assertSame(['Mercado Pago', null], array_column($faixas, 'nome'));
        self::assertSame([30.0, 70.0], array_column($faixas, 'total'));
        self::assertSame(100.0, array_sum(array_column($faixas, 'total')));
    }

    /** O resto vai por último mesmo sendo o maior — sem cartão apagado no meio. */
    public function testOSemCartaoVaiPorUltimoAindaQueSejaOMaior(): void
    {
        $this->gasto(1000.00, null);
        $this->gasto(5.00, 1);

        $faixas = $this->relatorios->gastoPorCartao(1, self::MES);

        self::assertSame(['Nubank', null], array_column($faixas, 'nome'));
    }

    /**
     * O mês que conta é o de competência, não o da compra.
     *
     * É a razão de o recurso existir: a fatura do Mercado Pago é de compras de
     * novembro e aparece em dezembro, porque é o salário de dezembro que paga.
     */
    public function testContaPelaCompetenciaENaoPelaDataDaCompra(): void
    {
        $this->pdo->exec(
            "INSERT INTO lancamentos
                 (usuario_id, categoria_id, cartao_id, descricao, valor, tipo, data_competencia, data_compra)
             VALUES (1, 10, 2, 'Compra de novembro', 120.00, 'gasto', '2026-12-01', '2026-11-18')"
        );

        self::assertSame(
            [['nome' => 'Mercado Pago', 'total' => 120.0]],
            $this->relatorios->gastoPorCartao(1, '2026-12')
        );
        self::assertSame([], $this->relatorios->gastoPorCartao(1, '2026-11'));
    }

    public function testNaoMisturaMeses(): void
    {
        $this->gasto(10.00, 1, '2026-11');
        $this->gasto(20.00, 1, self::MES);

        self::assertSame(
            [['nome' => 'Nubank', 'total' => 20.0]],
            $this->relatorios->gastoPorCartao(1, self::MES)
        );
    }

    /** Receita não é gasto, e não pode entrar na divisão. */
    public function testReceitaFicaDeFora(): void
    {
        $this->gasto(80.00, 1);
        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (1, 10, 'Salário extra', 900.00, 'receita', '2026-12-01')"
        );

        self::assertSame(
            [['nome' => 'Nubank', 'total' => 80.0]],
            $this->relatorios->gastoPorCartao(1, self::MES)
        );
    }

    public function testNaoVeOCartaoDeOutraConta(): void
    {
        $this->pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor)
                          VALUES (20, 2, 'Dele', 'variavel', '#f47230')");
        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (2, 20, 'Compra dele', 999.00, 'gasto', '2026-12-01')"
        );
        $this->gasto(40.00, 1);

        self::assertSame(
            [['nome' => 'Nubank', 'total' => 40.0]],
            $this->relatorios->gastoPorCartao(1, self::MES)
        );
    }
}

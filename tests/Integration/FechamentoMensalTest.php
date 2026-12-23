<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Services\FechamentoMensalService;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class FechamentoMensalTest extends TestCase
{
    /** Consulta de um valor só. prepare+execute em vez de query(): este nunca devolve false. */
    private function escalar(string $sql): string
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return (string) $statement->fetchColumn();
    }

    private PDO $pdo;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;
    }

    /** @return array{usuario: int, fixa: int, variavel: int} */
    private function semear(): array
    {
        $this->pdo->exec(
            "INSERT INTO usuarios (id, nome, email, senha) VALUES (1, 'Teste', 't@local.test', 'x')"
        );
        $this->pdo->exec(
            "INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES
                (1, 1, 'Moradia', 'fixo', '#257de0'),
                (2, 1, 'Mercado', 'variavel', '#00b894')"
        );

        return ['usuario' => 1, 'fixa' => 1, 'variavel' => 2];
    }

    private function mesAtras(int $meses): string
    {
        return (new DateTimeImmutable('first day of this month'))
            ->modify("-{$meses} months")->format('Y-m');
    }

    /**
     * Os totais gravados têm que ser exatos. Somar em PHP daria
     * 0.37000000000000005 para 0.10+0.20+0.07 — por isso a conta é toda feita
     * em SQL, em DECIMAL, antes de qualquer valor virar float.
     */
    public function testTotaisGravadosSaoExatos(): void
    {
        $ids = $this->semear();
        $mes = $this->mesAtras(1);

        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia) VALUES
                (1, 2, 'a', 0.10, 'gasto', '{$mes}-05'),
                (1, 2, 'b', 0.20, 'gasto', '{$mes}-06'),
                (1, 2, 'c', 0.07, 'gasto', '{$mes}-07'),
                (1, 1, 'd', 0.07, 'gasto', '{$mes}-08'),
                (1, 1, 'e', 0.07, 'gasto', '{$mes}-09')"
        );
        $this->pdo->exec("INSERT INTO rendas (usuario_id, valor, vigente_desde) VALUES (1, 1.00, '{$mes}-01')");

        (new FechamentoMensalService($this->pdo))->executar($ids['usuario']);

        $linha = $this->historico($mes);

        self::assertSame('0.14', $linha['total_gastos_fixos']);
        self::assertSame('0.37', $linha['total_gastos_variaveis']);
        self::assertSame('0.51', $linha['total_gastos']);
        self::assertSame('0.49', $linha['saldo']);
        self::assertSame('positivo', $linha['status']);
    }

    public function testSaldoNegativoEMarcadoComoTal(): void
    {
        $this->semear();
        $mes = $this->mesAtras(1);

        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (1, 2, 'caro', 500.00, 'gasto', '{$mes}-10')"
        );
        $this->pdo->exec("INSERT INTO rendas (usuario_id, valor, vigente_desde) VALUES (1, 100.00, '{$mes}-01')");

        (new FechamentoMensalService($this->pdo))->executar(1);

        $linha = $this->historico($mes);
        self::assertSame('-400.00', $linha['saldo']);
        self::assertSame('negativo', $linha['status']);
    }

    /** Rodar de novo não pode duplicar nem recalcular um mês já fechado. */
    public function testFecharDuasVezesNaoDuplica(): void
    {
        $this->semear();
        $mes = $this->mesAtras(1);
        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (1, 2, 'a', 10.00, 'gasto', '{$mes}-05')"
        );

        $servico = new FechamentoMensalService($this->pdo);
        $servico->executar(1);

        // um lançamento a mais DEPOIS do fechamento não reabre o mês
        $this->pdo->exec(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (1, 2, 'b', 999.00, 'gasto', '{$mes}-06')"
        );
        (new FechamentoMensalService($this->pdo))->executar(1);

        $contagem = $this->escalar("SELECT COUNT(*) FROM historico_mensal WHERE usuario_id = 1 AND mes_referencia = '{$mes}'");

        self::assertSame(1, (int) $contagem);
        self::assertSame('10.00', $this->historico($mes)['total_gastos']);
    }

    /**
     * Uma despesa fixa criada há três meses tem que gerar lançamento em TODOS
     * os meses desde então, não só no corrente. A versão anterior só olhava o
     * mês atual, e os meses pulados fechavam com fixos = 0,00 para sempre.
     */
    public function testMesesPuladosRecebemOsLancamentosFixos(): void
    {
        $this->semear();
        $tresMesesAtras = (new DateTimeImmutable('first day of this month'))->modify('-3 months');

        $this->pdo->exec(
            "INSERT INTO despesas_fixas (id, usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo, criado_em)
             VALUES (1, 1, 1, 'Aluguel', 1500.00, 10, 1, '{$tresMesesAtras->format('Y-m-d')} 00:00:00')"
        );
        $this->pdo->exec(
            "INSERT INTO rendas (usuario_id, valor, vigente_desde) VALUES (1, 5000.00, '{$tresMesesAtras->format('Y-m-d')}')"
        );

        (new FechamentoMensalService($this->pdo))->executar(1);

        $gerados = $this->escalar('SELECT COUNT(*) FROM lancamentos WHERE despesa_fixa_id = 1');
        self::assertSame(4, (int) $gerados, 'três meses passados mais o corrente');

        foreach ([3, 2, 1] as $atras) {
            $linha = $this->historico($this->mesAtras($atras));
            self::assertSame('1500.00', $linha['total_gastos_fixos'], "mês -{$atras} fechou com os fixos");
            self::assertSame('3500.00', $linha['saldo']);
        }

        self::assertNull(
            $this->historico((new DateTimeImmutable())->format('Y-m')),
            'o mês corrente continua aberto'
        );
    }

    /** @return array<string, string>|null */
    private function historico(string $mes): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM historico_mensal WHERE usuario_id = 1 AND mes_referencia = ?'
        );
        $statement->execute([$mes]);

        return $statement->fetch() ?: null;
    }
}

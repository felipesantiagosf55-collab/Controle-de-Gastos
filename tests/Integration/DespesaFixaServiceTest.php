<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoDespesaFixaRepository;
use App\Repositories\PdoLancamentoRepository;
use App\Services\DespesaFixaService;
use App\Services\FechamentoMensalService;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

final class DespesaFixaServiceTest extends TestCase
{
    /** Consulta de um valor só. prepare+execute em vez de query(): este nunca devolve false. */
    private function escalar(string $sql): string
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return (string) $statement->fetchColumn();
    }

    /** @return array<string, mixed> */
    private function umaLinha(string $sql): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute();

        return $statement->fetch() ?: [];
    }

    private PDO $pdo;
    private DespesaFixaService $servico;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;
        $this->servico = new DespesaFixaService(
            $pdo,
            new PdoDespesaFixaRepository($pdo),
            new PdoLancamentoRepository($pdo)
        );

        $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (1, 'T', 't@local.test', 'x')");
        $pdo->exec(
            "INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES
                (1, 1, 'Moradia', 'fixo', '#257de0'),
                (2, 1, 'Contas', 'fixo', '#6a4ce2'),
                (3, 1, 'Mercado', 'variavel', '#00b894')"
        );
    }

    private function contarLancamentos(int $despesaId): int
    {
        $s = $this->pdo->prepare('SELECT COUNT(*) FROM lancamentos WHERE despesa_fixa_id = ?');
        $s->execute([$despesaId]);

        return (int) $s->fetchColumn();
    }

    public function testCriarSoAceitaCategoriaFixaDoProprioUsuario(): void
    {
        self::assertTrue($this->servico->salvar(1, null, 1, 'Aluguel', 1500.00, 10, true));
        self::assertFalse(
            $this->servico->salvar(1, null, 3, 'Errada', 10.00, 5, true),
            'categoria variável não serve para despesa fixa'
        );
        self::assertFalse(
            $this->servico->salvar(2, null, 1, 'Alheia', 10.00, 5, true),
            'categoria de outro usuário não serve'
        );
    }

    /**
     * Renomear não pode duplicar o lançamento do mês.
     *
     * O vínculo é por `despesa_fixa_id`. Quando era por
     * usuario_id + categoria_id + descricao, renomear fazia o sistema não
     * reconhecer mais o lançamento antigo e gerar um segundo.
     */
    public function testRenomearSincronizaSemDuplicar(): void
    {
        $this->servico->salvar(1, null, 1, 'Aluguel', 1500.00, 10, true);
        (new FechamentoMensalService($this->pdo))->executar(1);

        self::assertSame(1, $this->contarLancamentos(1));

        $this->servico->salvar(1, 1, 1, 'Aluguel e condomínio', 1950.00, 10, true);

        self::assertSame(1, $this->contarLancamentos(1), 'continua sendo um só');

        $lancamento = $this->umaLinha('SELECT descricao, valor FROM lancamentos WHERE despesa_fixa_id = 1');
        self::assertSame('Aluguel e condomínio', $lancamento['descricao']);
        self::assertSame('1950.00', $lancamento['valor']);
    }

    /** Duas despesas de mesmo nome não podem se atropelar. */
    public function testDuasDespesasDeMesmoNomeSaoIndependentes(): void
    {
        $this->servico->salvar(1, null, 1, 'Internet', 100.00, 5, true);
        $this->servico->salvar(1, null, 2, 'Internet', 200.00, 5, true);
        (new FechamentoMensalService($this->pdo))->executar(1);

        $this->servico->salvar(1, 1, 1, 'Internet fibra', 111.00, 5, true);

        $segunda = $this->umaLinha('SELECT descricao, valor FROM lancamentos WHERE despesa_fixa_id = 2');

        self::assertSame('Internet', $segunda['descricao'], 'a outra ficou intacta');
        self::assertSame('200.00', $segunda['valor']);
    }

    /**
     * Excluir limpa os meses abertos e preserva os fechados: a FK é
     * ON DELETE SET NULL, então o histórico continua batendo.
     */
    public function testExcluirPreservaOsMesesJaFechados(): void
    {
        $doisMesesAtras = (new DateTimeImmutable('first day of this month'))->modify('-2 months');
        $this->pdo->exec(
            "INSERT INTO despesas_fixas (id, usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo, criado_em)
             VALUES (1, 1, 1, 'Aluguel', 1500.00, 10, 1, '{$doisMesesAtras->format('Y-m-d')} 00:00:00')"
        );
        (new FechamentoMensalService($this->pdo))->executar(1);

        self::assertSame(3, $this->contarLancamentos(1), 'dois meses fechados mais o corrente');

        $this->servico->excluir(1, 1);

        $sobraram = (int) $this->escalar("SELECT COUNT(*) FROM lancamentos WHERE usuario_id = 1 AND descricao = 'Aluguel'");
        self::assertSame(2, $sobraram, 'os dois de meses fechados ficam');

        $semVinculo = (int) $this->escalar('SELECT COUNT(*) FROM lancamentos WHERE usuario_id = 1 AND despesa_fixa_id IS NULL');
        self::assertSame(2, $semVinculo, 'perderam o vínculo, não o valor');

        self::assertSame(
            0,
            (int) $this->escalar('SELECT COUNT(*) FROM despesas_fixas')
        );
    }
}

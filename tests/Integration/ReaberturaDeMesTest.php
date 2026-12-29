<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;
use App\Services\FechamentoMensalService;
use App\Services\ImportacaoService;
use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Reabrir um mês que já fechou.
 *
 * O perigo todo está num ponto: o fechamento automático roda em TODA
 * requisição e fecha qualquer mês vencido sem registro. Uma reabertura que ele
 * desfizesse na página seguinte não seria reabertura nenhuma — e é por isso
 * que o mês reaberto guarda a linha no histórico, com uma marca, em vez de
 * perdê-la.
 *
 * Os meses são calculados a partir de hoje, e não escritos à mão: "mês
 * vencido" é uma relação com o mês corrente, e data fixa num teste assim
 * apodrece sozinha na virada do ano.
 */
final class ReaberturaDeMesTest extends TestCase
{
    private PDO $pdo;
    private PdoHistoricoRepository $historico;
    private FechamentoMensalService $fechamento;

    private const CATEGORIA = 10;

    /** Mês já vencido, que o fechamento automático fecha sozinho. */
    private static function mesPassado(int $quantos = 1): string
    {
        return (new DateTimeImmutable('first day of this month'))
            ->modify("-{$quantos} month")->format('Y-m');
    }

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;

        foreach ([1, 2] as $id) {
            $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES ({$id}, 'U{$id}', 'u{$id}@local.test', 'x')");
        }
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (10, 1, 'Mercado', 'variavel', '#00b894')");
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (11, 1, 'Aluguel', 'fixo', '#257de0')");

        $this->historico = new PdoHistoricoRepository($pdo);
        $this->fechamento = new FechamentoMensalService($pdo);
    }

    private function fechar(string $mes, float $gastos = 0.0): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO historico_mensal
                (usuario_id, mes_referencia, total_gastos_fixos, total_gastos_variaveis,
                 total_gastos, renda_no_mes, saldo, status)
             VALUES (1, ?, 0, ?, ?, 3000, ?, 'positivo')"
        );
        $statement->execute([$mes, $gastos, $gastos, 3000 - $gastos]);
    }

    private function gasto(string $data, float $valor = 100.0): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (1, 10, 'Compra', ?, 'gasto', ?)"
        );
        $statement->execute([$valor, $data]);
    }

    public function testMesFechadoNaoAceitaENaoReabertoAceita(): void
    {
        $mes = self::mesPassado();
        $this->fechar($mes);

        self::assertTrue($this->historico->mesEstaFechado(1, $mes));
        self::assertTrue($this->historico->reabrir(1, $mes));
        self::assertFalse($this->historico->mesEstaFechado(1, $mes), 'reaberto aceita alteração');
    }

    /**
     * O teste que justifica o desenho inteiro.
     *
     * Reabrir e deixar o fechamento automático rodar — o que acontece na
     * requisição seguinte, sempre — não pode trancar o mês de novo.
     */
    public function testOFechamentoAutomaticoNaoDesfazAReabertura(): void
    {
        $mes = self::mesPassado();
        $this->gasto($mes . '-10');
        $this->fechar($mes);
        $this->historico->reabrir(1, $mes);

        // Serviço novo: o de verdade roda uma vez por requisição.
        (new FechamentoMensalService($this->pdo))->executar(1);

        self::assertFalse(
            $this->historico->mesEstaFechado(1, $mes),
            'o fechamento automático trancou de novo o mês que alguém reabriu'
        );
    }

    /** Fechar de novo recalcula: o que entrou durante a reabertura conta. */
    public function testFecharDeNovoRefazAContaComOQueEntrouDepois(): void
    {
        $mes = self::mesPassado();
        $this->gasto($mes . '-10', 100.0);
        $this->fechar($mes, 100.0);
        $this->historico->reabrir(1, $mes);

        // A fatura que chegou atrasada.
        $this->gasto($mes . '-20', 250.0);
        $this->fechamento->refecharMes(1, $mes);

        $linha = $this->pdo->query(
            "SELECT total_gastos, saldo, reaberto_em FROM historico_mensal WHERE mes_referencia = '{$mes}'"
        );
        self::assertNotFalse($linha);
        $dados = $linha->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($dados);

        self::assertSame('350.00', $dados['total_gastos'], 'somou os dois');
        self::assertNull($dados['reaberto_em'], 'voltou a estar fechado');
        self::assertTrue($this->historico->mesEstaFechado(1, $mes));
    }

    public function testReabrirUmMesQueNaoEstaFechadoNaoFazNada(): void
    {
        self::assertFalse($this->historico->reabrir(1, self::mesPassado()));
    }

    public function testNaoDaParaReabrirOMesDeOutraConta(): void
    {
        $mes = self::mesPassado();
        $this->fechar($mes);

        self::assertFalse($this->historico->reabrir(2, $mes), 'o mês não é dessa conta');
        self::assertTrue($this->historico->mesEstaFechado(1, $mes), 'e continua fechado para o dono');
    }

    /** Reaberto não é fechado: as despesas fixas que faltarem são geradas. */
    public function testMesReabertoRecebeDespesaFixaQueFaltava(): void
    {
        $mes = self::mesPassado();
        $this->fechar($mes);
        $this->historico->reabrir(1, $mes);

        $this->pdo->exec(
            "INSERT INTO despesas_fixas (id, usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo, criado_em)
             VALUES (1, 1, 11, 'Aluguel', 1200.00, 5, 1, '2020-01-01 00:00:00')"
        );
        (new FechamentoMensalService($this->pdo))->executar(1);

        $consulta = $this->pdo->prepare(
            'SELECT COUNT(*) FROM lancamentos WHERE despesa_fixa_id = 1 AND data_competencia LIKE ?'
        );
        $consulta->execute([$mes . '%']);

        self::assertSame(1, (int) $consulta->fetchColumn(), 'o mês reaberto está aberto para o fixo também');
    }

    /** O fluxo inteiro: fatura atrasada entra no mês que a paga. */
    public function testOCaminhoCompletoDaFaturaAtrasada(): void
    {
        $mes = self::mesPassado();
        $this->fechar($mes);

        $importacao = new ImportacaoService(
            $this->pdo,
            new PdoLancamentoRepository($this->pdo),
            $this->historico
        );
        $linha = ['data' => date('Y-m-03'), 'descricao' => 'Mercado', 'valor' => 98.10, 'credito' => false];

        // Fechado: recusa, e com UMA mensagem só — não uma por linha.
        $recusa = $importacao->confirmar(1, [$linha], [0 => self::CATEGORIA], $mes);
        self::assertSame(0, $recusa['gravados']);
        self::assertCount(1, $recusa['recusados']);
        self::assertStringContainsString('reabra', $recusa['recusados'][0]);

        // Reaberto: entra, com a compra de hoje contando no mês passado.
        $this->historico->reabrir(1, $mes);
        $entrou = $importacao->confirmar(1, [$linha], [0 => self::CATEGORIA], $mes);
        self::assertSame(1, $entrou['gravados']);

        $this->fechamento->refecharMes(1, $mes);

        $consulta = $this->pdo->prepare('SELECT total_gastos FROM historico_mensal WHERE mes_referencia = ?');
        $consulta->execute([$mes]);
        self::assertSame('98.10', $consulta->fetchColumn(), 'a fatura entrou no mês que a paga');
    }

    /** Uma fatura grande recusada não vira uma enxurrada de avisos. */
    public function testMesFechadoRecusaComUmaMensagemSoSejaQualForOTamanho(): void
    {
        $mes = self::mesPassado();
        $this->fechar($mes);

        $importacao = new ImportacaoService(
            $this->pdo,
            new PdoLancamentoRepository($this->pdo),
            $this->historico
        );

        $linhas = [];
        $escolhas = [];
        for ($i = 0; $i < 50; $i++) {
            $linhas[] = ['data' => date('Y-m-03'), 'descricao' => 'Compra ' . $i, 'valor' => 10.0, 'credito' => false];
            $escolhas[$i] = self::CATEGORIA;
        }

        $resultado = $importacao->confirmar(1, $linhas, $escolhas, $mes);

        self::assertCount(1, $resultado['recusados'], '50 linhas, 1 aviso');
    }

    /**
     * O fechamento automático não mexe no retrato de um mês que já tem linha.
     *
     * Este teste existe por causa de uma descoberta desconfortável: a trava
     * explícita do serviço (a lista de meses reabertos) podia ser removida sem
     * quebrar nenhum teste, porque quem segurava a reabertura de verdade era o
     * INSERT IGNORE batendo no UNIQUE. Dois mecanismos, um deles acidental.
     *
     * Então é esse que fica preso aqui. Trocar o INSERT IGNORE por um upsert
     * — melhoria plausível, para "recalcular ao fechar" — faz este teste
     * falhar, e aí quem mexer vai olhar para a trava explícita antes de
     * destrancar sem querer o mês de alguém.
     */
    public function testOFechamentoAutomaticoNaoSobrescreveRetratoQueJaExiste(): void
    {
        $mes = self::mesPassado();
        $this->gasto($mes . '-10', 100.0);

        // Retrato com um número que a conta real NÃO daria.
        $this->fechar($mes, 999.0);
        (new FechamentoMensalService($this->pdo))->executar(1);

        $consulta = $this->pdo->prepare('SELECT total_gastos FROM historico_mensal WHERE mes_referencia = ?');
        $consulta->execute([$mes]);

        self::assertSame(
            '999.00',
            $consulta->fetchColumn(),
            'mês fechado é retrato da época: o automático não pode recalculá-lo por conta própria'
        );
    }
}

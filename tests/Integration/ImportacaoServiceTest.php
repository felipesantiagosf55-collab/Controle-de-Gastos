<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoHistoricoRepository;
use App\Repositories\PdoLancamentoRepository;
use App\Services\ImportacaoService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A importação precisa do banco porque tudo que ela decide é sobre o que já
 * está lá: se a linha é repetida, se o mês foi fechado, se a categoria é do
 * dono. Dublê em memória não mostraria nenhuma dessas.
 */
final class ImportacaoServiceTest extends TestCase
{
    private PDO $pdo;
    private ImportacaoService $importacao;

    private const MINHA_CATEGORIA = 10;
    private const CATEGORIA_FIXA = 11;
    private const CATEGORIA_ALHEIA = 20;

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
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (20, 2, 'Dele', 'variavel', '#f47230')");

        $this->importacao = new ImportacaoService(
            $pdo,
            new PdoLancamentoRepository($pdo),
            new PdoHistoricoRepository($pdo)
        );
    }

    /** @return array{data: string, descricao: string, valor: float, credito: bool} */
    private function linha(string $data, string $descricao, float $valor, bool $credito = false): array
    {
        return ['data' => $data, 'descricao' => $descricao, 'valor' => $valor, 'credito' => $credito];
    }

    private function contarGastos(int $usuarioId = 1): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM lancamentos WHERE usuario_id = ?');
        $statement->execute([$usuarioId]);

        return (int) $statement->fetchColumn();
    }

    public function testLinhaInediaEhMarcadaComoNova(): void
    {
        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)]);

        self::assertSame(ImportacaoService::NOVA, $analisadas[0]['situacao']);
    }

    /** Reenviar o mesmo arquivo não pode dobrar os gastos. */
    public function testLinhaQueJaExisteEhMarcadaComoDuplicada(): void
    {
        $linhas = [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA]);
        $segunda = $this->importacao->analisar(1, $linhas);

        self::assertSame(ImportacaoService::DUPLICADA, $segunda[0]['situacao']);
        self::assertSame(1, $this->contarGastos(), 'a primeira importação gravou uma só');
    }

    public function testDuplicataOlhaSoOsLancamentosDoProprioDono(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
                          VALUES (2, 20, 'Posto Wenceslau', 50.08, 'gasto', '2026-12-22')");

        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)]);

        self::assertSame(ImportacaoService::NOVA, $analisadas[0]['situacao'], 'o gasto do vizinho não é meu duplicado');
    }

    /** Valor acima de mil: a chave de comparação não pode usar separador de milhar. */
    public function testDuplicataFuncionaComValorNaCasaDosMilhares(): void
    {
        $linhas = [$this->linha('2026-12-22', 'Notebook', 1008.23)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA]);

        self::assertSame(ImportacaoService::DUPLICADA, $this->importacao->analisar(1, $linhas)[0]['situacao']);
    }

    public function testMesFechadoNaoAceitaImportacao(): void
    {
        $this->pdo->exec("INSERT INTO historico_mensal (usuario_id, mes_referencia, total_gastos, renda_no_mes, saldo, status)
                          VALUES (1, '2026-11', 0, 3000, 3000, 'positivo')");

        $analisadas = $this->importacao->analisar(1, [
            $this->linha('2026-11-15', 'De novembro', 10.0),
            $this->linha('2026-12-15', 'De dezembro', 10.0),
        ]);

        self::assertSame(ImportacaoService::MES_FECHADO, $analisadas[0]['situacao']);
        self::assertSame(ImportacaoService::NOVA, $analisadas[1]['situacao']);
    }

    public function testPagamentoDaFaturaNaoEntraComoGasto(): void
    {
        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-16', 'Pagamento recebido', 340.34, true)]);

        self::assertSame(ImportacaoService::CREDITO, $analisadas[0]['situacao']);
    }

    /** Mesmo marcada no formulário, a linha recusada não é gravada. */
    public function testConfirmarIgnoraLinhaQueNaoEstaApta(): void
    {
        $linhas = [$this->linha('2026-12-16', 'Pagamento recebido', 340.34, true)];

        $resultado = $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA]);

        self::assertSame(0, $resultado['gravados']);
        self::assertSame(0, $this->contarGastos());
        self::assertStringContainsString('pagamento da fatura', $resultado['recusados'][0]);
    }

    public function testGravaSoAsLinhasEscolhidas(): void
    {
        $linhas = [
            $this->linha('2026-12-22', 'Primeira', 10.0),
            $this->linha('2026-12-22', 'Segunda', 20.0),
            $this->linha('2026-12-22', 'Terceira', 30.0),
        ];

        $resultado = $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA, 2 => self::MINHA_CATEGORIA]);

        self::assertSame(2, $resultado['gravados']);
        $consulta = $this->pdo->prepare('SELECT descricao FROM lancamentos ORDER BY descricao');
        $consulta->execute();
        $descricoes = $consulta->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['Primeira', 'Terceira'], $descricoes);
    }

    public function testCategoriaDeOutroDonoNaoGravaNada(): void
    {
        $linhas = [
            $this->linha('2026-12-22', 'Boa', 10.0),
            $this->linha('2026-12-22', 'Com categoria alheia', 20.0),
        ];

        try {
            $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA, 1 => self::CATEGORIA_ALHEIA]);
            self::fail('deveria ter recusado a categoria de outro usuário');
        } catch (\RuntimeException) {
            // esperado
        }

        self::assertSame(0, $this->contarGastos(), 'meia importação é pior que nenhuma');
        self::assertFalse($this->pdo->inTransaction(), 'a transação ficou aberta');
    }

    /** Gasto importado é variável; categoria fixa não serve. */
    public function testCategoriaFixaNaoServeParaImportacao(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->importacao->confirmar(1, [$this->linha('2026-12-22', 'X', 10.0)], [0 => self::CATEGORIA_FIXA]);
    }

    public function testIndiceInexistenteNoFormularioEhIgnorado(): void
    {
        $resultado = $this->importacao->confirmar(1, [$this->linha('2026-12-22', 'Só esta', 10.0)], [
            0 => self::MINHA_CATEGORIA,
            99 => self::MINHA_CATEGORIA,
        ]);

        self::assertSame(1, $resultado['gravados']);
    }

    public function testArquivoSemLinhasNaoQuebra(): void
    {
        self::assertSame([], $this->importacao->analisar(1, []));
    }
}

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

    /** Mês escolhido na tela. Quase todo teste aqui só precisa de um. */
    private const MES = '2026-12';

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

    /**
     * query() devolve false quando a consulta falha, e aí o erro que aparece é
     * "call on false" numa linha qualquer. Falhando aqui, o teste diz QUAL
     * consulta quebrou.
     */
    private function consultar(string $sql): \PDOStatement
    {
        $statement = $this->pdo->query($sql);

        if ($statement === false) {
            self::fail('a consulta falhou: ' . $sql);
        }

        return $statement;
    }

    /** @return array<string, mixed> */
    private function umaLinha(string $sql): array
    {
        $linha = $this->consultar($sql)->fetch(PDO::FETCH_ASSOC);

        if (!is_array($linha)) {
            self::fail('a consulta não devolveu nenhuma linha: ' . $sql);
        }

        return $linha;
    }

    private function contarGastos(int $usuarioId = 1): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM lancamentos WHERE usuario_id = ?');
        $statement->execute([$usuarioId]);

        return (int) $statement->fetchColumn();
    }

    public function testLinhaInediaEhMarcadaComoNova(): void
    {
        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)], self::MES);

        self::assertSame(ImportacaoService::NOVA, $analisadas[0]['situacao']);
    }

    /** Reenviar o mesmo arquivo não pode dobrar os gastos. */
    public function testLinhaQueJaExisteEhMarcadaComoDuplicada(): void
    {
        $linhas = [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA], self::MES);
        $segunda = $this->importacao->analisar(1, $linhas, self::MES);

        self::assertSame(ImportacaoService::DUPLICADA, $segunda[0]['situacao']);
        self::assertSame(1, $this->contarGastos(), 'a primeira importação gravou uma só');
    }

    public function testDuplicataOlhaSoOsLancamentosDoProprioDono(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
                          VALUES (2, 20, 'Posto Wenceslau', 50.08, 'gasto', '2026-12-22')");

        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)], self::MES);

        self::assertSame(ImportacaoService::NOVA, $analisadas[0]['situacao'], 'o gasto do vizinho não é meu duplicado');
    }

    /** Valor acima de mil: a chave de comparação não pode usar separador de milhar. */
    public function testDuplicataFuncionaComValorNaCasaDosMilhares(): void
    {
        $linhas = [$this->linha('2026-12-22', 'Notebook', 1008.23)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA], self::MES);

        self::assertSame(ImportacaoService::DUPLICADA, $this->importacao->analisar(1, $linhas, self::MES)[0]['situacao']);
    }

    /**
     * Quem manda agora é o mês ESCOLHIDO, não a data de cada compra.
     *
     * A versão anterior deste teste afirmava o contrário: a linha de novembro
     * era recusada e a de dezembro passava, no mesmo arquivo. Isso deixou de
     * ser verdade de propósito — a fatura vai inteira para um mês só, então
     * ou ele aceita todas ou nenhuma.
     */
    public function testOMesFechadoQueImportaEhODeCompetencia(): void
    {
        $this->pdo->exec("INSERT INTO historico_mensal (usuario_id, mes_referencia, total_gastos, renda_no_mes, saldo, status)
                          VALUES (1, '2026-11', 0, 3000, 3000, 'positivo')");

        $linhas = [
            $this->linha('2026-11-15', 'De novembro', 10.0),
            $this->linha('2026-12-15', 'De dezembro', 10.0),
        ];

        // Novembro está fechado: recusa as duas, inclusive a compra de dezembro.
        foreach ($this->importacao->analisar(1, $linhas, '2026-11') as $linha) {
            self::assertSame(ImportacaoService::MES_FECHADO, $linha['situacao']);
        }

        // Dezembro está aberto: aceita as duas, inclusive a compra de novembro.
        foreach ($this->importacao->analisar(1, $linhas, '2026-12') as $linha) {
            self::assertSame(ImportacaoService::NOVA, $linha['situacao']);
        }
    }

    public function testPagamentoDaFaturaNaoEntraComoGasto(): void
    {
        $analisadas = $this->importacao->analisar(1, [$this->linha('2026-12-16', 'Pagamento recebido', 340.34, true)], self::MES);

        self::assertSame(ImportacaoService::CREDITO, $analisadas[0]['situacao']);
    }

    /** Mesmo marcada no formulário, a linha recusada não é gravada. */
    public function testConfirmarIgnoraLinhaQueNaoEstaApta(): void
    {
        $linhas = [$this->linha('2026-12-16', 'Pagamento recebido', 340.34, true)];

        $resultado = $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA], self::MES);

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

        $resultado = $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA, 2 => self::MINHA_CATEGORIA], self::MES);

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
            $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA, 1 => self::CATEGORIA_ALHEIA], self::MES);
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

        $this->importacao->confirmar(1, [$this->linha('2026-12-22', 'X', 10.0)], [0 => self::CATEGORIA_FIXA], self::MES);
    }

    public function testIndiceInexistenteNoFormularioEhIgnorado(): void
    {
        $resultado = $this->importacao->confirmar(1, [$this->linha('2026-12-22', 'Só esta', 10.0)], [
            0 => self::MINHA_CATEGORIA,
            99 => self::MINHA_CATEGORIA,
        ], self::MES);

        self::assertSame(1, $resultado['gravados']);
    }

    public function testArquivoSemLinhasNaoQuebra(): void
    {
        self::assertSame([], $this->importacao->analisar(1, [], self::MES));
    }

    /**
     * O caso que motivou tudo isto: fatura que fecha dia 05.
     *
     * Ela traz compras de dezembro E de janeiro, e é paga com o salário de
     * dezembro. Antes, cada compra entrava com a data dela e a mesma fatura
     * caía rachada em dois meses — nenhum dos dois batia com o que saiu do
     * bolso. Agora as duas contam em dezembro, e o dia de cada uma não se
     * perde: fica em data_compra.
     */
    public function testAFaturaInteiraContaNoMesEscolhidoSemPerderODiaDaCompra(): void
    {
        $this->importacao->confirmar(1, [
            $this->linha('2026-12-20', 'Compra de dezembro', 80.0),
            $this->linha('2027-01-03', 'Compra de janeiro', 20.0),
        ], [0 => self::MINHA_CATEGORIA, 1 => self::MINHA_CATEGORIA], '2026-12');

        $linhas = $this->consultar(
            'SELECT descricao, data_competencia, data_compra FROM lancamentos ORDER BY data_compra'
        )->fetchAll(PDO::FETCH_ASSOC);

        self::assertSame('2026-12-01', $linhas[0]['data_competencia']);
        self::assertSame('2026-12-01', $linhas[1]['data_competencia'], 'as duas pesam em dezembro');
        self::assertSame('2026-12-20', $linhas[0]['data_compra']);
        self::assertSame('2027-01-03', $linhas[1]['data_compra'], 'o dia real continua lá');
    }

    /**
     * Dois cafés iguais em dias diferentes são dois gastos, não um repetido.
     *
     * Este é o preço de escolher o mês: toda linha da fatura passa a dividir a
     * mesma competência. Se a chave de duplicata usasse a competência, como
     * usava antes, estas duas viravam a mesma coisa e uma sumia calada.
     */
    public function testComprasIguaisEmDiasDiferentesNaoSaoDuplicata(): void
    {
        $linhas = [
            $this->linha('2026-12-10', 'Café', 7.5),
            $this->linha('2026-12-17', 'Café', 7.5),
        ];

        $resultado = $this->importacao->confirmar(
            1, $linhas, [0 => self::MINHA_CATEGORIA, 1 => self::MINHA_CATEGORIA], self::MES
        );

        self::assertSame(2, $resultado['gravados']);
        self::assertSame(2, $this->contarGastos());
    }

    /** Reenviar o arquivo apontando outro mês ainda é o mesmo gasto. */
    public function testDuplicataEhVistaMesmoTrocandoOMesDeCompetencia(): void
    {
        $linhas = [$this->linha('2026-12-22', 'Posto Wenceslau', 50.08)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA], '2026-12');
        $segunda = $this->importacao->analisar(1, $linhas, '2027-01');

        self::assertSame(ImportacaoService::DUPLICADA, $segunda[0]['situacao']);
    }

    /** O gasto digitado à mão (data_compra NULL) também conta como já lançado. */
    public function testOQueFoiDigitadoAMaoEhReconhecidoPelaImportacao(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
                          VALUES (1, 10, 'Padaria', 12.40, 'gasto', '2026-12-09')");

        $analisadas = $this->importacao->analisar(
            1, [$this->linha('2026-12-09', 'Padaria', 12.40)], self::MES
        );

        self::assertSame(ImportacaoService::DUPLICADA, $analisadas[0]['situacao']);
    }

    /**
     * Corrigir o dia de uma compra importada não pode mudar o mês dela.
     *
     * Senão arrumar um dia mexeria calado no total de dezembro.
     */
    public function testEditarUmaCompraImportadaMexeNoDiaENaoNoMes(): void
    {
        $this->importacao->confirmar(
            1, [$this->linha('2026-12-20', 'Mercado', 80.0)], [0 => self::MINHA_CATEGORIA], '2026-12'
        );

        $id = (int) $this->consultar('SELECT id FROM lancamentos')->fetchColumn();
        (new PdoLancamentoRepository($this->pdo))
            ->atualizarGasto(1, $id, self::MINHA_CATEGORIA, 'Mercado', 80.0, '2026-12-21');

        $linha = $this->umaLinha('SELECT data_competencia, data_compra FROM lancamentos');

        self::assertSame('2026-12-21', $linha['data_compra'], 'o dia corrigido');
        self::assertSame('2026-12-01', $linha['data_competencia'], 'o mês ficou onde estava');
    }

    /** No lançamento comum a data editada é a competência, como sempre foi. */
    public function testEditarUmGastoDigitadoAMaoMudaAData(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (id, usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
                          VALUES (500, 1, 10, 'Padaria', 12.40, 'gasto', '2026-12-09')");

        (new PdoLancamentoRepository($this->pdo))
            ->atualizarGasto(1, 500, self::MINHA_CATEGORIA, 'Padaria', 12.40, '2026-12-11');

        $linha = $this->umaLinha('SELECT data_competencia, data_compra FROM lancamentos');

        self::assertSame('2026-12-11', $linha['data_competencia']);
        self::assertNull($linha['data_compra'], 'não vira linha de fatura por ter sido editada');
    }

    /**
     * O lançamento importado guarda de qual cartão ele veio.
     *
     * Sem isso, "quanto gastei no Mercado Pago em dezembro" não tem resposta:
     * depois de importada, a compra fica indistinguível de uma digitada.
     */
    public function testOCartaoFicaGravadoNoLancamento(): void
    {
        $this->pdo->exec(
            "INSERT INTO cartoes (id, usuario_id, nome, dia_fechamento, dia_vencimento, competencia)
             VALUES (7, 1, 'Mercado Pago', 5, 12, 'mes_anterior')"
        );

        $linhas = [
            $this->linha('2026-12-28', 'Mercado do cartão', 80.00),
            $this->linha('2027-01-04', 'Padaria do cartão', 20.00),
        ];
        $categorias = [0 => self::MINHA_CATEGORIA, 1 => self::MINHA_CATEGORIA];

        $resultado = $this->importacao->confirmar(1, $linhas, $categorias, self::MES, 7);

        self::assertSame(2, $resultado['gravados']);

        $linha = $this->umaLinha(
            "SELECT COUNT(*) AS n, MIN(cartao_id) AS menor, MAX(cartao_id) AS maior
               FROM lancamentos WHERE usuario_id = 1"
        );
        self::assertSame('2', (string) $linha['n']);
        self::assertSame('7', (string) $linha['menor']);
        self::assertSame('7', (string) $linha['maior']);
    }

    /** Lançamento digitado à mão não tem cartão, e isso precisa continuar NULL. */
    public function testImportarSemCartaoDeixaOVinculoVazio(): void
    {
        $linhas = [$this->linha('2026-12-10', 'Sem cartão', 30.00)];

        $this->importacao->confirmar(1, $linhas, [0 => self::MINHA_CATEGORIA], self::MES);

        $linha = $this->umaLinha('SELECT cartao_id FROM lancamentos WHERE usuario_id = 1');
        self::assertNull($linha['cartao_id']);
    }

    /**
     * Apagar o cartão não apaga o que foi gasto nele.
     *
     * A confirmação de excluir cartão promete isso em texto. Com CASCADE na
     * chave estrangeira, a promessa seria mentira e meses de gasto já conferido
     * sumiriam junto — por isso a migração usa SET NULL, e por isso isto é
     * testado contra o banco de verdade, que é quem aplica a regra.
     */
    public function testApagarOCartaoNaoApagaOsGastosDele(): void
    {
        $this->pdo->exec(
            "INSERT INTO cartoes (id, usuario_id, nome, dia_fechamento, dia_vencimento)
             VALUES (8, 1, 'Nubank', 14, 20)"
        );
        $this->importacao->confirmar(
            1,
            [$this->linha('2026-12-10', 'Compra no Nubank', 55.40)],
            [0 => self::MINHA_CATEGORIA],
            self::MES,
            8
        );

        $this->pdo->exec('DELETE FROM cartoes WHERE id = 8');

        $linha = $this->umaLinha('SELECT descricao, valor, cartao_id FROM lancamentos WHERE usuario_id = 1');
        self::assertSame('Compra no Nubank', $linha['descricao']);
        self::assertSame('55.40', (string) $linha['valor']);
        self::assertNull($linha['cartao_id'], 'o vínculo some, o gasto fica');
    }
}

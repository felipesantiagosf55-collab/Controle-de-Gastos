<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoLancamentoRepository;
use App\Services\ExportacaoService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Exportação é, antes de tudo, uma pergunta de escopo: um arquivo que vazasse
 * o lançamento de outro usuário seria pior que não existir. Por isso quase
 * todo teste aqui tem um segundo usuário com dados dentro.
 */
final class ExportacaoServiceTest extends TestCase
{
    private PDO $pdo;
    private ExportacaoService $exportacao;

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
        $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES (20, 2, 'Dele', 'variavel', '#f47230')");

        $this->gasto(1, 10, 'PADARIA DO ZE', 100.00, '2026-12-05');
        $this->gasto(1, 10, 'POSTO SHELL', 50.08, '2025-07-20');
        $this->gasto(2, 20, 'SEGREDO DELE', 999.99, '2026-12-05');

        $this->exportacao = new ExportacaoService(new PdoLancamentoRepository($pdo));
    }

    private function gasto(int $usuario, int $categoria, string $descricao, float $valor, string $data): void
    {
        $this->pdo->prepare(
            "INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia)
             VALUES (?, ?, ?, ?, 'gasto', ?)"
        )->execute([$usuario, $categoria, $descricao, $valor, $data]);
    }

    public function testCsvTrazSoOsLancamentosDoDono(): void
    {
        $arquivo = $this->exportacao->lancamentosEmCsv(1);

        self::assertSame(2, $arquivo['linhas']);
        self::assertStringContainsString('PADARIA DO ZE', $arquivo['conteudo']);
        self::assertStringNotContainsString('SEGREDO DELE', $arquivo['conteudo']);
    }

    public function testCsvFiltraPorAno(): void
    {
        $arquivo = $this->exportacao->lancamentosEmCsv(1, 2025);

        self::assertSame(1, $arquivo['linhas']);
        self::assertStringContainsString('POSTO SHELL', $arquivo['conteudo']);
        self::assertStringNotContainsString('PADARIA DO ZE', $arquivo['conteudo']);
    }

    /** O extrato se lê do começo do período para o fim, ao contrário do painel. */
    public function testCsvSaiEmOrdemCrescenteDeData(): void
    {
        $conteudo = $this->exportacao->lancamentosEmCsv(1)['conteudo'];

        self::assertLessThan(
            strpos($conteudo, 'PADARIA DO ZE'),
            strpos($conteudo, 'POSTO SHELL'),
            'julho de 2025 vem antes de dezembro de 2026'
        );
    }

    public function testCsvTrazONomeDaCategoriaENaoOId(): void
    {
        $conteudo = $this->exportacao->lancamentosEmCsv(1)['conteudo'];

        self::assertStringContainsString('Mercado', $conteudo);
    }

    public function testAnosDisponiveisVemDoMaisNovoParaOMaisVelho(): void
    {
        self::assertSame([2026, 2025], $this->exportacao->anosDisponiveis(1));
    }

    public function testAnosDisponiveisNaoVazamDeOutroDono(): void
    {
        $this->gasto(2, 20, 'ANTIGO DELE', 10.00, '2019-01-01');

        self::assertNotContains(2019, $this->exportacao->anosDisponiveis(1));
    }

    public function testExportarNaoApagaNada(): void
    {
        $this->exportacao->lancamentosEmCsv(1);
        $this->exportacao->lancamentosEmCsv(1);

        $contagem = $this->pdo->prepare('SELECT COUNT(*) FROM lancamentos');
        $contagem->execute();

        self::assertSame(3, (int) $contagem->fetchColumn());
    }

    public function testUsuarioSemLancamentoRecebeArquivoVazioENaoErro(): void
    {
        $this->pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (3, 'U3', 'u3@local.test', 'x')");

        $arquivo = $this->exportacao->lancamentosEmCsv(3);

        self::assertSame(0, $arquivo['linhas']);
        self::assertStringContainsString('Data', $arquivo['conteudo'], 'o cabeçalho continua lá');
        self::assertSame([], $this->exportacao->anosDisponiveis(3));
    }

    /**
     * Descrição vinda de extrato pode começar com "=". Ela atravessa o serviço
     * inteiro, então a defesa precisa valer no arquivo final, não só na classe
     * que monta a célula.
     */
    public function testDescricaoQueViraFormulaSaiNeutralizadaDoServico(): void
    {
        $this->gasto(1, 10, '=HYPERLINK(http://malicioso.test)', 10.00, '2026-12-10');

        $conteudo = $this->exportacao->lancamentosEmCsv(1)['conteudo'];

        self::assertStringContainsString("'=HYPERLINK", $conteudo);
        self::assertStringNotContainsString('";"=HYPERLINK', $conteudo);
    }

    /**
     * O arquivo exportado volta pelo /importar.
     *
     * É uma promessa escrita em comentário no ExportacaoService ("Data",
     * "Descrição" e "Valor" são nomes que o ExtratoCsv reconhece) e que não
     * tinha teste. Acrescentei "Mês de competência" ao cabeçalho, então é
     * exatamente a hora de prender isso: o ExtratoCsv acha coluna pelo nome,
     * mas uma coluna nova no lugar errado ainda assim poderia confundi-lo.
     */
    public function testOArquivoExportadoVoltaPelaImportacao(): void
    {
        $arquivo = $this->exportacao->lancamentosEmCsv(1);
        $lido = \App\Core\ExtratoCsv::ler($arquivo['conteudo']);

        self::assertSame([], $lido['problemas'], 'o próprio arquivo do site não pode dar problema ao voltar');
        self::assertCount($arquivo['linhas'], $lido['linhas']);

        $datas = array_column($lido['linhas'], 'data');
        self::assertContains('2026-12-05', $datas);
        self::assertContains('2025-07-20', $datas);
    }

    /**
     * Numa linha vinda de fatura, "Data" é o dia da compra e a competência vai
     * na coluna ao lado — senão o arquivo teria uma data de janeiro dentro do
     * período de dezembro sem nada explicando por quê.
     */
    public function testAsDuasDatasAparecemSeparadasNoArquivo(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia, data_compra)
                          VALUES (1, 10, 'COMPRA DE JANEIRO', 98.10, 'gasto', '2026-12-01', '2027-01-02')");

        $conteudo = $this->exportacao->lancamentosEmCsv(1)['conteudo'];
        $linhas = array_values(array_filter(
            explode("\n", $conteudo),
            static fn (string $l): bool => str_contains($l, 'COMPRA DE JANEIRO')
        ));

        self::assertCount(1, $linhas);
        self::assertStringContainsString('02/01/2027', $linhas[0], 'o dia da compra');
        self::assertStringContainsString('01/12/2026', $linhas[0], 'o mês em que ela conta');
    }

    public function testOCabecalhoTemAColunaDeCompetencia(): void
    {
        $primeiraLinha = strtok($this->exportacao->lancamentosEmCsv(1)['conteudo'], "\n");

        self::assertIsString($primeiraLinha);
        self::assertStringContainsString('Mês de competência', $primeiraLinha);
    }
}

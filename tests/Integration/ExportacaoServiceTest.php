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
}

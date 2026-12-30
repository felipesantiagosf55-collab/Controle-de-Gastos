<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoLancamentoRepository;
use App\Repositories\PdoUserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * A categoria sugerida sai de uma consulta, não de estado guardado — então o
 * que precisa de teste é quais lançamentos ela considera e quais ignora.
 */
final class UltimaCategoriaUsadaTest extends TestCase
{
    private PDO $pdo;
    private PdoLancamentoRepository $lancamentos;
    private int $userId;
    /** @var array<string, int> */
    private array $categorias = [];

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        $this->pdo = $pdo;
        $this->lancamentos = new PdoLancamentoRepository($pdo);
        $this->userId = (new PdoUserRepository($pdo))
            ->create('Dono', 'dono@teste.local', password_hash('x', PASSWORD_DEFAULT));

        foreach ([['Mercado', 'variavel'], ['Lazer', 'variavel'], ['Aluguel', 'fixo']] as [$nome, $tipo]) {
            $this->pdo->prepare(
                'INSERT INTO categorias (usuario_id, nome, tipo, cor, arquivada) VALUES (?,?,?,?,0)'
            )->execute([$this->userId, $nome, $tipo, '#112233']);
            $this->categorias[$nome] = (int) $this->pdo->lastInsertId();
        }
    }

    private function lancar(string $categoria, ?int $despesaFixaId = null): void
    {
        $this->pdo->prepare(
            'INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia, despesa_fixa_id)
             VALUES (?,?,?,?,\'gasto\',?,?)'
        )->execute([$this->userId, $this->categorias[$categoria], 'x', 10.0, date('Y-m-15'), $despesaFixaId]);
    }

    public function testSemLancamentoNaoSugereNada(): void
    {
        self::assertNull($this->lancamentos->ultimaCategoriaUsada($this->userId));
    }

    public function testSugereAUltimaLancada(): void
    {
        $this->lancar('Mercado');
        $this->lancar('Lazer');

        self::assertSame(
            $this->categorias['Lazer'],
            $this->lancamentos->ultimaCategoriaUsada($this->userId)
        );
    }

    /**
     * O lançamento que a despesa fixa gera não foi escolha de ninguém.
     * Sugerir "Aluguel" só porque o mês virou atrapalharia quem está lançando
     * a compra do mercado.
     */
    public function testIgnoraOQueVeioDeDespesaFixa(): void
    {
        $this->lancar('Mercado');

        $this->pdo->prepare(
            'INSERT INTO despesas_fixas (usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo)
             VALUES (?,?,?,?,?,1)'
        )->execute([$this->userId, $this->categorias['Aluguel'], 'Aluguel', 1000.0, 10]);
        $this->lancar('Aluguel', (int) $this->pdo->lastInsertId());

        self::assertSame(
            $this->categorias['Mercado'],
            $this->lancamentos->ultimaCategoriaUsada($this->userId)
        );
    }

    /** Sugerir uma categoria arquivada daria um <select> com opção que nem está lá. */
    public function testIgnoraCategoriaArquivada(): void
    {
        $this->lancar('Mercado');
        $this->lancar('Lazer');
        $this->pdo->prepare('UPDATE categorias SET arquivada = 1 WHERE id = ?')
            ->execute([$this->categorias['Lazer']]);

        self::assertSame(
            $this->categorias['Mercado'],
            $this->lancamentos->ultimaCategoriaUsada($this->userId)
        );
    }

    public function testNaoVazaEntreContas(): void
    {
        $this->lancar('Mercado');

        $outro = (new PdoUserRepository($this->pdo))
            ->create('Outro', 'outro@teste.local', password_hash('x', PASSWORD_DEFAULT));

        self::assertNull($this->lancamentos->ultimaCategoriaUsada($outro));
    }

    protected function tearDown(): void
    {
        if (!isset($this->pdo)) {
            return;
        }

        BancoDeTeste::limpar($this->pdo);
    }
}

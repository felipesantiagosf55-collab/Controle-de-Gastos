<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\PdoUserRepository;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * A ordem da exclusão precisa do banco de verdade para ser testada.
 *
 * `usuarios` cascateia para as cinco tabelas filhas, mas `lancamentos` e
 * `despesas_fixas` apontam para `categorias` com RESTRICT. Um `DELETE FROM
 * usuarios` direto morre com o erro 1451 — e um dublê em memória jamais
 * mostraria isso. Por isso estes testes falam com o MySQL.
 */
final class ExclusaoDeContaTest extends TestCase
{
    private PDO $pdo;
    private PdoUserRepository $usuarios;

    protected function setUp(): void
    {
        $pdo = BancoDeTeste::conectar();

        if ($pdo === null) {
            self::markTestSkipped('MySQL indisponível; teste de integração pulado.');
        }

        BancoDeTeste::limpar($pdo);
        $this->pdo = $pdo;
        $this->usuarios = new PdoUserRepository($pdo);

        // Duas contas: a que sai e a vizinha, que não pode ser arrastada junto.
        foreach ([1, 2] as $id) {
            $pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES ({$id}, 'U{$id}', 'u{$id}@local.test', 'x')");
            $pdo->exec("INSERT INTO categorias (id, usuario_id, nome, tipo, cor) VALUES ({$id}0, {$id}, 'Cat', 'variavel', '#257de0')");
            $pdo->exec("INSERT INTO despesas_fixas (usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo) VALUES ({$id}, {$id}0, 'Fixa', 100, 5, 1)");
            $pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia) VALUES ({$id}, {$id}0, 'Gasto', 50, 'variavel', '2026-12-01')");
            $pdo->exec("INSERT INTO rendas (usuario_id, valor, vigente_desde) VALUES ({$id}, 3000, '2026-12-01')");
            $pdo->exec("INSERT INTO historico_mensal (usuario_id, mes_referencia, total_gastos, renda_no_mes, saldo, status) VALUES ({$id}, '2026-11-01', 50, 3000, 2950, 'fechado')");
            $pdo->exec("INSERT INTO cartoes (usuario_id, nome, dia_fechamento, dia_vencimento) VALUES ({$id}, 'Cartao', 5, 10)");
        }
    }

    private function contar(string $tabela, int $usuarioId): int
    {
        $coluna = $tabela === 'usuarios' ? 'id' : 'usuario_id';
        $statement = $this->pdo->prepare("SELECT COUNT(*) FROM {$tabela} WHERE {$coluna} = ?");
        $statement->execute([$usuarioId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Fixa o motivo de o método existir: sem a ordem, o banco recusa.
     *
     * Se um dia as FKs virarem tudo CASCADE, este teste falha e avisa que a
     * ordem manual virou desnecessária — em vez de ela ficar ali para sempre
     * sem ninguém saber por quê.
     */
    public function testDeleteDiretoEmUsuariosFalhaPorCausaDasFks(): void
    {
        $this->expectException(PDOException::class);

        $this->pdo->exec('DELETE FROM usuarios WHERE id = 1');
    }

    public function testExcluirContaApagaTudoQueEDela(): void
    {
        $this->usuarios->excluirConta(1);

        foreach (['lancamentos', 'despesas_fixas', 'rendas', 'historico_mensal', 'categorias', 'cartoes', 'usuarios'] as $tabela) {
            self::assertSame(0, $this->contar($tabela, 1), "Sobrou linha em {$tabela}.");
        }
    }

    public function testExcluirContaNaoTocaNasOutras(): void
    {
        $this->usuarios->excluirConta(1);

        foreach (['lancamentos', 'despesas_fixas', 'rendas', 'historico_mensal', 'categorias', 'cartoes', 'usuarios'] as $tabela) {
            self::assertSame(1, $this->contar($tabela, 2), "A conta vizinha perdeu linha em {$tabela}.");
        }
    }

    /** O resumo é o que a tela mostra antes de perguntar: precisa bater. */
    public function testResumoContaOQueVaiSerApagado(): void
    {
        $this->pdo->exec("INSERT INTO lancamentos (usuario_id, categoria_id, descricao, valor, tipo, data_competencia) VALUES (1, 10, 'Outro', 20, 'variavel', '2026-12-02')");

        self::assertSame([
            'lancamentos' => 2,
            'despesas_fixas' => 1,
            'categorias' => 1,
            'meses_fechados' => 1,
            'cartoes' => 1,
        ], $this->usuarios->resumoDosDados(1));
    }

    public function testResumoDeContaVaziaVemZerado(): void
    {
        $this->pdo->exec("INSERT INTO usuarios (id, nome, email, senha) VALUES (3, 'Nova', 'nova@local.test', 'x')");

        self::assertSame([
            'lancamentos' => 0,
            'despesas_fixas' => 0,
            'categorias' => 0,
            'meses_fechados' => 0,
            'cartoes' => 0,
        ], $this->usuarios->resumoDosDados(3));
    }

    /**
     * Meia exclusão é pior que nenhuma: deixaria um login abrindo um app vazio.
     * Aqui a última exclusão é sabotada por uma FK vinda de fora da transação.
     */
    public function testFalhaNoMeioNaoDeixaAContaPelaMetade(): void
    {
        // Uma tabela que aponta para usuarios e que excluirConta() não conhece:
        // ela faz o DELETE final falhar com a transação já em andamento.
        $this->pdo->exec('CREATE TABLE anexos (id INT AUTO_INCREMENT PRIMARY KEY, usuario_id INT UNSIGNED NOT NULL,
            CONSTRAINT fk_anexos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)) ENGINE=InnoDB');
        $this->pdo->exec('INSERT INTO anexos (usuario_id) VALUES (1)');

        try {
            $this->usuarios->excluirConta(1);
            self::fail('A exclusão deveria ter falhado.');
        } catch (PDOException) {
            // esperado
        }

        self::assertFalse($this->pdo->inTransaction(), 'A transação ficou aberta.');
        self::assertSame(1, $this->contar('usuarios', 1), 'A conta sumiu pela metade.');
        self::assertSame(1, $this->contar('lancamentos', 1), 'Os lançamentos foram embora mesmo com a falha.');
        self::assertSame(1, $this->contar('categorias', 1), 'As categorias foram embora mesmo com a falha.');

        $this->pdo->exec('DROP TABLE anexos');
    }
}

<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `despesas_fixas`. */
final class PdoDespesaFixaRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT d.*, c.nome AS categoria
               FROM despesas_fixas d
               JOIN categorias c ON c.id = d.categoria_id
              WHERE d.usuario_id = ?
              ORDER BY d.ativo DESC, d.descricao'
        );
        $statement->execute([$userId]);

        return array_values($statement->fetchAll());
    }

    /** Insere só se a categoria for do usuário e do tipo fixo. */
    public function criar(int $userId, int $categoria, string $descricao, float $valor, int $dia, bool $ativa): bool
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO despesas_fixas (usuario_id, categoria_id, descricao, valor, dia_vencimento, ativo)
             SELECT ?, id, ?, ?, ?, ? FROM categorias WHERE id = ? AND tipo = 'fixo' AND usuario_id = ?"
        );
        $statement->execute([$userId, $descricao, $valor, $dia, $ativa ? 1 : 0, $categoria, $userId]);

        return $statement->rowCount() > 0;
    }

    public function atualizar(int $userId, int $id, int $categoria, string $descricao, float $valor, int $dia, bool $ativa): bool
    {
        $statement = $this->pdo->prepare(
            "UPDATE despesas_fixas d
               JOIN categorias c ON c.id = ? AND c.tipo = 'fixo' AND c.usuario_id = d.usuario_id
                SET d.descricao = ?, d.valor = ?, d.dia_vencimento = ?, d.ativo = ?, d.categoria_id = c.id
              WHERE d.id = ? AND d.usuario_id = ?"
        );
        $statement->execute([$categoria, $descricao, $valor, $dia, $ativa ? 1 : 0, $id, $userId]);

        return $statement->rowCount() > 0;
    }

    public function excluir(int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM despesas_fixas WHERE id = ? AND usuario_id = ?');
        $statement->execute([$id, $userId]);

        return $statement->rowCount() > 0;
    }
}

<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `rendas`. */
final class PdoRendaRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** A renda que vale numa data — a mais recente que já tinha começado. */
    public function vigenteEm(int $userId, ?string $data = null): float
    {
        $data ??= date('Y-m-d');
        $statement = $this->pdo->prepare(
            'SELECT valor FROM rendas
              WHERE usuario_id = ? AND vigente_desde <= ?
              ORDER BY vigente_desde DESC, id DESC LIMIT 1'
        );
        $statement->execute([$userId, $data]);

        return (float) ($statement->fetchColumn() ?: 0);
    }

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, valor, vigente_desde FROM rendas
              WHERE usuario_id = ? ORDER BY vigente_desde DESC, id DESC'
        );
        $statement->execute([$userId]);

        return array_values($statement->fetchAll());
    }

    public function criar(int $userId, float $valor, string $vigenteDesde): void
    {
        $statement = $this->pdo->prepare('INSERT INTO rendas (usuario_id, valor, vigente_desde) VALUES (?, ?, ?)');
        $statement->execute([$userId, $valor, $vigenteDesde]);
    }

    public function atualizar(int $userId, int $id, float $valor, string $vigenteDesde): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE rendas SET valor = ?, vigente_desde = ? WHERE id = ? AND usuario_id = ?'
        );
        $statement->execute([$valor, $vigenteDesde, $id, $userId]);

        return $statement->rowCount() > 0;
    }

    public function excluir(int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM rendas WHERE id = ? AND usuario_id = ?');
        $statement->execute([$id, $userId]);

        return $statement->rowCount() > 0;
    }
}

<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `historico_mensal`. */
final class PdoHistoricoRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM historico_mensal WHERE usuario_id = ? ORDER BY mes_referencia DESC'
        );
        $statement->execute([$userId]);

        return array_values($statement->fetchAll());
    }

    /** Mês fechado é mês que não aceita mais alteração. */
    public function mesEstaFechado(int $userId, string $mes): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM historico_mensal WHERE usuario_id = ? AND mes_referencia = ?'
        );
        $statement->execute([$userId, $mes]);

        return (bool) $statement->fetchColumn();
    }
}

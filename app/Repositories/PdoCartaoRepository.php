<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `cartoes`. Toda consulta é presa ao dono. */
final class PdoCartaoRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId, bool $incluirInativos = true): array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM cartoes
              WHERE usuario_id = ?' . ($incluirInativos ? '' : ' AND ativo = 1') . '
              ORDER BY ativo DESC, nome'
        );
        $statement->execute([$userId]);

        return array_values($statement->fetchAll());
    }

    /** @return array<string, mixed>|null */
    public function porId(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM cartoes WHERE id = ? AND usuario_id = ?');
        $statement->execute([$id, $userId]);
        $cartao = $statement->fetch();

        return $cartao === false ? null : $cartao;
    }

    public function nomeJaUsado(int $userId, string $nome, ?int $ignorarId = null): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM cartoes WHERE usuario_id = ? AND nome = ? AND id <> ? LIMIT 1'
        );
        $statement->execute([$userId, $nome, $ignorarId ?? 0]);

        return $statement->fetchColumn() !== false;
    }

    public function criar(int $userId, string $nome, int $diaFechamento, int $diaVencimento): bool
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO cartoes (usuario_id, nome, dia_fechamento, dia_vencimento) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$userId, $nome, $diaFechamento, $diaVencimento]);

        return $statement->rowCount() > 0;
    }

    public function atualizar(int $userId, int $id, string $nome, int $diaFechamento, int $diaVencimento): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE cartoes SET nome = ?, dia_fechamento = ?, dia_vencimento = ?
              WHERE id = ? AND usuario_id = ?'
        );
        $statement->execute([$nome, $diaFechamento, $diaVencimento, $id, $userId]);

        return $statement->rowCount() > 0;
    }

    public function definirAtivo(int $userId, int $id, bool $ativo): bool
    {
        $statement = $this->pdo->prepare('UPDATE cartoes SET ativo = ? WHERE id = ? AND usuario_id = ?');
        $statement->execute([$ativo ? 1 : 0, $id, $userId]);

        return $statement->rowCount() > 0;
    }

    public function excluir(int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM cartoes WHERE id = ? AND usuario_id = ?');
        $statement->execute([$id, $userId]);

        return $statement->rowCount() > 0;
    }
}

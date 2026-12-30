<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

final class PdoCategoryRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId, ?string $tipo = null, bool $incluirArquivadas = false): array
    {
        $sql = 'SELECT id, nome, tipo, cor, arquivada FROM categorias WHERE usuario_id = ?';
        $parametros = [$userId];

        if ($tipo !== null) {
            $sql .= ' AND tipo = ?';
            $parametros[] = $tipo;
        }

        if (!$incluirArquivadas) {
            $sql .= ' AND arquivada = 0';
        }

        $sql .= ' ORDER BY arquivada, tipo, nome';

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parametros);

        return array_values($statement->fetchAll());
    }

    /** @return array<string, mixed>|null */
    public function porId(int $userId, int $categoriaId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, nome, tipo, cor, arquivada FROM categorias WHERE id = ? AND usuario_id = ?'
        );
        $statement->execute([$categoriaId, $userId]);

        return $statement->fetch() ?: null;
    }

    public function pertenceAoUsuario(int $userId, int $categoriaId, ?string $tipo = null): bool
    {
        $sql = 'SELECT 1 FROM categorias WHERE id = ? AND usuario_id = ? AND arquivada = 0';
        $parametros = [$categoriaId, $userId];

        if ($tipo !== null) {
            $sql .= ' AND tipo = ?';
            $parametros[] = $tipo;
        }

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parametros);

        return (bool) $statement->fetchColumn();
    }

    public function nomeJaUsado(int $userId, string $nome, string $tipo, ?int $ignorarId = null): bool
    {
        $sql = 'SELECT 1 FROM categorias WHERE usuario_id = ? AND nome = ? AND tipo = ?';
        $parametros = [$userId, $nome, $tipo];

        if ($ignorarId !== null) {
            $sql .= ' AND id <> ?';
            $parametros[] = $ignorarId;
        }

        $statement = $this->pdo->prepare($sql);
        $statement->execute($parametros);

        return (bool) $statement->fetchColumn();
    }

    public function criar(int $userId, string $nome, string $tipo, string $cor): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO categorias (usuario_id, nome, tipo, cor) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$userId, $nome, $tipo, $cor]);
    }

    /** O tipo não muda: já existem lançamentos contando com ele. */
    public function atualizar(int $userId, int $categoriaId, string $nome, string $cor): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE categorias SET nome = ?, cor = ? WHERE id = ? AND usuario_id = ?'
        );
        $statement->execute([$nome, $cor, $categoriaId, $userId]);

        return $statement->rowCount() > 0;
    }

    public function definirArquivada(int $userId, int $categoriaId, bool $arquivada): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE categorias SET arquivada = ? WHERE id = ? AND usuario_id = ?'
        );
        $statement->execute([$arquivada ? 1 : 0, $categoriaId, $userId]);

        return $statement->rowCount() > 0;
    }

    /** Quantos lançamentos e despesas fixas dependem da categoria. */
    public function emUso(int $userId, int $categoriaId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT (SELECT COUNT(*) FROM lancamentos WHERE categoria_id = ? AND usuario_id = ?)
                  + (SELECT COUNT(*) FROM despesas_fixas WHERE categoria_id = ? AND usuario_id = ?)'
        );
        $statement->execute([$categoriaId, $userId, $categoriaId, $userId]);

        return (int) $statement->fetchColumn();
    }

    public function excluir(int $userId, int $categoriaId): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM categorias WHERE id = ? AND usuario_id = ?');
        $statement->execute([$categoriaId, $userId]);

        return $statement->rowCount() > 0;
    }
}

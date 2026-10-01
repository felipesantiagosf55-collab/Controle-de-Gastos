<?php
declare(strict_types=1);
namespace App\Repositories;
use App\Contracts\UserRepositoryInterface;
use PDO;
final class PdoUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PDO $pdo) {}
    public function findByLogin(string $login): ?array
    {
        return $this->findByEmail($login);
    }
    public function findById(int $id): ?array { $s=$this->pdo->prepare('SELECT * FROM usuarios WHERE id = ?'); $s->execute([$id]); return $s->fetch() ?: null; }
    public function findByEmail(string $email): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM usuarios WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $statement->execute([$email]);
        return $statement->fetch() ?: null;
    }
    public function create(string $nome, string $email, string $senhaHash): int
    {
        $statement = $this->pdo->prepare('INSERT INTO usuarios (nome, email, senha) VALUES (?, ?, ?)');
        $statement->execute([$nome, $email, $senhaHash]);
        return (int)$this->pdo->lastInsertId();
    }
    public function incrementFailedAttempts(int $id, int $tentativas): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET tentativas_login = ? WHERE id = ?');
        $statement->execute([$tentativas, $id]);
    }
    public function lockUntil(int $id, string $bloqueadoAte): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET tentativas_login = 0, bloqueado_ate = ? WHERE id = ?');
        $statement->execute([$bloqueadoAte, $id]);
    }
    public function resetFailedAttempts(int $id): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET tentativas_login = 0, bloqueado_ate = NULL, ultimo_acesso = NOW() WHERE id = ?');
        $statement->execute([$id]);
    }
    public function updateFoto(int $id, ?string $foto): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET foto = ? WHERE id = ?');
        $statement->execute([$foto, $id]);
    }
}
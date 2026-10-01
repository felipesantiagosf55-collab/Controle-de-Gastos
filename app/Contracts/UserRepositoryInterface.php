<?php
namespace App\Contracts;
interface UserRepositoryInterface
{
    public function findByLogin(string $login): ?array;
    public function findById(int $id): ?array;
    public function findByEmail(string $email): ?array;
    public function create(string $nome, string $email, string $senhaHash): int;
    public function incrementFailedAttempts(int $id, int $tentativas): void;
    public function lockUntil(int $id, string $bloqueadoAte): void;
    public function resetFailedAttempts(int $id): void;
    public function updateFoto(int $id, ?string $foto): void;
}
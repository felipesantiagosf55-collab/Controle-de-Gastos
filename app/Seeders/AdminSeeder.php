<?php
declare(strict_types=1);

namespace App\Seeders;

use App\Core\Config;
use PDO;

final class AdminSeeder
{
    public function __construct(private readonly PDO $pdo) {}

    public function run(): void
    {
        $login = Config::get('ADMIN_LOGIN', 'Admin');
        $password = Config::get('ADMIN_PASSWORD', 'Admin123');
        $email = Config::get('ADMIN_EMAIL', 'admin@example.test');

        $statement = $this->pdo->prepare(
            'INSERT INTO usuarios (nome, email, senha) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE nome = VALUES(nome), senha = VALUES(senha)'
        );
        $statement->execute([$login, $email, password_hash($password, PASSWORD_DEFAULT)]);
    }
}

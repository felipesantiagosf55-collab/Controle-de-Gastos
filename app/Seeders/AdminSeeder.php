<?php
declare(strict_types=1);

namespace App\Seeders;

use App\Core\Config;
use PDO;

/**
 * Cria o usuário administrador inicial, uma única vez.
 *
 * Regras:
 * - Se ADMIN_PASSWORD estiver vazio no .env, nenhum usuário é criado.
 *   Use a tela de cadastro (/registrar) — é o caminho recomendado.
 * - Se o e-mail já existir, nada é alterado. A migração nunca sobrescreve
 *   a senha de um usuário existente.
 */
final class AdminSeeder
{
    private const TAMANHO_MINIMO_SENHA = 8;

    public function __construct(private readonly PDO $pdo) {}

    /** @return string motivo do que foi feito, para o relatório da migração */
    public function run(): string
    {
        $senha = (string) Config::get('ADMIN_PASSWORD', '');
        $email = trim((string) Config::get('ADMIN_EMAIL', ''));
        $nome = trim((string) Config::get('ADMIN_LOGIN', 'Admin'));

        if ($senha === '' || $email === '') {
            return 'admin ignorado (ADMIN_PASSWORD/ADMIN_EMAIL não definidos)';
        }

        if (strlen($senha) < self::TAMANHO_MINIMO_SENHA) {
            return 'admin ignorado (ADMIN_PASSWORD tem menos de ' . self::TAMANHO_MINIMO_SENHA . ' caracteres)';
        }

        $existe = $this->pdo->prepare('SELECT 1 FROM usuarios WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $existe->execute([$email]);

        if ($existe->fetchColumn()) {
            return 'admin já existia (senha preservada)';
        }

        $insere = $this->pdo->prepare('INSERT INTO usuarios (nome, email, senha) VALUES (?, ?, ?)');
        $insere->execute([$nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);

        return 'admin criado';
    }
}

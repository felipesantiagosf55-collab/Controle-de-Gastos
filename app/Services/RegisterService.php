<?php
declare(strict_types=1);

namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Seeders\CategoriaSeeder;

final class RegisterService
{
    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly CategoriaSeeder $categorias
    ) {}

    /**
     * @return string[] lista de erros de validação (vazia se estiver tudo certo)
     */
    public function validate(string $nome, string $email, string $senha, string $confirmarSenha): array
    {
        $erros = [];

        if (trim($nome) === '') {
            $erros[] = 'Informe seu nome.';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erros[] = 'Informe um e-mail válido.';
        } elseif ($this->users->findByEmail($email) !== null) {
            $erros[] = 'Já existe uma conta com esse e-mail.';
        }

        if (strlen($senha) < 8) {
            $erros[] = 'A senha precisa ter pelo menos 8 caracteres.';
        }

        if ($senha !== $confirmarSenha) {
            $erros[] = 'A confirmação de senha não confere.';
        }

        return $erros;
    }

    public function register(string $nome, string $email, string $senha): int
    {
        $hash = password_hash($senha, PASSWORD_DEFAULT);
        $userId = $this->users->create(trim($nome), trim($email), $hash);

        // Conta nova já nasce com um conjunto de categorias utilizável.
        $this->categorias->run($userId);

        return $userId;
    }
}

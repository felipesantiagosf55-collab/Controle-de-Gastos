<?php
namespace App\Contracts;
interface UserRepositoryInterface
{
    /** @return array<string, mixed>|null */
    public function findByLogin(string $login): ?array;
    /** @return array<string, mixed>|null */
    public function findById(int $id): ?array;
    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array;
    public function create(string $nome, string $email, string $senhaHash): int;

    /**
     * Marca que a pessoa entrou agora.
     *
     * Substitui resetFailedAttempts(): a contagem de erros saiu daqui para
     * tentativas_login, com chave (conta, IP) — ver a migração 009.
     */
    public function registrarAcesso(int $id): void;
    public function updateFoto(int $id, ?string $foto): void;

    public function updateNome(int $id, string $nome): void;

    public function updateEmail(int $id, string $email): void;

    public function updateSenha(int $id, string $senhaHash): void;

    /**
     * Quanto a conta tem de cada coisa, para a tela dizer o que será apagado.
     *
     * @return array{lancamentos:int, despesas_fixas:int, categorias:int, meses_fechados:int, cartoes:int}
     */
    public function resumoDosDados(int $id): array;

    /** Apaga a conta e tudo que é dela, de uma vez só ou de jeito nenhum. */
    public function excluirConta(int $id): void;
}

<?php
declare(strict_types=1);

namespace App\Repositories;
use App\Contracts\UserRepositoryInterface;
use PDO;

final class PdoUserRepository implements UserRepositoryInterface
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string, mixed>|null */

    public function findByLogin(string $login): ?array
    {
        return $this->findByEmail($login);
    }

    /** @return array<string, mixed>|null */

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM usuarios WHERE id = ?');
        $statement->execute([$id]);

        return $statement->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */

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
        return (int) $this->pdo->lastInsertId();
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

    /**
     * O usuário dono deste token de agenda, ou null.
     *
     * A busca é só pelo token: ele É a credencial, não um complemento de uma.
     * Por isso a coluna é UNIQUE — dois iguais serviriam a conta errada.
     *
     * @return array<string, mixed>|null
     */
    public function porTokenAgenda(string $token): ?array
    {
        $s = $this->pdo->prepare('SELECT * FROM usuarios WHERE token_agenda = ? LIMIT 1');
        $s->execute([$token]);
        $linha = $s->fetch();

        return $linha === false ? null : $linha;
    }

    /** null revoga: o link antigo para de funcionar na hora. */
    public function definirTokenAgenda(int $id, ?string $token): void
    {
        $this->pdo->prepare('UPDATE usuarios SET token_agenda = ? WHERE id = ?')
            ->execute([$token, $id]);
    }

    public function updateFoto(int $id, ?string $foto): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET foto = ? WHERE id = ?');
        $statement->execute([$foto, $id]);
    }

    public function updateNome(int $id, string $nome): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET nome = ? WHERE id = ?');
        $statement->execute([$nome, $id]);
    }

    public function updateEmail(int $id, string $email): void
    {
        $statement = $this->pdo->prepare('UPDATE usuarios SET email = ? WHERE id = ?');
        $statement->execute([$email, $id]);
    }

    public function updateSenha(int $id, string $senhaHash): void
    {
        // Trocar a senha também zera o bloqueio por tentativas: quem provou a
        // senha atual não deve continuar preso a um bloqueio antigo.
        $statement = $this->pdo->prepare(
            'UPDATE usuarios SET senha = ?, tentativas_login = 0, bloqueado_ate = NULL WHERE id = ?'
        );
        $statement->execute([$senhaHash, $id]);
    }

    /**
     * @return array{lancamentos:int, despesas_fixas:int, categorias:int, meses_fechados:int, cartoes:int}
     */
    public function resumoDosDados(int $id): array
    {
        $contar = function (string $tabela) use ($id): int {
            // $tabela nunca vem de fora: são os nomes literais logo abaixo.
            $statement = $this->pdo->prepare("SELECT COUNT(*) FROM {$tabela} WHERE usuario_id = ?");
            $statement->execute([$id]);

            return (int) $statement->fetchColumn();
        };

        return [
            'lancamentos' => $contar('lancamentos'),
            'despesas_fixas' => $contar('despesas_fixas'),
            'categorias' => $contar('categorias'),
            'meses_fechados' => $contar('historico_mensal'),
            'cartoes' => $contar('cartoes'),
        ];
    }

    /**
     * A ordem aqui não é estilo, é obrigatória.
     *
     * `usuarios` cascateia para as cinco tabelas, mas `lancamentos.categoria_id`
     * e `despesas_fixas.categoria_id` apontam para `categorias` com RESTRICT.
     * Um `DELETE FROM usuarios` direto morre com o erro 1451: a cascata tenta
     * apagar as categorias enquanto ainda há linhas apontando para elas. Por
     * isso as filhas saem primeiro, à mão, e as categorias só depois.
     *
     * Tudo numa transação: ou a conta inteira some, ou nada sai do lugar — meia
     * exclusão deixaria a pessoa com um login que abre um app vazio.
     */
    public function excluirConta(int $id): void
    {
        $this->pdo->beginTransaction();

        try {
            foreach (['lancamentos', 'despesas_fixas', 'rendas', 'historico_mensal', 'categorias', 'cartoes'] as $tabela) {
                $statement = $this->pdo->prepare("DELETE FROM {$tabela} WHERE usuario_id = ?");
                $statement->execute([$id]);
            }

            $statement = $this->pdo->prepare('DELETE FROM usuarios WHERE id = ?');
            $statement->execute([$id]);

            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();

            throw $erro;
        }
    }
}

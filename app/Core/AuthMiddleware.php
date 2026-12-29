<?php
declare(strict_types=1);
namespace App\Core;

use App\Contracts\UserRepositoryInterface;

final class AuthMiddleware
{
    public static function require(): void
    {
        if (empty($_SESSION['user_id'])) {
            Response::redirect('/login');
        }
    }

    /**
     * A sessão aponta para uma conta que não existe mais?
     *
     * O cookie de sessão sobrevive à conta: apagar a linha em `usuarios` não
     * apaga sessão nenhuma, nem a de outro aparelho. Quem estava dentro
     * continuava navegando com um id que não existe — as telas vinham vazias,
     * a barra lateral mostrava o nome de uma conta que já era, e excluir a
     * conta num aparelho não derrubava o outro.
     *
     * Não é só higiene. O id vem de AUTO_INCREMENT, que não reaproveita número
     * em operação normal — mas "em operação normal" é uma garantia fraca para
     * se apoiar: num banco restaurado de backup, ou recriado, o id de uma
     * conta apagada pode voltar a existir pertencendo a outra pessoa. Conferir
     * que a conta existe custa um SELECT por chave primária e tira essa
     * suposição do caminho.
     *
     * Sessão anônima não é órfã: sem `user_id` nem se consulta o banco. Um
     * `user_id` presente que não vira inteiro positivo é tratado como órfão de
     * propósito — é estado quebrado, e require() deixaria passar a string
     * "abc" por ela não ser empty().
     */
    public static function sessaoEstaOrfa(mixed $userId, UserRepositoryInterface $users): bool
    {
        if ($userId === null || $userId === '') {
            return false;
        }

        $id = is_numeric($userId) ? (int) $userId : 0;

        if ($id <= 0) {
            return true;
        }

        return $users->findById($id) === null;
    }

    /**
     * Derruba a sessão órfã e manda para a entrada.
     *
     * Chamada uma vez por requisição no public/index.php, e não dentro de
     * require(): a sessão velha também aparecia em tela pública — foi numa
     * /registrar que o nome de uma conta apagada reapareceu na barra lateral.
     */
    public static function derrubarSessaoOrfa(UserRepositoryInterface $users): void
    {
        if (!self::sessaoEstaOrfa($_SESSION['user_id'] ?? null, $users)) {
            return;
        }

        $_SESSION = [];
        session_destroy();

        // session_destroy() leva o flash junto. Uma sessão nova e anônima só
        // para carregar o aviso até a tela de entrada — mesmo truque que a
        // exclusão da própria conta usa no ProfileController.
        session_start();
        Flash::erro('Esta conta não existe mais. A sessão foi encerrada.');

        Response::redirect('/login');
    }
}

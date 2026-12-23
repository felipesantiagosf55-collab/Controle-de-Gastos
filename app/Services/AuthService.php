<?php
declare(strict_types=1);
namespace App\Services;
use App\Contracts\UserRepositoryInterface;
final class AuthService
{
    private const MAX_TENTATIVAS = 5;
    private const BLOQUEIO_MINUTOS = 15;

    private ?string $ultimoErro = null;

    public function __construct(private readonly UserRepositoryInterface $users) {}

    public function login(string $login, string $password): bool
    {
        $this->ultimoErro = null;
        $user = $this->users->findByLogin(trim($login));

        if ($user && !empty($user['bloqueado_ate']) && strtotime($user['bloqueado_ate']) > time()) {
            $minutos = (int)ceil((strtotime($user['bloqueado_ate']) - time()) / 60);
            $this->ultimoErro = "Conta bloqueada temporariamente por tentativas erradas. Tente novamente em {$minutos} min.";
            return false;
        }

        if (!$user || !password_verify($password, $user['senha'])) {
            if ($user) {
                $this->registrarTentativaFalha((int)$user['id'], (int)$user['tentativas_login']);
            }
            $this->ultimoErro ??= 'Login ou senha inválidos.';
            return false;
        }

        $this->users->resetFailedAttempts((int)$user['id']);
        // Id novo depois de autenticar, contra fixação de sessão.
        session_regenerate_id(true);

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['user_name'] = $user['nome'];
        $_SESSION['user_foto'] = $user['foto'] ?? null;

        return true;
    }

    public function lastError(): ?string
    {
        return $this->ultimoErro;
    }

    public function logout(): void
    {
        $_SESSION = [];

        // Apagar o cookie também, senão o navegador continua mandando o id
        // antigo. session_name() devolve false se não houver sessão ativa —
        // nesse caso não há cookie nenhum para apagar.
        $nomeDoCookie = session_name();

        if ($nomeDoCookie !== false && ini_get('session.use_cookies')) {
            $parametros = session_get_cookie_params();
            setcookie($nomeDoCookie, '', [
                'expires' => time() - 42000,
                'path' => $parametros['path'],
                'domain' => $parametros['domain'],
                'secure' => $parametros['secure'],
                'httponly' => $parametros['httponly'],
                'samesite' => $parametros['samesite'],
            ]);
        }

        session_destroy();
    }

    private function registrarTentativaFalha(int $userId, int $tentativasAtuais): void
    {
        $novasTentativas = $tentativasAtuais + 1;
        if ($novasTentativas >= self::MAX_TENTATIVAS) {
            $bloqueadoAte = date('Y-m-d H:i:s', time() + self::BLOQUEIO_MINUTOS * 60);
            $this->users->lockUntil($userId, $bloqueadoAte);
            $this->ultimoErro = 'Muitas tentativas erradas. Conta bloqueada por ' . self::BLOQUEIO_MINUTOS . ' minutos.';
            return;
        }
        $this->users->incrementFailedAttempts($userId, $novasTentativas);
    }
}
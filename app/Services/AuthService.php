<?php
declare(strict_types=1);
namespace App\Services;

use App\Contracts\UserRepositoryInterface;
use App\Repositories\PdoTentativaLoginRepository;

final class AuthService
{
    /**
     * Hash de isca, conferido quando o e-mail não existe.
     *
     * Sem ele, password_verify() só roda para conta existente: e-mail que não
     * existe responde na hora, e-mail que existe demora o bcrypt inteiro. A
     * diferença é medível e entrega quais e-mails têm conta. É de um valor
     * aleatório que ninguém conhece — não destranca coisa nenhuma.
     */
    private const HASH_DE_ISCA = '$2y$10$p7ZB8Yl3VgKxED/pz3.3S.25wT.OPBbu3BCgrHj3y7fSf4P760CwW';

    /**
     * A mesma frase para senha errada, conta inexistente e conta bloqueada
     * por quem não sabe a senha. Dizer "bloqueada" a quem errou a senha
     * confirmaria que a conta existe, que é justamente o que não queremos.
     */
    private const RECUSA_PADRAO = 'Login ou senha inválidos.';

    private ?string $ultimoErro = null;

    public function __construct(
        private readonly UserRepositoryInterface $users,
        private readonly PdoTentativaLoginRepository $tentativas
    ) {}

    /**
     * $ip vem de REMOTE_ADDR, nunca de X-Forwarded-For.
     *
     * X-Forwarded-For é cabeçalho do cliente: quem quisesse burlar o limite
     * mandaria um valor diferente a cada tentativa e teria tentativas
     * infinitas. Atrás de proxy isto conta o proxy como um IP só — mais
     * restritivo do que deveria, que é o lado seguro de errar.
     */
    public function login(string $login, string $password, string $ip): bool
    {
        $this->ultimoErro = null;
        $user = $this->users->findByLogin(trim($login));

        // Sempre o mesmo trabalho de CPU, exista a conta ou não.
        $hash = $user !== null ? (string) $user['senha'] : self::HASH_DE_ISCA;
        $senhaConfere = password_verify($password, $hash) && $user !== null;

        if (!$senhaConfere) {
            if ($user !== null) {
                $this->tentativas->registrarErro((int) $user['id'], $ip);
                // Carona num evento raro, já que esta hospedagem não tem cron.
                $this->tentativas->limparAntigas();
            }

            $this->ultimoErro = self::RECUSA_PADRAO;

            return false;
        }

        // Daqui para baixo a senha está certa, então quem está do outro lado é
        // o dono: pode saber do bloqueio sem que isso entregue nada a ninguém.
        $bloqueadoAte = $this->tentativas->bloqueadoAte((int) $user['id'], $ip);

        if ($bloqueadoAte !== null) {
            $minutos = max(1, (int) ceil(($bloqueadoAte->getTimestamp() - time()) / 60));
            $this->ultimoErro = 'Muitas tentativas erradas deste aparelho. '
                . "Tente de novo em {$minutos} min.";

            return false;
        }

        $this->tentativas->limpar((int) $user['id'], $ip);
        $this->users->registrarAcesso((int) $user['id']);

        // Id novo depois de autenticar, contra fixação de sessão.
        //
        // O guard não é formalidade: sem sessão ativa a função emite warning e
        // não faz nada. Em produção o index.php sempre abriu a sessão antes,
        // então o caminho protegido continua idêntico — o guard só cobre quem
        // chama o serviço fora de uma requisição, como o teste.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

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
}

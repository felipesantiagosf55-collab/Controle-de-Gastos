<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Contracts\UserRepositoryInterface;
use App\Core\AceitePendente;
use App\Core\AuthMiddleware;
use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Core\Termos;
use App\Repositories\PdoAceiteRepository;

/**
 * A tela de aceite para quem já tem conta.
 *
 * O cadastro colhe o consentimento no ato; esta tela existe para as contas
 * criadas antes disso e para quando a versão dos termos sobe.
 */
final class AceiteController
{
    public function __construct(
        private readonly PdoAceiteRepository $aceites,
        private readonly UserRepositoryInterface $users
    ) {}

    public function show(): void
    {
        AuthMiddleware::require();
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        $ultimo = $this->aceites->ultimoDe($userId);

        // Já aceitou a versão atual e veio parar aqui? Não prende a pessoa numa
        // tela sem razão.
        if (!AceitePendente::precisa($ultimo)) {
            Response::redirect('/dashboard');
        }

        Response::view('aceite', [
            'csrf' => Csrf::token(),
            // Primeira vez é um texto; versão nova é outro. Dizer "leia de novo"
            // a quem nunca leu, ou "leia pela primeira vez" a quem já aceitou a
            // 1.0, é desinformar em ambos os sentidos.
            'jaAceitouAntes' => $ultimo !== null,
            'versaoAnterior' => $ultimo['versao'] ?? null,
        ]);
    }

    public function registrar(Request $request): void
    {
        $userId = (int) ($_SESSION['user_id'] ?? 0);

        if ($userId <= 0) {
            Response::redirect('/login');
        }

        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect('/aceite');
        }

        // Mesma regra do cadastro: o checkbox desmarcado não é enviado, e o
        // `required` do navegador não vale como prova.
        if ($request->input('aceite_termos') === null) {
            Flash::erro('É preciso aceitar os Termos de Uso e a Política de Privacidade.');
            Response::redirect('/aceite');
        }

        $usuario = $this->users->findById($userId);

        if ($usuario === null) {
            Response::redirect('/login');
        }

        $this->aceites->registrar(
            $userId,
            (string) $usuario['email'],
            Termos::VERSAO,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')
        );

        Flash::sucesso('Obrigado. Aceite registrado.');
        Response::redirect('/dashboard');
    }
}

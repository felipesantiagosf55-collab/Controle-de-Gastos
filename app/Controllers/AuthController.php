<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(private readonly AuthService $auth) {}

    public function show(): void
    {
        Response::view('login', ['csrf' => Csrf::token()]);
    }

    public function login(Request $request): void
    {
        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::view('login', ['csrf' => Csrf::token()]);

            return;
        }

        // REMOTE_ADDR, e não X-Forwarded-For: o segundo é cabeçalho do
        // cliente, e quem quisesse tentativas infinitas mandaria um valor
        // diferente a cada vez. Ver AuthService::login().
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        $entrou = $this->auth->login(
            (string) $request->input('login'),
            (string) $request->input('password'),
            $ip
        );

        if ($entrou) {
            Response::redirect('/dashboard');
        }

        Flash::erro($this->auth->lastError() ?? 'Login ou senha inválidos.');
        Response::redirect('/login');
    }

    public function logout(): void
    {
        $this->auth->logout();
        Response::redirect('/login');
    }
}

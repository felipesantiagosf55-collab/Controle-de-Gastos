<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Csrf;
use App\Core\Digitado;
use App\Core\Flash;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;
use App\Services\RegisterService;

final class RegisterController
{
    public function __construct(
        private readonly RegisterService $register,
        private readonly AuthService $auth
    ) {}

    public function show(): void
    {
        $preenchido = ['nome' => Digitado::de('nome'), 'email' => Digitado::de('email')];

        Response::view('register', ['csrf' => Csrf::token(), 'old' => $preenchido]);
    }

    public function store(Request $request): void
    {
        if (!Csrf::valido($request)) {
            http_response_code(419);
            Flash::erro('Sua sessão expirou. Tente novamente.');
            Response::redirect('/registrar');
        }

        $nome = (string) $request->input('nome');
        $email = (string) $request->input('email');
        $senha = (string) $request->input('senha');
        $confirmacao = (string) $request->input('confirmar_senha');

        $erros = $this->register->validate($nome, $email, $senha, $confirmacao);

        if ($erros !== []) {
            Flash::erros($erros);
            // Nome e e-mail voltam; as duas senhas, nunca — Digitado recusa
            // qualquer campo com "senha" no nome, de propósito.
            Digitado::guardar(['nome' => $nome, 'email' => $email]);
            Response::redirect('/registrar');
        }

        $this->register->register($nome, $email, $senha);
        $this->auth->login($email, $senha, (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'));

        Flash::sucesso('Conta criada. Bem-vindo!');
        Response::redirect('/dashboard');
    }
}

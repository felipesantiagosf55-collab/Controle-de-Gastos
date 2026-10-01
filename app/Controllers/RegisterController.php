<?php
declare(strict_types=1);
namespace App\Controllers;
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
        Response::view('register', ['csrf' => AuthController::csrf(), 'erros' => $_SESSION['flash_erros'] ?? [], 'old' => $_SESSION['flash_old'] ?? []]);
        unset($_SESSION['flash_erros'], $_SESSION['flash_old']);
    }
    public function store(Request $request): void
    {
        if (!hash_equals($_SESSION['csrf'] ?? '', (string)$request->input('_csrf'))) {
            http_response_code(419);
            Response::view('register', ['csrf' => AuthController::csrf(), 'erros' => ['Sessão expirada, tente novamente.'], 'old' => []]);
            return;
        }
        $nome = (string)$request->input('nome');
        $email = (string)$request->input('email');
        $senha = (string)$request->input('senha');
        $confirmarSenha = (string)$request->input('confirmar_senha');
        $erros = $this->register->validate($nome, $email, $senha, $confirmarSenha);
        if ($erros !== []) {
            $_SESSION['flash_erros'] = $erros;
            $_SESSION['flash_old'] = ['nome' => $nome, 'email' => $email];
            Response::redirect('/registrar');
        }
        $this->register->register($nome, $email, $senha);
        $this->auth->login($email, $senha);
        Response::redirect('/dashboard');
    }
}
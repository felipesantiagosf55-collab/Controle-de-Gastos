<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\Request; use App\Core\Response; use App\Services\AuthService;
final class AuthController
{
    public function __construct(private readonly AuthService $auth) {}
    public function show(): void { Response::view('login', ['csrf'=>self::csrf(), 'error'=>$_SESSION['flash'] ?? null]); unset($_SESSION['flash']); }
    public function login(Request $request): void { if (!hash_equals($_SESSION['csrf'] ?? '', (string)$request->input('_csrf'))) { http_response_code(419); Response::view('login',['csrf'=>self::csrf(),'error'=>'Sessão expirada.']); return; } if ($this->auth->login((string)$request->input('login'),(string)$request->input('password'))) Response::redirect('/dashboard'); $_SESSION['flash']=$this->auth->lastError() ?? 'Login ou senha inválidos.'; Response::redirect('/login'); }
    public function logout(): void { $this->auth->logout(); Response::redirect('/login'); }
    public static function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
}
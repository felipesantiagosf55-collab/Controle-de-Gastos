<?php
declare(strict_types=1);
namespace App\Core;
final class Response
{
    public static function view(string $view, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require dirname(__DIR__) . '/Views/' . $view . '.php';
    }
    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }
    public static function text(string $text, int $status = 200): void
    {
        http_response_code($status); echo $text;
    }
}
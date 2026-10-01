<?php
declare(strict_types=1);
namespace App\Core;
final class AuthMiddleware
{
    public static function require(): void
    {
        if (empty($_SESSION['user_id'])) {
            Response::redirect('/login');
        }
    }
}
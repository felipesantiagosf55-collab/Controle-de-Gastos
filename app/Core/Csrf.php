<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Token CSRF da sessão. Antes isto vivia como método estático do
 * AuthController e a sidebar ainda gerava o seu por fora.
 */
final class Csrf
{
    private const CHAVE = 'csrf';

    public static function token(): string
    {
        if (empty($_SESSION[self::CHAVE])) {
            $_SESSION[self::CHAVE] = bin2hex(random_bytes(32));
        }

        return (string) $_SESSION[self::CHAVE];
    }

    public static function valido(Request $request): bool
    {
        return hash_equals((string) ($_SESSION[self::CHAVE] ?? ''), (string) $request->input('_csrf'));
    }
}

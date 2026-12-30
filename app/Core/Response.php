<?php
declare(strict_types=1);
namespace App\Core;
final class Response
{
    /** @param array<string, mixed> $data */
    /**
     * @param array<string, mixed> $data
     * @param int $status Código HTTP. Precisa ser definido ANTES de qualquer
     *                    saída: depois do primeiro echo o cabeçalho já foi, e
     *                    http_response_code() falha calada. É por isso que ele
     *                    mora aqui, e não dentro da view.
     */
    public static function view(string $view, array $data = [], int $status = 200): void
    {
        if ($status !== 200) {
            http_response_code($status);
        }

        extract($data, EXTR_SKIP);
        require dirname(__DIR__) . '/Views/' . $view . '.php';
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . $path, true, 302);
        exit;
    }

    /**
     * Volta para a página anterior com segurança.
     *
     * Nunca confia no Referer como URL: aproveita apenas o CAMINHO dele e
     * descarta esquema, host e porta. Como o Location enviado é sempre um
     * caminho relativo à raiz, o navegador o resolve na própria origem —
     * não há como um Referer forjado levar o usuário para fora do site.
     */
    public static function back(string $padrao = '/dashboard'): never
    {
        self::redirect(self::caminhoInternoDoReferer($_SERVER['HTTP_REFERER'] ?? null) ?? $padrao);
    }

    private static function caminhoInternoDoReferer(?string $referer): ?string
    {
        if ($referer === null || $referer === '') {
            return null;
        }

        $caminho = parse_url($referer, PHP_URL_PATH);

        if (!is_string($caminho) || $caminho === '') {
            return null;
        }

        // Precisa ser um caminho absoluto interno. "//host" e "/\host" são
        // lidos por navegadores como URL protocol-relative, então caem fora.
        if ($caminho[0] !== '/' || str_starts_with($caminho, '//') || str_starts_with($caminho, '/\\')) {
            return null;
        }

        if (str_contains($caminho, "\n") || str_contains($caminho, "\r")) {
            return null;
        }

        $query = parse_url($referer, PHP_URL_QUERY);

        return is_string($query) && $query !== '' ? $caminho . '?' . $query : $caminho;
    }

    public static function text(string $text, int $status = 200): void
    {
        http_response_code($status);
        echo $text;
    }
}

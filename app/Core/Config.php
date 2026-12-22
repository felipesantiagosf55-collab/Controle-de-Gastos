<?php
declare(strict_types=1);
namespace App\Core;
final class Config
{
    private static bool $loaded = false;
    /** @var array<string, string> */
    private static array $values = [];
    public static function get(string $key, mixed $default = null): mixed
    {
        self::loadEnv();
        return self::$values[$key] ?? $_ENV[$key] ?? $_SERVER[$key] ?? $default;
    }
    private static function loadEnv(): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        $file = dirname(__DIR__, 2) . '/.env';
        if (!is_readable($file)) {
            return;
        }
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            $value = trim($value, "\"'");

            if ($key !== '' && !isset($_ENV[$key]) && !isset($_SERVER[$key])) {
                self::$values[$key] = $value;
            }
        }
    }
}
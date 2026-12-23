<?php
declare(strict_types=1);
namespace App\Core;
final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        /** @var array<string, mixed> */
        public readonly array $query = [],
        /** @var array<string, mixed> */
        public readonly array $body = []
    ) {}
    public static function capture(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), rtrim($path, '/') ?: '/', $_GET, $_POST);
    }
    public function input(string $key, mixed $default = null): mixed { return $this->body[$key] ?? $default; }
}
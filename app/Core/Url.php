<?php
declare(strict_types=1);
namespace App\Core;
final class Url
{
    public static function asset(string $path): string { return '/' . ltrim($path, '/'); }
}
<?php
declare(strict_types=1);
namespace App\Core;
use PDO;
final class Database
{
    private static ?PDO $connection = null;
    public static function connection(): PDO
    {
        if (self::$connection) {
            return self::$connection;
        }
        $driver = (string) Config::get('DB_DRIVER', 'mysql');
        if ($driver === 'sqlite') {
            $dsn = 'sqlite:' . Config::get('DB_DATABASE', dirname(__DIR__, 2) . '/database.sqlite');
            $user = null;
            $password = null;
        } else {
            $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
                Config::get('DB_HOST', '127.0.0.1'), Config::get('DB_PORT', '3306'),
                Config::get('DB_NAME', 'meus_gastos'));
            $user = Config::get('DB_USER', 'root');
            $password = Config::get('DB_PASSWORD', '');
        }
        self::$connection = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        return self::$connection;
    }
}
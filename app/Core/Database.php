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

        if ($driver !== 'sqlite') {
            // Sem isto, data_competencia (do PHP) e criado_em (do
            // CURRENT_TIMESTAMP do MySQL) ficam em fusos diferentes na mesma
            // linha. O servidor de banco não tem obrigação de estar no mesmo
            // fuso que o de aplicação, e numa hospedagem quase nunca está.
            $ajuste = self::$connection->prepare('SET time_zone = ?');
            $ajuste->execute([Relogio::deslocamentoSql()]);
        }

        return self::$connection;
    }
}
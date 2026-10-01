<?php
declare(strict_types=1);
namespace App\Core;
use PDO;
use App\Seeders\AdminSeeder;
final class MigrationRunner
{
    public function __construct(private readonly PDO $pdo) {}
    public function run(): array
    {
        $results = [];
        foreach (glob(dirname(__DIR__) . '/Migrations/*.sql') ?: [] as $file) {
            $this->pdo->exec((string) file_get_contents($file));
            $results[] = basename($file);
        }
        $this->pdo->exec((string) file_get_contents(dirname(__DIR__) . '/Seeders/001_initial.sql'));
        (new AdminSeeder($this->pdo))->run();
        $results[] = 'admin';
        return $results;
    }
}
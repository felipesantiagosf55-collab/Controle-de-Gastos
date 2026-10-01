<?php
declare(strict_types=1);
namespace App\Repositories;
use App\Contracts\CategoryRepositoryInterface;
use PDO;
final class PdoCategoryRepository implements CategoryRepositoryInterface
{
    public function __construct(private readonly PDO $pdo) {}
    public function all(): array { return $this->pdo->query('SELECT * FROM categorias ORDER BY nome')->fetchAll(); }
}
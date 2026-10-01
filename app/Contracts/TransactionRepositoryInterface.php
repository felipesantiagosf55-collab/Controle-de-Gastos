<?php
namespace App\Contracts;
interface TransactionRepositoryInterface
{
    public function forMonth(int $userId, string $month): array;
    public function balance(int $userId): float;
}
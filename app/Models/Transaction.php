<?php
namespace App\Models;
final class Transaction
{
    public function __construct(public readonly int $id, public readonly string $description, public readonly float $amount, public readonly string $date, public readonly string $category) {}
}
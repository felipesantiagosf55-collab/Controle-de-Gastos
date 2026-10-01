<?php
namespace App\Models;
final class Category
{
    public function __construct(public readonly int $id, public readonly string $name, public readonly string $type) {}
}
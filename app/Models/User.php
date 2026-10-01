<?php
namespace App\Models;
final class User
{
    public function __construct(public readonly int $id, public readonly string $name, public readonly string $email) {}
    public static function fromArray(array $row): self { return new self((int)$row['id'], (string)$row['nome'], (string)$row['email']); }
}
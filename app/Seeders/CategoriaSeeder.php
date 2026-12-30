<?php
declare(strict_types=1);

namespace App\Seeders;

use PDO;

/**
 * Conjunto inicial de categorias de uma conta nova.
 *
 * Roda no cadastro, não na migração: desde a migração 006 toda categoria tem
 * dono, então não existe mais categoria global para semear uma vez só.
 */
final class CategoriaSeeder
{
    /** @var list<array{nome: string, tipo: string, cor: string}> */
    private const PADRAO = [
        ['nome' => 'Moradia',          'tipo' => 'fixo',     'cor' => '#257de0'],
        ['nome' => 'Contas de casa',   'tipo' => 'fixo',     'cor' => '#6a4ce2'],
        ['nome' => 'Assinaturas',      'tipo' => 'fixo',     'cor' => '#ee7fac'],
        ['nome' => 'Mercado',          'tipo' => 'variavel', 'cor' => '#00b894'],
        ['nome' => 'Transporte',       'tipo' => 'variavel', 'cor' => '#f47230'],
        ['nome' => 'Alimentação fora', 'tipo' => 'variavel', 'cor' => '#f2a600'],
        ['nome' => 'Saúde',            'tipo' => 'variavel', 'cor' => '#ec4647'],
        ['nome' => 'Lazer',            'tipo' => 'variavel', 'cor' => '#008a17'],
        ['nome' => 'Outros',           'tipo' => 'variavel', 'cor' => '#6b7280'],
        ['nome' => 'Salário',          'tipo' => 'receita',  'cor' => '#008a17'],
    ];

    public function __construct(private readonly PDO $pdo) {}

    public function run(int $userId): void
    {
        $insere = $this->pdo->prepare(
            'INSERT IGNORE INTO categorias (usuario_id, nome, tipo, cor) VALUES (?, ?, ?, ?)'
        );

        foreach (self::PADRAO as $categoria) {
            $insere->execute([$userId, $categoria['nome'], $categoria['tipo'], $categoria['cor']]);
        }
    }
}

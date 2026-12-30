<?php
declare(strict_types=1);

namespace App\Core;

use App\Seeders\AdminSeeder;
use PDO;

/**
 * Executa as migrações pendentes, uma única vez cada.
 *
 * Antes este runner dava glob() e reexecutava TODOS os .sql a cada chamada,
 * sem registro nenhum — só não quebrava porque toda migração usava
 * "IF NOT EXISTS". Qualquer migração com INSERT ou UPDATE duplicaria dados.
 *
 * Agora cada arquivo aplicado fica registrado em `migrations`. Em um banco que
 * já existia, a primeira execução reaplica 001..004 (todas idempotentes) só
 * para registrá-las; a partir daí nenhuma roda duas vezes. Por isso migrações
 * novas não precisam mais de "IF NOT EXISTS" — o que também as mantém
 * compatíveis com MySQL 8, onde "ADD COLUMN IF NOT EXISTS" nem existe.
 */
final class MigrationRunner
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<string> relatório do que foi feito */
    public function run(): array
    {
        $this->criarTabelaDeControle();
        $aplicadas = $this->jaAplicadas();

        $resultados = [];
        foreach (glob(dirname(__DIR__) . '/Migrations/*.sql') ?: [] as $arquivo) {
            $nome = basename($arquivo);

            if (in_array($nome, $aplicadas, true)) {
                $resultados[] = $nome . ' — já aplicada, ignorada';
                continue;
            }

            $this->pdo->exec((string) file_get_contents($arquivo));
            $this->registrar($nome);
            $resultados[] = $nome . ' — aplicada';
        }

        // Seeds são idempotentes (INSERT IGNORE) e podem rodar sempre.
        $resultados[] = (new AdminSeeder($this->pdo))->run();

        return $resultados;
    }

    private function criarTabelaDeControle(): void
    {
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                arquivo VARCHAR(255) NOT NULL,
                aplicada_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY migrations_arquivo_unique (arquivo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /** @return list<string> */
    private function jaAplicadas(): array
    {
        $statement = $this->pdo->prepare('SELECT arquivo FROM migrations');
        $statement->execute();

        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    private function registrar(string $arquivo): void
    {
        $statement = $this->pdo->prepare('INSERT INTO migrations (arquivo) VALUES (?)');
        $statement->execute([$arquivo]);
    }
}

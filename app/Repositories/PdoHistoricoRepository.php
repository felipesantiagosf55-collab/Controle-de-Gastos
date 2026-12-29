<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `historico_mensal`. */
final class PdoHistoricoRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function doUsuario(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM historico_mensal WHERE usuario_id = ? ORDER BY mes_referencia DESC'
        );
        $statement->execute([$userId]);

        return array_values($statement->fetchAll());
    }

    /**
     * Mês fechado é mês que não aceita mais alteração.
     *
     * Ter linha não basta: a linha de um mês REABERTO continua lá, guardando
     * que ele já foi fechado uma vez, mas ele aceita alteração de novo.
     */
    public function mesEstaFechado(int $userId, string $mes): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT 1 FROM historico_mensal
              WHERE usuario_id = ? AND mes_referencia = ? AND reaberto_em IS NULL'
        );
        $statement->execute([$userId, $mes]);

        return (bool) $statement->fetchColumn();
    }

    /**
     * Meses deste usuário que estão reabertos agora.
     *
     * @return list<string>
     */
    public function mesesReabertos(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT mes_referencia FROM historico_mensal
              WHERE usuario_id = ? AND reaberto_em IS NOT NULL'
        );
        $statement->execute([$userId]);

        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Destranca um mês fechado. Devolve false se não havia o que destrancar.
     *
     * Não apaga a linha: o fechamento automático fecha todo mês vencido sem
     * registro, e sem a linha a reabertura durava até a próxima página.
     */
    public function reabrir(int $userId, string $mes): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE historico_mensal SET reaberto_em = NOW()
              WHERE usuario_id = ? AND mes_referencia = ? AND reaberto_em IS NULL'
        );
        $statement->execute([$userId, $mes]);

        return $statement->rowCount() > 0;
    }

    /**
     * Apaga o retrato de um mês para ele ser tirado de novo.
     *
     * Quem recalcula é o FechamentoMensalService, que tem o SQL dos totais. Daí
     * fechar de novo ser apagar e deixar fechar, em vez de um UPDATE que
     * duplicaria aquela conta aqui.
     */
    public function descartarRetrato(int $userId, string $mes): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM historico_mensal WHERE usuario_id = ? AND mes_referencia = ?'
        );
        $statement->execute([$userId, $mes]);
    }
}

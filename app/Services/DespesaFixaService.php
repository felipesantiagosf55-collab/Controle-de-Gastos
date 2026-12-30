<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\PdoDespesaFixaRepository;
use App\Repositories\PdoLancamentoRepository;
use PDO;

/**
 * Salvar uma despesa fixa mexe em duas tabelas, e essa é a regra do negócio:
 * a despesa em si, e o lançamento que ela já gerou nos meses ainda abertos.
 * Meses fechados no histórico nunca são tocados.
 *
 * Isto morava dentro do repositório, que por isso escrevia em três tabelas.
 * Aqui a regra fica explícita e as duas escritas viram uma transação — antes,
 * se a segunda falhasse, a despesa ficava com um nome e o lançamento com outro.
 */
final class DespesaFixaService
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly PdoDespesaFixaRepository $despesas,
        private readonly PdoLancamentoRepository $lancamentos
    ) {}

    /** @return list<array<string, mixed>> */
    public function listar(int $userId): array
    {
        return $this->despesas->doUsuario($userId);
    }

    public function salvar(int $userId, ?int $id, int $categoria, string $descricao, float $valor, int $dia, bool $ativa): bool
    {
        if ($id === null) {
            return $this->despesas->criar($userId, $categoria, $descricao, $valor, $dia, $ativa);
        }

        return $this->emTransacao(function () use ($userId, $id, $categoria, $descricao, $valor, $dia, $ativa): bool {
            $this->despesas->atualizar($userId, $id, $categoria, $descricao, $valor, $dia, $ativa);
            $this->lancamentos->sincronizarComDespesaFixa($userId, $id, $categoria, $descricao, $valor);

            return true;
        });
    }

    public function excluir(int $userId, int $id): bool
    {
        return $this->emTransacao(function () use ($userId, $id): bool {
            // Primeiro os lançamentos dos meses abertos. Os de meses fechados
            // ficam: a FK é ON DELETE SET NULL, então eles só perdem o vínculo
            // e o histórico continua batendo.
            $this->lancamentos->excluirDaDespesaFixaEmMesesAbertos($userId, $id);

            return $this->despesas->excluir($userId, $id);
        });
    }

    /** @param callable():bool $operacao */
    private function emTransacao(callable $operacao): bool
    {
        // Se já houver transação aberta por quem chamou, participa dela.
        if ($this->pdo->inTransaction()) {
            return $operacao();
        }

        $this->pdo->beginTransaction();

        try {
            $resultado = $operacao();
            $this->pdo->commit();

            return $resultado;
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();

            throw $erro;
        }
    }
}

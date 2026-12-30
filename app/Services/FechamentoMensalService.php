<?php
declare(strict_types=1);

namespace App\Services;

use DateTimeImmutable;
use PDO;

/**
 * Gera os lançamentos das despesas fixas e fecha os meses vencidos.
 *
 * O bug que isto corrige: a versão anterior só gerava as despesas fixas do mês
 * corrente. Quem ficasse um mês sem abrir a aplicação via, no retorno, o mês
 * pulado ser fechado no histórico SEM as despesas fixas dele — e, como
 * historico_mensal tem UNIQUE (usuario_id, mes_referencia), aquele mês ficava
 * errado para sempre, sem recálculo possível.
 *
 * Agora o serviço percorre todos os meses em aberto, do primeiro movimento do
 * usuário até hoje, gera o que faltar em cada um e só então fecha os vencidos.
 * Mês já fechado nunca é tocado.
 */
final class FechamentoMensalService
{
    /** Trava de sanidade: no máximo 10 anos de meses por execução. */
    private const MAXIMO_DE_MESES = 120;

    /** O serviço é único por requisição; não há razão para rodar duas vezes. */
    private bool $jaExecutado = false;

    public function __construct(private readonly PDO $pdo) {}

    public function executar(int $userId): void
    {
        if ($this->jaExecutado) {
            return;
        }
        $this->jaExecutado = true;

        $primeiroMes = $this->primeiroMesRelevante($userId);
        if ($primeiroMes === null) {
            return;
        }

        $inicio = new DateTimeImmutable($primeiroMes . '-01');
        $mesAtual = new DateTimeImmutable((new DateTimeImmutable('today'))->format('Y-m') . '-01');
        $fechados = $this->mesesFechados($userId);

        // Duas listas, e a diferença entre elas é toda a reabertura. O mês
        // reaberto NÃO está fechado — então ele ganha os fixos que faltarem,
        // como qualquer mês aberto. Mas ele TEM registro, e por isso o passo 2
        // não o fecha de novo: alguém pediu para ele ficar aberto, e desfazer
        // isso na próxima página seria o serviço brigando com o usuário.
        //
        // Honestidade sobre quem protege o quê: hoje a reabertura sobreviveria
        // mesmo sem esta lista, porque fecharMes() é INSERT IGNORE e a linha
        // reaberta já ocupa o UNIQUE (usuario_id, mes_referencia) — ele tenta e
        // não faz nada. Descobri isso testando a mutação: tirar a lista não
        // quebrou teste nenhum. Ela fica por dois motivos. Primeiro, dizer a
        // intenção em vez de depender de um efeito colateral de outra regra:
        // trocar aquele INSERT IGNORE por um upsert, que é uma melhoria
        // plausível para "recalcular ao fechar", destrancaria o mês reaberto
        // sem que ninguém percebesse. Segundo, sem ela o serviço refaz aquela
        // consulta de totais para cada mês reaberto em TODA requisição, para
        // jogar o resultado fora.
        $comRegistro = array_merge($fechados, $this->mesesReabertos($userId));

        // 1) Completa os lançamentos fixos de cada mês ainda em aberto.
        $mes = $inicio;
        for ($i = 0; $i < self::MAXIMO_DE_MESES && $mes <= $mesAtual; $i++) {
            if (!in_array($mes->format('Y-m'), $fechados, true)) {
                $this->gerarFixosDoMes($userId, $mes);
            }
            $mes = $mes->modify('+1 month');
        }

        // 2) Só depois fecha os meses vencidos, agora com os fixos no lugar.
        $mes = $inicio;
        for ($i = 0; $i < self::MAXIMO_DE_MESES && $mes < $mesAtual; $i++) {
            if (!in_array($mes->format('Y-m'), $comRegistro, true)) {
                $this->fecharMes($userId, $mes);
            }
            $mes = $mes->modify('+1 month');
        }
    }

    /** Mês do primeiro movimento do usuário: lançamento ou despesa fixa cadastrada. */
    private function primeiroMesRelevante(int $userId): ?string
    {
        $statement = $this->pdo->prepare(
            "SELECT MIN(mes) FROM (
                SELECT MIN(DATE_FORMAT(data_competencia, '%Y-%m')) AS mes
                  FROM lancamentos WHERE usuario_id = ?
                UNION ALL
                SELECT MIN(DATE_FORMAT(criado_em, '%Y-%m'))
                  FROM despesas_fixas WHERE usuario_id = ?
             ) AS origens"
        );
        $statement->execute([$userId, $userId]);
        $mes = $statement->fetchColumn();

        return is_string($mes) && $mes !== '' ? $mes : null;
    }

    /**
     * Fecha um mês agora, a pedido, recalculando tudo.
     *
     * Apaga o retrato velho antes de tirar o novo: fecharMes() é INSERT
     * IGNORE, então com a linha antiga de pé ele não faria nada e o mês
     * continuaria com os números de antes da reabertura.
     *
     * Em transação porque entre apagar e inserir o mês fica sem registro — e
     * é justamente aí que ele estaria de novo ao alcance do fechamento
     * automático de outra requisição.
     */
    public function refecharMes(int $userId, string $mes): void
    {
        $this->pdo->beginTransaction();

        try {
            $apaga = $this->pdo->prepare(
                'DELETE FROM historico_mensal WHERE usuario_id = ? AND mes_referencia = ?'
            );
            $apaga->execute([$userId, $mes]);

            $this->fecharMes($userId, new DateTimeImmutable($mes . '-01'));
            $this->pdo->commit();
        } catch (\Throwable $erro) {
            $this->pdo->rollBack();

            throw $erro;
        }
    }

    /**
     * Meses com retrato VALENDO. O reaberto não entra: ele não está fechado.
     *
     * @return list<string>
     */
    private function mesesFechados(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT mes_referencia FROM historico_mensal
              WHERE usuario_id = ? AND reaberto_em IS NULL'
        );
        $statement->execute([$userId]);

        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /** @return list<string> */
    private function mesesReabertos(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT mes_referencia FROM historico_mensal
              WHERE usuario_id = ? AND reaberto_em IS NOT NULL'
        );
        $statement->execute([$userId]);

        return array_values(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Lança as despesas fixas ativas naquele mês.
     *
     * A duplicata é barrada pelo UNIQUE (despesa_fixa_id, data_competencia) —
     * garantia do banco, não mais um SELECT antes do INSERT que o rename de uma
     * despesa conseguia furar.
     *
     * Vale registrar a limitação: como não guardamos histórico de alteração de
     * valor, um mês atrasado é gerado com o valor ATUAL da despesa fixa.
     */
    private function gerarFixosDoMes(int $userId, DateTimeImmutable $mes): void
    {
        $fimDoMes = $mes->modify('last day of this month');

        $fixas = $this->pdo->prepare(
            'SELECT id, categoria_id, descricao, valor, dia_vencimento
               FROM despesas_fixas
              WHERE usuario_id = ? AND ativo = 1 AND criado_em <= ?'
        );
        $fixas->execute([$userId, $fimDoMes->format('Y-m-d') . ' 23:59:59']);

        $insere = $this->pdo->prepare(
            "INSERT IGNORE INTO lancamentos
                (usuario_id, categoria_id, despesa_fixa_id, descricao, valor, tipo, data_competencia)
             VALUES (?, ?, ?, ?, ?, 'gasto', ?)"
        );

        foreach ($fixas->fetchAll() as $fixa) {
            $dia = min((int) $fixa['dia_vencimento'], (int) $fimDoMes->format('d'));
            $data = $mes->setDate((int) $mes->format('Y'), (int) $mes->format('m'), $dia);

            $insere->execute([
                $userId,
                $fixa['categoria_id'],
                $fixa['id'],
                $fixa['descricao'],
                $fixa['valor'],
                $data->format('Y-m-d'),
            ]);
        }
    }

    /**
     * Fecha o mês gravando os totais no histórico.
     *
     * Tudo é calculado em SQL, em DECIMAL, e nenhum valor passa por float no
     * PHP antes de ser gravado. Antes o total e o saldo eram somados em PHP e
     * só então persistidos — com DECIMAL(12,2) nas colunas o resultado batia na
     * prática, mas é dinheiro que fica guardado, então não há motivo para
     * deixar o float no caminho.
     *
     * O INSERT IGNORE mais o UNIQUE (usuario_id, mes_referencia) é o que
     * garante que fechar duas vezes não duplique nem recalcule o mês.
     */
    private function fecharMes(int $userId, DateTimeImmutable $mes): void
    {
        $inicio = $mes->format('Y-m-01');
        $fim = $mes->modify('last day of this month')->format('Y-m-d');

        $insere = $this->pdo->prepare(
            "INSERT IGNORE INTO historico_mensal
                (usuario_id, mes_referencia, total_gastos_fixos, total_gastos_variaveis,
                 total_gastos, renda_no_mes, saldo, status)
             SELECT ?, ?, t.fixos, t.variaveis, t.fixos + t.variaveis, t.renda,
                    t.renda - (t.fixos + t.variaveis),
                    CASE WHEN t.renda - (t.fixos + t.variaveis) >= 0 THEN 'positivo' ELSE 'negativo' END
               FROM (
                    SELECT
                        COALESCE((SELECT SUM(CASE WHEN c.tipo = 'fixo' THEN l.valor ELSE 0 END)
                                    FROM lancamentos l
                                    JOIN categorias c ON c.id = l.categoria_id
                                   WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                                     AND l.data_competencia BETWEEN ? AND ?), 0) AS fixos,
                        COALESCE((SELECT SUM(CASE WHEN c.tipo = 'variavel' THEN l.valor ELSE 0 END)
                                    FROM lancamentos l
                                    JOIN categorias c ON c.id = l.categoria_id
                                   WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                                     AND l.data_competencia BETWEEN ? AND ?), 0) AS variaveis,
                        COALESCE((SELECT valor FROM rendas
                                   WHERE usuario_id = ? AND vigente_desde <= ?
                                   ORDER BY vigente_desde DESC, id DESC LIMIT 1), 0) AS renda
               ) AS t"
        );

        $insere->execute([
            $userId, $mes->format('Y-m'),
            $userId, $inicio, $fim,
            $userId, $inicio, $fim,
            $userId, $fim,
        ]);
    }
}

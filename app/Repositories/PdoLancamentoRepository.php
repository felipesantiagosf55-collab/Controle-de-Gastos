<?php
declare(strict_types=1);

namespace App\Repositories;

use PDO;

/** Só a tabela `lancamentos`. Regras que cruzam tabelas ficam nos serviços. */
final class PdoLancamentoRepository
{
    public function __construct(private readonly PDO $pdo) {}

    /**
     * Gastos do mês, com id, origem e a cor da categoria para o dashboard.
     *
     * @return list<array<string, mixed>>
     */
    public function doMes(int $userId, string $mes): array
    {
        $statement = $this->pdo->prepare(
            // COALESCE: a lista mostra o dia em que a compra aconteceu. Numa
            // fatura importada esse dia pode ser de outro mês que não o da
            // página — e está certo: "comprei em 03/01, conta em dezembro".
            // data_compra vai junto, crua, porque quem edita precisa saber
            // qual das duas datas está mexendo.
            "SELECT l.id, l.descricao,
                    COALESCE(l.data_compra, l.data_competencia) AS data,
                    l.data_compra, l.data_competencia, l.valor,
                    l.despesa_fixa_id, l.categoria_id,
                    c.nome AS categoria, c.tipo AS categoria_tipo, c.cor AS categoria_cor
               FROM lancamentos l
               JOIN categorias c ON c.id = l.categoria_id
              WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                AND l.data_competencia >= ?
                AND l.data_competencia < DATE_ADD(?, INTERVAL 1 MONTH)
              ORDER BY l.data_competencia DESC, l.id DESC"
        );
        $statement->execute([$userId, $mes . '-01', $mes . '-01']);

        return array_values($statement->fetchAll());
    }

    /**
     * Todos os lançamentos do usuário, para exportar.
     *
     * Traz o nome e o tipo da categoria porque um arquivo exportado precisa
     * se explicar sozinho: `categoria_id = 7` não diz nada fora do banco.
     *
     * Em ordem crescente, ao contrário do dashboard: quem abre um extrato numa
     * planilha lê do começo do período para o fim.
     *
     * @return list<array<string, mixed>>
     */
    public function paraExportar(int $userId, ?string $de = null, ?string $ate = null): array
    {
        // Duas datas: "data" é o dia da compra, que é o que uma pessoa procura
        // numa planilha, e mes_competencia diz em que mês aquilo pesou. Sem a
        // segunda, uma fatura exportada teria linhas de 03/01 dentro do
        // período de dezembro sem nada explicando por quê.
        // O FILTRO continua na competência: exportar "2026" é exportar o que
        // contou em 2026, não o que foi comprado em 2026.
        $sql = "SELECT COALESCE(l.data_compra, l.data_competencia) AS data,
                       l.data_competencia AS mes_competencia, l.tipo, c.nome AS categoria,
                       c.tipo AS categoria_tipo, l.descricao, l.valor,
                       l.despesa_fixa_id IS NOT NULL AS de_despesa_fixa
                  FROM lancamentos l
                  JOIN categorias c ON c.id = l.categoria_id
                 WHERE l.usuario_id = ?";
        $parametros = [$userId];

        if ($de !== null) {
            $sql .= ' AND l.data_competencia >= ?';
            $parametros[] = $de;
        }

        if ($ate !== null) {
            $sql .= ' AND l.data_competencia <= ?';
            $parametros[] = $ate;
        }

        $statement = $this->pdo->prepare($sql . ' ORDER BY l.data_competencia, l.id');
        $statement->execute($parametros);

        return array_values($statement->fetchAll());
    }

    /**
     * Os anos em que há lançamento, do mais novo para o mais velho.
     *
     * @return list<int>
     */
    public function anosComLancamento(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT DISTINCT YEAR(data_competencia) AS ano
               FROM lancamentos WHERE usuario_id = ? ORDER BY ano DESC'
        );
        $statement->execute([$userId]);

        return array_values(array_map(intval(...), $statement->fetchAll(\PDO::FETCH_COLUMN)));
    }

    /**
     * O INSERT ... SELECT é o que prende a categoria ao dono: categoria de
     * outro usuário, ou que não seja variável, insere zero linhas em vez de
     * criar o gasto. Por isso o retorno importa a quem importa em lote.
     */
    /**
     * @param string      $data       mês em que o gasto conta (data_competencia)
     * @param string|null $dataCompra dia real da compra, quando difere do mês
     *                                em que ela pesa — o caso da fatura de
     *                                cartão. NULL no lançamento comum, onde as
     *                                duas datas são a mesma coisa.
     */
    public function adicionarGasto(
        int $userId,
        int $categoria,
        string $descricao,
        float $valor,
        string $data,
        ?string $dataCompra = null,
        ?int $cartaoId = null
    ): bool {
        $statement = $this->pdo->prepare(
            "INSERT INTO lancamentos
                 (usuario_id, categoria_id, cartao_id, descricao, valor, tipo, data_competencia, data_compra)
             SELECT ?, id, ?, ?, ?, 'gasto', ?, ? FROM categorias WHERE id = ? AND tipo = 'variavel' AND usuario_id = ?"
        );
        $statement->execute([$userId, $cartaoId, $descricao, $valor, $data, $dataCompra, $categoria, $userId]);

        return $statement->rowCount() > 0;
    }

    /**
     * Chaves "data|descrição|valor" que o usuário já tem no período.
     *
     * É assim que a importação reconhece o que já entrou: sem isso, reenviar
     * o mesmo arquivo dobraria todos os gastos, calado.
     *
     * @return array<string, true>
     */
    public function chavesNoPeriodo(int $userId, string $de, string $ate): array
    {
        $statement = $this->pdo->prepare(
            // A chave é a data REAL da compra, não a competência. Depois que o
            // mês passou a ser escolhido no arquivo inteiro, toda linha de uma
            // fatura divide a mesma competência: por competência, duas compras
            // de dias diferentes com mesma descrição e mesmo valor (dois cafés
            // no mesmo lugar) viravam "duplicada" e uma delas sumia calada.
            //
            // Os dois ramos do OR, em vez de COALESCE no WHERE: assim cada um
            // usa o seu índice. COALESCE(...) BETWEEN força varredura.
            "SELECT CONCAT_WS('|', COALESCE(data_compra, data_competencia), descricao, CAST(valor AS CHAR)) AS chave
               FROM lancamentos
              WHERE usuario_id = ? AND tipo = 'gasto'
                AND ((data_compra IS NOT NULL AND data_compra BETWEEN ? AND ?)
                  OR (data_compra IS NULL AND data_competencia BETWEEN ? AND ?))"
        );
        $statement->execute([$userId, $de, $ate, $de, $ate]);

        $chaves = [];
        foreach ($statement->fetchAll(\PDO::FETCH_COLUMN) as $chave) {
            $chaves[(string) $chave] = true;
        }

        return $chaves;
    }

    /**
     * O mês do lançamento mais antigo, "AAAA-MM", ou null se não há nenhum.
     *
     * Serve para a navegação do painel saber onde parar: sem isto o botão
     * "mês anterior" caminharia para trás indefinidamente, abrindo mês vazio
     * atrás de mês vazio, e o usuário não teria como saber que chegou ao fim.
     */
    public function primeiroMes(int $userId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT MIN(data_competencia) FROM lancamentos WHERE usuario_id = ?'
        );
        $statement->execute([$userId]);
        $data = $statement->fetchColumn();

        return is_string($data) && $data !== '' ? substr($data, 0, 7) : null;
    }

    /**
     * A categoria do último gasto que o usuário lançou à mão.
     *
     * Sai do banco, e não da sessão, de propósito: "a categoria que usei por
     * último" é um fato que o banco já conhece. Tirando dele, a sugestão
     * sobrevive ao logout e acompanha a pessoa para outro aparelho, sem coluna
     * nova nem estado de sessão para manter em dia.
     *
     * `despesa_fixa_id IS NULL` porque o lançamento gerado por despesa fixa não
     * foi uma escolha de ninguém: sugerir "Aluguel" só porque o mês virou
     * atrapalharia justamente quem está lançando a compra do mercado.
     */
    public function ultimaCategoriaUsada(int $userId): ?int
    {
        $statement = $this->pdo->prepare(
            "SELECT l.categoria_id
               FROM lancamentos l
               JOIN categorias c ON c.id = l.categoria_id
              WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                AND l.despesa_fixa_id IS NULL AND c.tipo = 'variavel'
                AND c.arquivada = 0
              ORDER BY l.id DESC
              LIMIT 1"
        );
        $statement->execute([$userId]);
        $id = $statement->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Um gasto variável editável.
     *
     * Exclui de propósito os gerados por despesa fixa (`despesa_fixa_id`
     * preenchido): esses se editam na tela de despesas fixas. Traz
     * `mes_fechado` para o controller recusar mexer em mês já no histórico.
     *
     * @return array<string, mixed>|null
     */
    public function acharGastoVariavel(int $userId, int $id): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT l.id, l.categoria_id, l.descricao, l.valor, l.data_competencia,
                    l.data_compra,
                    COALESCE(l.data_compra, l.data_competencia) AS data,
                    DATE_FORMAT(l.data_competencia, '%Y-%m') AS mes,
                    EXISTS (
                        SELECT 1 FROM historico_mensal h
                         WHERE h.usuario_id = l.usuario_id
                           AND h.mes_referencia = DATE_FORMAT(l.data_competencia, '%Y-%m')
                    ) AS mes_fechado
               FROM lancamentos l
               JOIN categorias c ON c.id = l.categoria_id
              WHERE l.id = ? AND l.usuario_id = ? AND l.tipo = 'gasto'
                AND l.despesa_fixa_id IS NULL AND c.tipo = 'variavel'"
        );
        $statement->execute([$id, $userId]);

        return $statement->fetch() ?: null;
    }

    /**
     * Editar mexe na data que a pessoa está VENDO, que é a da lista.
     *
     * No lançamento comum (data_compra NULL) essa data é a competência, e nada
     * muda em relação a antes. Na linha vinda de fatura é a data da compra — e
     * então é ela que se corrige, deixando a competência onde está. Sem essa
     * distinção, arrumar o dia de uma compra mudaria calado o mês em que ela
     * pesa, e o total de dezembro mudaria porque alguém corrigiu um dia.
     *
     * Trocar o lançamento de mês não é trabalho deste formulário.
     */
    public function atualizarGasto(int $userId, int $id, int $categoria, string $descricao, float $valor, string $data): bool
    {
        $statement = $this->pdo->prepare(
            // ATENÇÃO à ordem do SET: no UPDATE do MySQL as atribuições valem
            // da esquerda para a direita e cada uma enxerga as anteriores já
            // aplicadas. A primeira linha abaixo lê l.data_compra para decidir,
            // e só escreve em data_competencia; a segunda ainda lê o valor
            // ORIGINAL de data_compra. Inverter as duas quebraria isso.
            "UPDATE lancamentos l
               JOIN categorias c ON c.id = ? AND c.tipo = 'variavel' AND c.usuario_id = l.usuario_id
                SET l.categoria_id = c.id, l.descricao = ?, l.valor = ?,
                    l.data_competencia = IF(l.data_compra IS NULL, ?, l.data_competencia),
                    l.data_compra      = IF(l.data_compra IS NULL, NULL, ?)
              WHERE l.id = ? AND l.usuario_id = ? AND l.despesa_fixa_id IS NULL"
        );
        $statement->execute([$categoria, $descricao, $valor, $data, $data, $id, $userId]);

        return $statement->rowCount() > 0;
    }

    public function excluirGasto(int $userId, int $id): bool
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM lancamentos WHERE id = ? AND usuario_id = ? AND despesa_fixa_id IS NULL'
        );
        $statement->execute([$id, $userId]);

        return $statement->rowCount() > 0;
    }

    // --- lançamentos que pertencem a uma despesa fixa ------------------------
    // Vivem aqui porque a tabela é esta; quem decide quando chamá-los é o
    // DespesaFixaService.

    /** Reflete nome, valor e categoria da despesa fixa nos meses ainda abertos. */
    public function sincronizarComDespesaFixa(int $userId, int $despesaFixaId, int $categoria, string $descricao, float $valor): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE lancamentos l
                SET l.categoria_id = ?, l.descricao = ?, l.valor = ?
              WHERE l.despesa_fixa_id = ? AND l.usuario_id = ?
                AND NOT EXISTS (
                    SELECT 1 FROM historico_mensal h
                     WHERE h.usuario_id = l.usuario_id
                       AND h.mes_referencia = DATE_FORMAT(l.data_competencia, '%Y-%m')
                )"
        );
        $statement->execute([$categoria, $descricao, $valor, $despesaFixaId, $userId]);
    }

    /** Apaga os lançamentos da despesa fixa em meses abertos; fechados ficam. */
    public function excluirDaDespesaFixaEmMesesAbertos(int $userId, int $despesaFixaId): void
    {
        $statement = $this->pdo->prepare(
            "DELETE l FROM lancamentos l
              WHERE l.despesa_fixa_id = ? AND l.usuario_id = ?
                AND NOT EXISTS (
                    SELECT 1 FROM historico_mensal h
                     WHERE h.usuario_id = l.usuario_id
                       AND h.mes_referencia = DATE_FORMAT(l.data_competencia, '%Y-%m')
                )"
        );
        $statement->execute([$despesaFixaId, $userId]);
    }

    // --- agregados para gráfico ---------------------------------------------

    /**
     * Total gasto por cartão no mês, do maior para o menor.
     *
     * O LEFT JOIN é de propósito, e o `nome` nulo também: o que foi digitado à
     * mão, e o que veio de um cartão depois excluído, entram como um grupo sem
     * nome em vez de ficarem de fora. Uma divisão que não soma o total do mês
     * é pior que nenhuma — a pessoa procuraria o dinheiro que falta.
     *
     * Esse grupo sem nome vai sempre por último, mesmo sendo o maior. Num
     * bloco chamado "gasto por cartão", quem lê compara cartão com cartão; o
     * resto liderando a lista atrapalharia essa leitura. Descobri a questão
     * errando o teste do cartão apagado, onde o resto vira a maior faixa.
     *
     * @return list<array{nome: string|null, total: float}>
     */
    public function totaisPorCartao(int $userId, string $mes): array
    {
        $statement = $this->pdo->prepare(
            "SELECT c.nome, SUM(l.valor) AS total
               FROM lancamentos l
          LEFT JOIN cartoes c ON c.id = l.cartao_id
              WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                AND l.data_competencia >= ?
                AND l.data_competencia < DATE_ADD(?, INTERVAL 1 MONTH)
              GROUP BY c.id, c.nome
             HAVING total > 0
              ORDER BY (c.nome IS NULL), total DESC"
        );
        $statement->execute([$userId, $mes . '-01', $mes . '-01']);

        return array_values(array_map(
            static fn (array $linha): array => [
                'nome' => $linha['nome'] === null ? null : (string) $linha['nome'],
                'total' => (float) $linha['total'],
            ],
            $statement->fetchAll()
        ));
    }

    /**
     * Total gasto por categoria no mês, do maior para o menor.
     *
     * @return list<array{nome: string, cor: string, total: float}>
     */
    public function totaisPorCategoria(int $userId, string $mes): array
    {
        $statement = $this->pdo->prepare(
            "SELECT c.nome, c.cor, SUM(l.valor) AS total
               FROM lancamentos l
               JOIN categorias c ON c.id = l.categoria_id
              WHERE l.usuario_id = ? AND l.tipo = 'gasto'
                AND l.data_competencia >= ?
                AND l.data_competencia < DATE_ADD(?, INTERVAL 1 MONTH)
              GROUP BY c.id, c.nome, c.cor
             HAVING total > 0
              ORDER BY total DESC"
        );
        $statement->execute([$userId, $mes . '-01', $mes . '-01']);

        return array_values(array_map(
            static fn (array $linha): array => [
                'nome' => (string) $linha['nome'],
                'cor' => (string) $linha['cor'],
                'total' => (float) $linha['total'],
            ],
            $statement->fetchAll()
        ));
    }

    /**
     * Total gasto em cada mês a partir de uma data, indexado por 'YYYY-MM'.
     *
     * @return array<string, float>
     */
    public function totalPorMesDesde(int $userId, string $desde): array
    {
        $statement = $this->pdo->prepare(
            "SELECT DATE_FORMAT(data_competencia, '%Y-%m') AS mes, SUM(valor) AS total
               FROM lancamentos
              WHERE usuario_id = ? AND tipo = 'gasto' AND data_competencia >= ?
              GROUP BY mes"
        );
        $statement->execute([$userId, $desde]);

        $totais = [];
        foreach ($statement->fetchAll() as $linha) {
            $totais[(string) $linha['mes']] = (float) $linha['total'];
        }

        return $totais;
    }
}

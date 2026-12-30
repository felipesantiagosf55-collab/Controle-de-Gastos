-- Liga cada lançamento gerado à despesa fixa que o originou.
--
-- Antes o vínculo era feito comparando usuario_id + categoria_id + descricao.
-- Isso quebrava de três formas: duas despesas fixas com mesma descrição e
-- categoria viravam uma só (editar uma reescrevia o lançamento da outra,
-- excluir uma apagava os dois), renomear uma despesa fazia a checagem de
-- duplicata falhar e o gasto ser lançado duas vezes no mês, e não havia como
-- saber de qual despesa fixa um lançamento veio.
--
-- ON DELETE SET NULL de propósito: ao excluir uma despesa fixa, os lançamentos
-- de meses já fechados continuam existindo (o histórico não pode mudar), só
-- perdem o vínculo.
ALTER TABLE lancamentos
    ADD COLUMN despesa_fixa_id BIGINT UNSIGNED NULL AFTER categoria_id,
    ADD INDEX lancamentos_despesa_fixa_mes (despesa_fixa_id, data_competencia),
    ADD CONSTRAINT lancamentos_despesa_fixa_fk
        FOREIGN KEY (despesa_fixa_id) REFERENCES despesas_fixas(id) ON DELETE SET NULL;

-- Backfill dos lançamentos que já existem, usando a regra antiga.
-- MIN(id) resolve o caso ambíguo de forma determinística: havendo duas despesas
-- fixas idênticas, os lançamentos antigos ficam com a mais antiga.
-- Gastos variáveis não são afetados: a categoria deles é de tipo 'variavel' e
-- nunca casa com a de uma despesa fixa.
UPDATE lancamentos l
JOIN (
    SELECT usuario_id, categoria_id, descricao, MIN(id) AS despesa_id
    FROM despesas_fixas
    GROUP BY usuario_id, categoria_id, descricao
) d ON d.usuario_id = l.usuario_id
   AND d.categoria_id = l.categoria_id
   AND d.descricao = l.descricao
SET l.despesa_fixa_id = d.despesa_id
WHERE l.tipo = 'gasto'
  AND l.despesa_fixa_id IS NULL;

-- A garantia de "um lançamento por despesa fixa por competência" passa a ser do
-- banco, não mais de um SELECT antes do INSERT. Em MySQL o UNIQUE permite
-- vários NULL, então gastos variáveis seguem livres.
--
-- Se esta linha falhar, o banco já tinha lançamentos duplicados criados pelo bug
-- do rename. Liste-os antes de decidir o que apagar:
--   SELECT despesa_fixa_id, data_competencia, COUNT(*) FROM lancamentos
--   WHERE despesa_fixa_id IS NOT NULL
--   GROUP BY 1,2 HAVING COUNT(*) > 1;
ALTER TABLE lancamentos
    ADD UNIQUE KEY lancamentos_fixa_competencia_unique (despesa_fixa_id, data_competencia);

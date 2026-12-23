-- Transforma "categoria" em categoria de verdade.
--
-- Até aqui o sistema tinha TRÊS categorias no total — 'Fixos', 'Variáveis' e
-- 'Salário' — compartilhadas por todo mundo. Na prática "categoria" era só um
-- rótulo de tipo: não existia Mercado, Transporte, Moradia. Agora cada usuário
-- tem as suas, com cor própria, e pode criar e arquivar as que quiser.

-- 1. Dono, cor e arquivamento.
ALTER TABLE categorias
    ADD COLUMN usuario_id INT UNSIGNED NULL AFTER id,
    ADD COLUMN cor CHAR(7) NOT NULL DEFAULT '#6b7280' AFTER tipo,
    ADD COLUMN arquivada TINYINT(1) NOT NULL DEFAULT 0 AFTER cor;

-- 2. A unicidade global dá lugar à unicidade por usuário (adicionada no passo 6).
ALTER TABLE categorias DROP INDEX categorias_nome_tipo_unique;

-- 3. Cada usuário recebe uma cópia das categorias globais que existiam.
INSERT INTO categorias (usuario_id, nome, tipo, cor, arquivada)
SELECT u.id, c.nome, c.tipo, c.cor, c.arquivada
  FROM usuarios u
 CROSS JOIN categorias c
 WHERE c.usuario_id IS NULL;

-- 4. Lançamentos e despesas fixas passam a apontar para a cópia do próprio dono.
UPDATE lancamentos l
  JOIN categorias antiga ON antiga.id = l.categoria_id AND antiga.usuario_id IS NULL
  JOIN categorias nova   ON nova.usuario_id = l.usuario_id
                        AND nova.nome = antiga.nome AND nova.tipo = antiga.tipo
   SET l.categoria_id = nova.id;

UPDATE despesas_fixas d
  JOIN categorias antiga ON antiga.id = d.categoria_id AND antiga.usuario_id IS NULL
  JOIN categorias nova   ON nova.usuario_id = d.usuario_id
                        AND nova.nome = antiga.nome AND nova.tipo = antiga.tipo
   SET d.categoria_id = nova.id;

-- 5. As globais ficaram órfãs. (A FK é RESTRICT: se algo ainda apontasse para
--    elas, esta linha falharia em vez de deixar dado inconsistente passar.)
DELETE FROM categorias WHERE usuario_id IS NULL;

-- 6. Dono passa a ser obrigatório.
ALTER TABLE categorias
    MODIFY COLUMN usuario_id INT UNSIGNED NOT NULL,
    ADD CONSTRAINT categorias_usuario_fk
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    ADD UNIQUE KEY categorias_usuario_nome_tipo (usuario_id, nome, tipo);

-- 7. Conjunto padrão para quem já tinha conta. As cores saem da paleta
--    categórica validada para daltonismo; INSERT IGNORE evita colidir com o
--    que o passo 3 já clonou (por exemplo 'Salário').
INSERT IGNORE INTO categorias (usuario_id, nome, tipo, cor)
SELECT u.id, padrao.nome, padrao.tipo, padrao.cor FROM usuarios u CROSS JOIN (
    SELECT 'Moradia'          AS nome, 'fixo'     AS tipo, '#257de0' AS cor
    UNION ALL SELECT 'Contas de casa',   'fixo',     '#6a4ce2'
    UNION ALL SELECT 'Assinaturas',      'fixo',     '#ee7fac'
    UNION ALL SELECT 'Mercado',          'variavel', '#00b894'
    UNION ALL SELECT 'Transporte',       'variavel', '#f47230'
    UNION ALL SELECT 'Alimentação fora', 'variavel', '#f2a600'
    UNION ALL SELECT 'Saúde',            'variavel', '#ec4647'
    UNION ALL SELECT 'Lazer',            'variavel', '#008a17'
    UNION ALL SELECT 'Outros',           'variavel', '#6b7280'
    UNION ALL SELECT 'Salário',          'receita',  '#008a17'
) AS padrao;

-- 8. 'Fixos' e 'Variáveis' nunca foram categorias de verdade, eram o tipo
--    disfarçado. Some com elas para quem nunca as usou; quem tem lançamento
--    nelas as mantém, para não quebrar o histórico.
UPDATE categorias c
   SET c.arquivada = 1
 WHERE c.nome IN ('Fixos', 'Variáveis')
   AND NOT EXISTS (SELECT 1 FROM lancamentos l WHERE l.categoria_id = c.id)
   AND NOT EXISTS (SELECT 1 FROM despesas_fixas d WHERE d.categoria_id = c.id);

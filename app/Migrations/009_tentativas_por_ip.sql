-- Bloqueio de tentativas por (conta, IP), substituindo o contador que ficava
-- na própria linha do usuário.
--
-- O contador em `usuarios` tinha um efeito colateral sério: quem soubesse o
-- e-mail errava cinco senhas e trancava o dono por 15 minutos, quantas vezes
-- quisesse. A proteção da conta virava uma forma de atacá-la.
--
-- Com a chave em (usuario_id, ip), o bloqueio pertence ao IP que o mereceu: o
-- dono, vindo de outro lugar, nunca é trancado pelo erro de um terceiro.
--
-- O preço é real e vale dizer: quem tiver muitos IPs ganha cinco tentativas em
-- cada um. Mas quem tem muitos IPs já derrotava o bloqueio por conta — usava-o
-- justamente para trancar o dono. Trocamos uma negação de serviço garantida
-- por um limite mais fraco, e esse é o lado certo da troca.
--
-- O IP fica em claro. Um SHA-256 de IPv4 se quebra por força bruta em
-- segundos, então "hash" aqui seria privacidade de fachada; preferimos
-- guardar pouco e apagar cedo (ver limparAntigas no repositório).
--
-- Sem IF NOT EXISTS / IF EXISTS: o MigrationRunner registra o que já aplicou,
-- então nada roda duas vezes — e "DROP COLUMN IF EXISTS" nem existe no
-- MySQL 8, onde esta migração também precisa valer.
CREATE TABLE tentativas_login (
    usuario_id    INT UNSIGNED     NOT NULL,
    -- 45 caracteres: o maior IPv6 em texto, inclusive na forma com IPv4 dentro.
    ip            VARCHAR(45)      NOT NULL,
    tentativas    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate DATETIME         NULL,
    atualizado_em DATETIME         NOT NULL,
    PRIMARY KEY (usuario_id, ip),
    FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    -- A limpeza varre por data; sem este índice ela faria varredura completa.
    INDEX (atualizado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- As colunas antigas saem. São contadores transitórios, sem valor histórico, e
-- deixá-las seria pior que apagá-las: quem lesse o código depois não saberia
-- qual das duas contagens vale.
ALTER TABLE usuarios DROP COLUMN tentativas_login;
ALTER TABLE usuarios DROP COLUMN bloqueado_ate;

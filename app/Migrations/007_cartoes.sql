-- Cartões de crédito, para saber quando a fatura fecha.
--
-- O cartão é só o calendário: nome, dia em que fecha e dia em que vence.
-- Nada de número do cartão, bandeira ou limite — isso é dado sensível que o
-- sistema não precisa guardar para responder "a fatura já fechou?".
--
-- Os dias são do MÊS, não datas: um cartão que fecha todo dia 5 tem
-- dia_fechamento = 5 para sempre. A data concreta de cada ciclo é calculada
-- na hora, porque ela muda de mês para mês (dia 31 não existe em fevereiro).

CREATE TABLE cartoes (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario_id     INT UNSIGNED NOT NULL,
    nome           VARCHAR(60) NOT NULL,
    dia_fechamento TINYINT UNSIGNED NOT NULL,
    dia_vencimento TINYINT UNSIGNED NOT NULL,
    ativo          TINYINT(1) NOT NULL DEFAULT 1,
    criado_em      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT cartoes_usuario_fk
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,

    -- Dois cartões com o mesmo nome na mesma conta não dá: o nome é como o
    -- usuário os distingue na tela.
    UNIQUE KEY cartoes_usuario_nome (usuario_id, nome),

    -- O banco também segura a faixa, não só o PHP. Um dia 0 ou 32 aqui viraria
    -- uma data inválida silenciosa lá na frente.
    CONSTRAINT cartoes_dia_fechamento_valido CHECK (dia_fechamento BETWEEN 1 AND 31),
    CONSTRAINT cartoes_dia_vencimento_valido CHECK (dia_vencimento BETWEEN 1 AND 31)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

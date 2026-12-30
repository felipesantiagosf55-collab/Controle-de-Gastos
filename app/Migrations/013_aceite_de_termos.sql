-- Prova de consentimento (LGPD, art. 8º, §1º: cabe ao controlador provar que
-- o consentimento foi obtido).
--
-- Guarda o e-mail junto do usuario_id de propósito: o id sozinho não diz nada
-- depois, e é o e-mail que identifica quem aceitou no dia.
--
-- ON DELETE CASCADE, e não SET NULL: quando a pessoa apaga a conta, não sobra
-- dado nenhum dela para o qual este consentimento sirva de base legal. Guardar
-- o e-mail de uma conta excluída, em nome de provar um consentimento que já não
-- autoriza nada, seria reter dado pessoal sem finalidade -- exatamente o que o
-- art. 16 manda não fazer.
CREATE TABLE aceites_de_termos (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id INT UNSIGNED NOT NULL,
    email      VARCHAR(255) NOT NULL,
    versao     VARCHAR(20)  NOT NULL,
    ip         VARCHAR(45)  NOT NULL,
    aceito_em  DATETIME     NOT NULL,
    CONSTRAINT aceites_usuario_fk
        FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    INDEX aceites_usuario_idx (usuario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

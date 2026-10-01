CREATE TABLE IF NOT EXISTS rendas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 valor DECIMAL(12,2) NOT NULL,
 vigente_desde DATE NOT NULL,
 criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
 INDEX rendas_usuario_vigencia (usuario_id, vigente_desde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS despesas_fixas (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 categoria_id INT UNSIGNED NOT NULL,
 descricao VARCHAR(255) NOT NULL,
 valor DECIMAL(12,2) NOT NULL,
 dia_vencimento TINYINT UNSIGNED NOT NULL,
 ativo TINYINT(1) NOT NULL DEFAULT 1,
 criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
 FOREIGN KEY (categoria_id) REFERENCES categorias(id) ON DELETE RESTRICT,
 INDEX despesas_fixas_usuario_ativo (usuario_id, ativo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS historico_mensal (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 usuario_id INT UNSIGNED NOT NULL,
 mes_referencia CHAR(7) NOT NULL,
 total_gastos_fixos DECIMAL(12,2) NOT NULL DEFAULT 0,
 total_gastos_variaveis DECIMAL(12,2) NOT NULL DEFAULT 0,
 total_gastos DECIMAL(12,2) NOT NULL DEFAULT 0,
 renda_no_mes DECIMAL(12,2) NOT NULL DEFAULT 0,
 saldo DECIMAL(12,2) NOT NULL DEFAULT 0,
 status ENUM('positivo','negativo') NOT NULL,
 fechado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
 UNIQUE KEY historico_usuario_mes (usuario_id, mes_referencia),
 INDEX historico_mes (mes_referencia)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

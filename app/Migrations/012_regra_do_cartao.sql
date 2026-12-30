-- Com qual salário cada cartão é pago, e de qual cartão veio cada lançamento.
--
-- Até aqui, o mês de uma fatura importada saía de um palpite sobre o conteúdo
-- do arquivo: o mês onde estavam a maioria das compras. Acerta na maior parte
-- das vezes e erra sem avisar, porque a resposta certa não está no arquivo --
-- está em como a pessoa paga aquele cartão.
--
-- Os dois casos reais que motivaram isto:
--
--   Nubank, fecha dia 14, pago com o salário do mês em que fechou.
--     A fatura que fecha em 14/12 conta em dezembro.  -> mes_do_fechamento
--
--   Mercado Pago, fecha dia 05, pago com o salário do mês anterior.
--     A fatura que fecha em 05/01 conta em dezembro.  -> mes_anterior
--
-- mes_seguinte existe para quem paga a fatura que fechou em dezembro já com o
-- salário de janeiro. São as três posições possíveis em relação ao mês do
-- fechamento, e um ENUM diz isso no banco melhor que -1, 0 e 1.
ALTER TABLE cartoes
    ADD COLUMN competencia ENUM('mes_anterior', 'mes_do_fechamento', 'mes_seguinte')
        NOT NULL DEFAULT 'mes_do_fechamento' AFTER dia_vencimento;

-- De qual cartão veio o lançamento. NULL para o que foi digitado à mão.
--
-- ON DELETE SET NULL, e não CASCADE: a confirmação de excluir cartão promete
-- que "os lançamentos importados dele continuam", e com CASCADE apagar um
-- cartão levaria junto meses de gasto já conferido. O vínculo some, o
-- dinheiro gasto fica.
ALTER TABLE lancamentos ADD COLUMN cartao_id INT UNSIGNED NULL AFTER categoria_id;

ALTER TABLE lancamentos
    ADD CONSTRAINT lancamentos_cartao_fk
        FOREIGN KEY (cartao_id) REFERENCES cartoes(id) ON DELETE SET NULL;

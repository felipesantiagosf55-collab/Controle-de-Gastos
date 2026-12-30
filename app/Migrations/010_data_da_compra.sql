-- A data da compra, separada do mês em que ela conta.
--
-- Até aqui lancamentos tinha UMA data, data_competencia, fazendo dois
-- trabalhos: quando o gasto aconteceu e em que mês ele pesa. Para pix e
-- dinheiro é a mesma coisa. Para fatura de cartão não é, e é isso que esta
-- coluna separa.
--
-- O caso que obrigou a mudança: um cartão que fecha dia 05 é pago com o
-- salário do mês anterior. A fatura que fecha em 05/01 traz compras de 06/12
-- a 05/01, e todas elas são pagas com o salário de dezembro. Gravando a data
-- de cada compra como competência, a mesma fatura caía rachada em dois meses
-- e nenhum dos dois batia com o que saiu do bolso.
--
-- Agora: data_competencia é o mês em que o gasto conta, data_compra é o dia
-- em que ele aconteceu. NULL quando são a mesma coisa, que é o caso de todo
-- lançamento digitado à mão -- por isso a coluna é anulável e não tem valor
-- padrão, em vez de repetir data_competencia em cada linha já existente.
ALTER TABLE lancamentos ADD COLUMN data_compra DATE NULL AFTER data_competencia;

-- A importação procura duplicata pela data REAL da compra, não pela
-- competência, e varre uma faixa de datas a cada arquivo. Sem este índice
-- essa varredura passa a ser sequencial na tabela inteira.
CREATE INDEX lancamentos_data_compra ON lancamentos (usuario_id, data_compra);

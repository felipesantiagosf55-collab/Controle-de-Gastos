-- Token do feed de calendário. Fica no usuário, não numa tabela à parte: é um
-- por conta, e um por conta não merece tabela.
--
-- NULL = o usuário nunca gerou o link. Gerar de saída para todo mundo criaria
-- uma URL secreta válida que ninguém pediu e ninguém sabe que existe.
--
-- UNIQUE porque o token é a credencial inteira: a busca é por ele, sem usuário
-- junto, e duas contas com o mesmo valor serviriam a conta errada.
ALTER TABLE usuarios ADD COLUMN IF NOT EXISTS token_agenda CHAR(64) NULL UNIQUE AFTER senha;

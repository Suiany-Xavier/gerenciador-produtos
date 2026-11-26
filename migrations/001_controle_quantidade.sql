-- Execute uma única vez em bancos criados antes do controle de quantidade.
-- Os produtos existentes são preservados e recebem os dois valores como zero.
--   mysql -u root -p gerenciador_produtos < migrations/001_controle_quantidade.sql

ALTER TABLE produtos
    ADD COLUMN quantidade INT UNSIGNED NOT NULL DEFAULT 0 AFTER preco,
    ADD COLUMN estoque_minimo INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantidade;

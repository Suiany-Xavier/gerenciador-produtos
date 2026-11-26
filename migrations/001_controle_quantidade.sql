-- Execute uma única vez em bancos criados antes do controle de quantidade.
-- Os produtos existentes são preservados e recebem os dois valores como zero.
USE gerenciador_produtos;

ALTER TABLE produtos
    ADD COLUMN quantidade INT UNSIGNED NOT NULL DEFAULT 0 AFTER preco,
    ADD COLUMN estoque_minimo INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantidade;

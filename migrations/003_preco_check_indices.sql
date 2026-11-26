-- Execute uma única vez em bancos criados antes desta versão, já com o banco selecionado:
--   mysql -u root -p gerenciador_produtos < migrations/003_preco_check_indices.sql
--
-- 1. Troca DECIMAL UNSIGNED (descontinuado no MySQL 8.0.17+) por uma regra CHECK equivalente.
-- 2. Adiciona índices usados pelas ordenações por data de cadastro e por preço.
-- Os dados existentes são preservados.
ALTER TABLE produtos
    MODIFY preco DECIMAL(10, 2) NOT NULL,
    ADD CONSTRAINT chk_produtos_preco CHECK (preco >= 0),
    ADD INDEX idx_produtos_criado_em (criado_em),
    ADD INDEX idx_produtos_preco (preco);

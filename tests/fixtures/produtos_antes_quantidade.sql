-- Estrutura anterior à migração 001; fixture independente do schema atual.
USE gerenciador_produtos;
DROP TABLE produtos;
CREATE TABLE produtos (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    descricao TEXT NOT NULL,
    preco DECIMAL(10, 2) UNSIGNED NOT NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    atualizado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_produtos_nome (nome)
) ENGINE=InnoDB;
INSERT INTO produtos (id, nome, descricao, preco, criado_em, atualizado_em)
VALUES (7, 'Caderno legado', 'Descrição preservada', 12.50, '2026-01-01 12:00:00', '2026-01-02 12:00:00');

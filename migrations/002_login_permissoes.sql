-- Execute uma única vez, já com o banco selecionado:
--   mysql -u root -p gerenciador_produtos < migrations/002_login_permissoes.sql

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('consulta', 'editor', 'admin') NOT NULL DEFAULT 'consulta',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    versao_sessao INT UNSIGNED NOT NULL DEFAULT 1,
    tentativas INT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate DATETIME NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

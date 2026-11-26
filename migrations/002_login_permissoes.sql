-- Execute uma única vez, já com o banco selecionado:
--   mysql -u root -p gerenciador_produtos < migrations/002_login_permissoes.sql
-- Mesma estrutura da tabela usuarios em database.sql.

CREATE TABLE IF NOT EXISTS usuarios (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nome VARCHAR(120) NOT NULL,
    email VARCHAR(190) NOT NULL,
    senha_hash VARCHAR(255) NOT NULL,
    perfil ENUM('consulta', 'editor', 'admin') NOT NULL DEFAULT 'consulta',
    ativo TINYINT(1) NOT NULL DEFAULT 1,
    -- Incrementada ao mudar perfil, senha ou situação: invalida as sessões abertas.
    versao_sessao INT UNSIGNED NOT NULL DEFAULT 1,
    -- Controle de bloqueio após senhas incorretas (horário em UTC).
    tentativas INT UNSIGNED NOT NULL DEFAULT 0,
    bloqueado_ate DATETIME NULL,
    criado_em TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuarios_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

<?php

declare(strict_types=1);

/**
 * Cria o primeiro administrador. Uso:
 *   php scripts/criar-admin.php "Nome" "email@example.com"
 * A senha é pedida no terminal (ou lida de ESTOQUE_ADMIN_PASSWORD).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/autenticacao.php';
require_once __DIR__ . '/../src/usuarios.php';
require_once __DIR__ . '/lib/terminal.php';
if ($argc !== 3) {
    falhar('Uso: php scripts/criar-admin.php "Nome" "email@example.com"');
}
$senha = getenv('ESTOQUE_ADMIN_PASSWORD');
if ($senha === false) {
    fwrite(STDOUT, 'Senha do administrador (mínimo 12 caracteres): ');
    $senha = lerLinhaTerminal(true) ?? '';
}
$dados = ['nome' => trim($argv[1]), 'email' => strtolower(trim($argv[2])), 'perfil' => 'admin', 'senha' => $senha];
$erros = validarDadosUsuario($dados);
if ($erros) {
    falhar(implode("\n", $erros));
}
try {
    $pdo = conectarBanco();
    if (!$pdo->query("SELECT GET_LOCK('estoque_primeiro_admin', 10)")->fetchColumn()) {
        throw new RuntimeException('Não foi possível bloquear a criação.');
    }
    try {
        if ((int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")->fetchColumn() > 0) {
            falhar('Já existe um administrador. Use a tela de usuários para criar outros acessos.');
        }
        $stmt = $pdo->prepare(
            "INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (:nome, :email, :senha, 'admin')"
        );
        $stmt->execute(['nome' => $dados['nome'], 'email' => $dados['email'], 'senha' => hashSenha($senha)]);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('estoque_primeiro_admin')");
    }
    fwrite(STDOUT, "Administrador criado. Acesse login.php para entrar.\n");
} catch (PDOException $erro) {
    falhar("Não foi possível criar o administrador.\n" . explicarErroBanco($erro, [
        1146 => 'A tabela usuarios não existe: aplique migrations/002_login_permissoes.sql.',
        1054 => 'A tabela usuarios está desatualizada: aplique as migrações.',
        1062 => 'Esse e-mail já está cadastrado.',
    ]));
} catch (Throwable $erro) {
    falhar('Não foi possível criar o administrador: ' . get_class($erro) . ': ' . $erro->getMessage());
}

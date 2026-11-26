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
if ($argc !== 3) {
    fwrite(STDERR, "Uso: php scripts/criar-admin.php \"Nome\" \"email@example.com\"\n");
    exit(1);
}
$senha = getenv('ESTOQUE_ADMIN_PASSWORD');
if ($senha === false) {
    fwrite(STDOUT, 'Senha do administrador (mínimo 12 caracteres): ');
    $ocultar = stream_isatty(STDIN) && PHP_OS_FAMILY !== 'Windows' && is_callable('shell_exec');
    if ($ocultar) {
        shell_exec('stty -echo');
    }
    try {
        $senha = rtrim(fgets(STDIN) ?: '', "\r\n");
    } finally {
        if ($ocultar) {
            shell_exec('stty echo');
        }
        fwrite(STDOUT, "\n");
    }
}
$dados = ['nome' => trim($argv[1]), 'email' => strtolower(trim($argv[2])), 'perfil' => 'admin', 'senha' => $senha];
$erros = validarDadosUsuario($dados);
if ($erros) {
    fwrite(STDERR, implode("\n", $erros) . "\n");
    exit(1);
}
try {
    $pdo = conectarBanco();
    if (!$pdo->query("SELECT GET_LOCK('estoque_primeiro_admin', 10)")->fetchColumn()) {
        throw new RuntimeException('Não foi possível bloquear a criação.');
    }
    try {
        if ((int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin'")->fetchColumn() > 0) {
            fwrite(STDERR, "Já existe um administrador. Use a tela de usuários para criar outros acessos.\n");
            exit(1);
        }
        $stmt = $pdo->prepare(
            "INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (:nome, :email, :senha, 'admin')"
        );
        $stmt->execute(['nome' => $dados['nome'], 'email' => $dados['email'], 'senha' => hashSenha($senha)]);
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('estoque_primeiro_admin')");
    }
    fwrite(STDOUT, "Administrador criado. Acesse login.php para entrar.\n");
} catch (Throwable $erro) {
    fwrite(STDERR, "Não foi possível criar o administrador. "
        . "Verifique o banco, a migração e se o e-mail já está cadastrado.\n");
    exit(1);
}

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
} catch (PDOException $erro) {
    // A mensagem do driver não contém senhas; parâmetros SQL e stack trace não são exibidos.
    $dicas = [
        1044 => 'O usuário do banco não tem acesso a DB_NAME: confira DB_USER e as permissões (GRANT).',
        1045 => 'Usuário ou senha do banco recusados: confira DB_USER/DB_PASSWORD '
            . '(variáveis exportadas no shell têm prioridade sobre o .env).',
        1049 => 'O banco DB_NAME não existe: importe database.sql.',
        1146 => 'A tabela usuarios não existe: aplique migrations/002_login_permissoes.sql.',
        1054 => 'A tabela usuarios está desatualizada: aplique as migrações.',
        1062 => 'Esse e-mail já está cadastrado.',
        2002 => 'Servidor MySQL inacessível: confira se ele está rodando e DB_HOST/DB_PORT.',
    ];
    $codigo = $erro->errorInfo[1] ?? null;
    fwrite(STDERR, "Não foi possível criar o administrador.\n"
        . ($dicas[$codigo] ?? 'Erro no banco.') . "\n"
        . 'Detalhe: ' . $erro->getMessage() . "\n");
    exit(1);
} catch (Throwable $erro) {
    fwrite(STDERR, 'Não foi possível criar o administrador: ' . get_class($erro) . ': ' . $erro->getMessage() . "\n");
    exit(1);
}

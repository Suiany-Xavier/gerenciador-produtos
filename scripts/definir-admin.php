<?php

declare(strict_types=1);

/**
 * Cria um administrador ou redefine a senha de um usuário existente, pelo terminal.
 * Uso:
 *   php scripts/definir-admin.php
 *
 * Pede e-mail e senha (com confirmação). Se o e-mail já existir, redefine a senha,
 * promove a conta a admin, reativa e desbloqueia, e encerra as sessões abertas dela.
 * Se não existir, pede também o nome e cria a conta como admin.
 * A conexão usa as variáveis DB_* do .env (config/database.php).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../src/autenticacao.php';
require_once __DIR__ . '/../src/usuarios.php';

function perguntar(string $rotulo, bool $oculto = false): string
{
    fwrite(STDOUT, $rotulo);
    $ocultar = $oculto && stream_isatty(STDIN) && PHP_OS_FAMILY !== 'Windows' && is_callable('shell_exec');
    if ($ocultar) {
        shell_exec('stty -echo');
    }
    try {
        $linha = fgets(STDIN);
    } finally {
        if ($ocultar) {
            shell_exec('stty echo');
            fwrite(STDOUT, "\n");
        }
    }
    if ($linha === false) {
        fwrite(STDERR, "\nEntrada encerrada. Nada foi alterado.\n");
        exit(1);
    }
    return rtrim($linha, "\r\n");
}

function falhar(string $mensagem): never
{
    fwrite(STDERR, $mensagem . "\n");
    exit(1);
}

// 1. E-mail
$email = strtolower(trim(perguntar('E-mail do administrador: ')));
if ($erro = validarEmailUsuario($email)) {
    falhar($erro);
}

// 2. Senha (mesmas regras da tela de usuários) e confirmação
$senha = perguntar('Senha (mínimo 12 caracteres, até 72 bytes): ', true);
if ($erro = validarSenha($senha)) {
    falhar($erro);
}
if (!hash_equals($senha, perguntar('Confirme a senha: ', true))) {
    falhar('As senhas não conferem. Nada foi alterado.');
}

// 3. Conexão via .env
try {
    $pdo = conectarBanco();
} catch (Throwable $erro) {
    falhar('Não foi possível conectar ao banco. Confira DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASSWORD no .env.');
}

try {
    $stmt = $pdo->prepare('SELECT id, nome, perfil, ativo FROM usuarios WHERE email = :email');
    $stmt->execute(['email' => $email]);
    $existente = $stmt->fetch();

    if ($existente) {
        $situacao = $existente['perfil'] . ($existente['ativo'] ? ', ativo' : ', inativo');
        fwrite(STDOUT, "Usuário encontrado: {$existente['nome']} ({$situacao}).\n");
        $resposta = strtolower(trim(perguntar('Redefinir a senha e tornar esta conta administradora ativa? [s/N] ')));
        if ($resposta !== 's' && $resposta !== 'sim') {
            falhar('Cancelado. Nada foi alterado.');
        }
        // Incrementar versao_sessao derruba as sessões abertas com a senha antiga.
        $stmt = $pdo->prepare(
            "UPDATE usuarios
                SET senha_hash = :senha, perfil = 'admin', ativo = 1,
                    tentativas = 0, bloqueado_ate = NULL, versao_sessao = versao_sessao + 1
              WHERE id = :id"
        );
        $stmt->execute(['senha' => hashSenha($senha), 'id' => $existente['id']]);
        fwrite(STDOUT, "Senha redefinida. A conta agora é administradora e está ativa.\n");
    } else {
        $nome = trim(perguntar('E-mail não cadastrado. Nome do novo administrador: '));
        if ($erro = validarNomeUsuario($nome)) {
            falhar($erro);
        }
        criarUsuarioPdo($pdo, $nome, $email, $senha);
        fwrite(STDOUT, "Administrador criado.\n");
    }
    fwrite(STDOUT, "Acesse login.php e entre com {$email}.\n");
} catch (PDOException $erro) {
    falhar(emailDuplicado($erro)
        ? 'Esse e-mail acabou de ser cadastrado por outro processo. Rode o script de novo.'
        : 'Erro no banco. Confira se as migrações foram aplicadas (tabela usuarios).');
}

function criarUsuarioPdo(PDO $pdo, string $nome, string $email, string $senha): void
{
    $stmt = $pdo->prepare(
        "INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (:nome, :email, :senha, 'admin')"
    );
    $stmt->execute(['nome' => $nome, 'email' => $email, 'senha' => hashSenha($senha)]);
}

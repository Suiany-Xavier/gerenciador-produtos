<?php
declare(strict_types=1);

function hashSenha(string $senha): string
{
    return password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
}

function perfis(): array
{
    return ['consulta' => 'Consulta', 'editor' => 'Editor', 'admin' => 'Administrador'];
}

function pode(string $perfil, string $acao): bool
{
    return match ($acao) {
        'consultar', 'exportar' => in_array($perfil, ['consulta', 'editor', 'admin'], true),
        'editar' => in_array($perfil, ['editor', 'admin'], true),
        'excluir', 'usuarios', 'backup' => $perfil === 'admin',
        default => false,
    };
}

function usuarioAtual(): ?array
{
    static $consultado = false;
    static $usuario = null;
    if ($consultado) {
        return $usuario;
    }
    $auth = $_SESSION['auth'] ?? null;
    if (!is_array($auth)) {
        $consultado = true;
        return null;
    }
    if (time() - ($auth['atividade'] ?? 0) > 1800 || time() - ($auth['inicio'] ?? 0) > 28800) {
        $_SESSION = [];
        $consultado = true;
        return null;
    }
    $stmt = db()->prepare('SELECT id, nome, email, perfil, ativo, versao_sessao FROM usuarios WHERE id = :id');
    $stmt->execute(['id' => $auth['id']]);
    $registro = $stmt->fetch();
    if (!$registro || !$registro['ativo'] || (int) $registro['versao_sessao'] !== (int) $auth['versao']) {
        $_SESSION = [];
    } else {
        $usuario = $registro;
        $_SESSION['auth']['atividade'] = time();
    }
    $consultado = true;
    return $usuario;
}

function exigirPermissao(string $acao): array
{
    try {
        $usuario = usuarioAtual();
    } catch (PDOException $erro) {
        registrarFalhaBanco($erro, 'verificar_sessao');
        exibirFalhaBanco('Não foi possível verificar seu acesso. Aguarde um momento e tente novamente.');
    }
    if (!$usuario) {
        redirecionar('login.php');
    }
    if (!pode($usuario['perfil'], $acao)) {
        http_response_code(403);
        $usuarioLogado = $usuario;
        $tituloPagina = 'Acesso negado';
        require __DIR__ . '/header.php';
        echo '<div class="alert alert-error" role="alert">Você não tem permissão para realizar esta ação.</div><a class="button button-secondary" href="index.php">Voltar à lista</a>';
        require __DIR__ . '/footer.php';
        exit;
    }
    return $usuario;
}

function autenticar(string $email, string $senha): bool
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT * FROM usuarios WHERE email = :email FOR UPDATE');
        $stmt->execute(['email' => $email]);
        $usuario = $stmt->fetch();
        // Executa a verificação de hash mesmo para e-mails inexistentes.
        $hash = $usuario['senha_hash'] ?? '$2y$12$LUqg8Kxzu5YzG/atbenBF./ETtDzlLax5V2lsoKII3WXHc.BfXqgi';
        $correta = password_verify($senha, $hash);
        $bloqueado = $usuario && $usuario['bloqueado_ate'] !== null && strtotime($usuario['bloqueado_ate'] . ' UTC') > time();
        if (!$usuario || !$usuario['ativo'] || $bloqueado || !$correta) {
            if ($usuario && !$bloqueado && $usuario['ativo']) {
                $stmt = $pdo->prepare('UPDATE usuarios SET tentativas = IF(bloqueado_ate IS NOT NULL, 1, tentativas + 1), bloqueado_ate = IF(tentativas >= 5, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE), NULL) WHERE id = :id');
                $stmt->execute(['id' => $usuario['id']]);
            }
            $pdo->commit();
            return false;
        }
        $stmt = $pdo->prepare('UPDATE usuarios SET tentativas = 0, bloqueado_ate = NULL, senha_hash = :hash WHERE id = :id');
        $stmt->execute(['id' => $usuario['id'], 'hash' => password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]) ? hashSenha($senha) : $hash]);
        $pdo->commit();
        session_regenerate_id(true);
        $_SESSION = ['auth' => ['id' => (int) $usuario['id'], 'versao' => (int) $usuario['versao_sessao'], 'inicio' => time(), 'atividade' => time()]];
        return true;
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

function validarDadosUsuario(array $dados, bool $senhaObrigatoria = true): array
{
    $erros = [];
    if (!is_string($dados['nome'] ?? null) || trim($dados['nome']) === '' || !mb_check_encoding($dados['nome'], 'UTF-8') || mb_strlen(trim($dados['nome']), 'UTF-8') > 120) {
        $erros[] = 'Informe um nome com até 120 caracteres.';
    }
    if (!is_string($dados['email'] ?? null) || strlen($dados['email']) > 190 || !filter_var($dados['email'], FILTER_VALIDATE_EMAIL)) {
        $erros[] = 'Informe um e-mail válido com até 190 caracteres.';
    }
    if (!is_string($dados['perfil'] ?? null) || !isset(perfis()[$dados['perfil']])) {
        $erros[] = 'Selecione um perfil válido.';
    }
    $senha = $dados['senha'] ?? '';
    if (!is_string($senha) || (($senhaObrigatoria || $senha !== '') && (mb_strlen($senha, 'UTF-8') < 12 || strlen($senha) > 72 || str_contains($senha, "\0") || !mb_check_encoding($senha, 'UTF-8')))) {
        $erros[] = 'Use uma senha com pelo menos 12 caracteres e até 72 bytes.';
    }
    return $erros;
}

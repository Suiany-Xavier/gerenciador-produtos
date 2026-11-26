<?php

declare(strict_types=1);

const SESSAO_INATIVIDADE_MAXIMA = 1800; // 30 minutos
const SESSAO_DURACAO_MAXIMA = 28800;    // 8 horas
const LOGIN_TENTATIVAS_MAXIMAS = 5;
const LOGIN_BLOQUEIO_MINUTOS = 15;

// Hash usado quando o e-mail não existe, para que a resposta leve o mesmo tempo.
const HASH_FICTICIO = '$2y$12$LUqg8Kxzu5YzG/atbenBF./ETtDzlLax5V2lsoKII3WXHc.BfXqgi';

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

/**
 * Usuário da sessão atual, conferido no banco a cada requisição
 * (perfil, situação e versão da sessão). Retorna null se a sessão expirou ou foi revogada.
 */
function usuarioAtual(): ?array
{
    static $consultado = false;
    static $usuario = null;
    if ($consultado) {
        return $usuario;
    }
    $consultado = true;

    $auth = $_SESSION['auth'] ?? null;
    if (!is_array($auth)) {
        return null;
    }
    $agora = time();
    if (
        $agora - ($auth['atividade'] ?? 0) > SESSAO_INATIVIDADE_MAXIMA
        || $agora - ($auth['inicio'] ?? 0) > SESSAO_DURACAO_MAXIMA
    ) {
        $_SESSION = [];
        return null;
    }
    $stmt = db()->prepare('SELECT id, nome, email, perfil, ativo, versao_sessao FROM usuarios WHERE id = :id');
    $stmt->execute(['id' => $auth['id']]);
    $registro = $stmt->fetch();
    if (!$registro || !$registro['ativo'] || (int) $registro['versao_sessao'] !== (int) $auth['versao']) {
        $_SESSION = [];
        return null;
    }
    $usuario = $registro;
    $_SESSION['auth']['atividade'] = $agora;
    return $usuario;
}

/** Exige login e permissão para a ação; caso contrário redireciona ao login ou responde 403. */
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
        exibirPaginaErro(403, 'Acesso negado', 'Você não tem permissão para realizar esta ação.', $usuario);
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
        $hash = $usuario['senha_hash'] ?? HASH_FICTICIO;
        $correta = password_verify($senha, $hash);
        $bloqueado = $usuario && $usuario['bloqueado_ate'] !== null
            && strtotime($usuario['bloqueado_ate'] . ' UTC') > time();

        if (!$usuario || !$usuario['ativo'] || $bloqueado || !$correta) {
            if ($usuario && !$bloqueado && $usuario['ativo']) {
                registrarTentativaFalha($pdo, (int) $usuario['id']);
            }
            $pdo->commit();
            return false;
        }

        $novoHash = password_needs_rehash($hash, PASSWORD_BCRYPT, ['cost' => 12]) ? hashSenha($senha) : $hash;
        $stmt = $pdo->prepare(
            'UPDATE usuarios SET tentativas = 0, bloqueado_ate = NULL, senha_hash = :hash WHERE id = :id'
        );
        $stmt->execute(['id' => $usuario['id'], 'hash' => $novoHash]);
        $pdo->commit();

        session_regenerate_id(true);
        $_SESSION = ['auth' => [
            'id' => (int) $usuario['id'],
            'versao' => (int) $usuario['versao_sessao'],
            'inicio' => time(),
            'atividade' => time(),
        ]];
        return true;
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

/** Conta a falha; na quinta seguida, bloqueia a conta por 15 minutos. */
function registrarTentativaFalha(PDO $pdo, int $id): void
{
    // No MySQL, o SET de uma linha é aplicado da esquerda para a direita:
    // bloqueado_ate já enxerga o novo valor de tentativas.
    $stmt = $pdo->prepare(
        'UPDATE usuarios
         SET tentativas = IF(bloqueado_ate IS NOT NULL, 1, tentativas + 1),
             bloqueado_ate = IF(tentativas >= :maximo, DATE_ADD(UTC_TIMESTAMP(), INTERVAL :minutos MINUTE), NULL)
         WHERE id = :id'
    );
    $stmt->execute(['id' => $id, 'maximo' => LOGIN_TENTATIVAS_MAXIMAS, 'minutos' => LOGIN_BLOQUEIO_MINUTOS]);
}

function encerrarSessao(): void
{
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $cookie['path'],
        'domain' => $cookie['domain'],
        'secure' => $cookie['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

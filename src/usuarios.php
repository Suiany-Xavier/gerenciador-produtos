<?php

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Validação
// ---------------------------------------------------------------------------

function validarNomeUsuario(mixed $nome): ?string
{
    $valido = is_string($nome) && trim($nome) !== '' && mb_check_encoding($nome, 'UTF-8')
        && mb_strlen(trim($nome), 'UTF-8') <= 120;
    return $valido ? null : 'Informe um nome com até 120 caracteres.';
}

function validarEmailUsuario(mixed $email): ?string
{
    $valido = is_string($email) && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL);
    return $valido ? null : 'Informe um e-mail válido com até 190 caracteres.';
}

function validarPerfil(mixed $perfil): ?string
{
    return is_string($perfil) && isset(perfis()[$perfil]) ? null : 'Selecione um perfil válido.';
}

/** Senha: 12+ caracteres e até 72 bytes (limite do bcrypt). Vazia é aceita se não for obrigatória. */
function validarSenha(mixed $senha, bool $obrigatoria = true): ?string
{
    if (is_string($senha) && $senha === '' && !$obrigatoria) {
        return null;
    }
    $valida = is_string($senha) && mb_check_encoding($senha, 'UTF-8') && mb_strlen($senha, 'UTF-8') >= 12
        && strlen($senha) <= 72 && !str_contains($senha, "\0");
    return $valida ? null : 'Use uma senha com pelo menos 12 caracteres e até 72 bytes.';
}

/** @return list<string> mensagens de erro (vazio = válido) */
function validarDadosUsuario(array $dados, bool $senhaObrigatoria = true): array
{
    return array_values(array_filter([
        validarNomeUsuario($dados['nome'] ?? null),
        validarEmailUsuario($dados['email'] ?? null),
        validarPerfil($dados['perfil'] ?? null),
        validarSenha($dados['senha'] ?? '', $senhaObrigatoria),
    ]));
}

// ---------------------------------------------------------------------------
// Operações
// ---------------------------------------------------------------------------

function listarUsuarios(): array
{
    return db()->query('SELECT id, nome, email, perfil, ativo FROM usuarios ORDER BY nome, id')->fetchAll();
}

/** @throws PDOException com código de driver 1062 se o e-mail já existir */
function criarUsuario(string $nome, string $email, string $senha, string $perfil): void
{
    $stmt = db()->prepare(
        'INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (:nome, :email, :senha, :perfil)'
    );
    $stmt->execute(['nome' => $nome, 'email' => $email, 'senha' => hashSenha($senha), 'perfil' => $perfil]);
}

function emailDuplicado(PDOException $erro): bool
{
    return ($erro->errorInfo[1] ?? null) === 1062;
}

/**
 * Altera perfil, situação e (opcionalmente) a senha de outra conta.
 * Invalida as sessões dessa conta e garante que sempre reste um administrador ativo.
 *
 * @return list<string> erros de regra de negócio (vazio = salvo)
 */
function atualizarAcessoUsuario(int $id, string $perfil, string $ativo, string $novaSenha): array
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Serializa alterações de administradores para preservar ao menos um ativo.
        $pdo->query("SELECT id FROM usuarios WHERE perfil = 'admin' AND ativo = 1 ORDER BY id FOR UPDATE")
            ->fetchAll();
        $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id FOR UPDATE');
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetch()) {
            $pdo->rollBack();
            return ['Usuário não encontrado.'];
        }

        $sql = 'UPDATE usuarios SET perfil = :perfil, ativo = :ativo, versao_sessao = versao_sessao + 1,
                tentativas = 0, bloqueado_ate = NULL';
        $parametros = ['perfil' => $perfil, 'ativo' => $ativo, 'id' => $id];
        if ($novaSenha !== '') {
            $sql .= ', senha_hash = :senha';
            $parametros['senha'] = hashSenha($novaSenha);
        }
        $pdo->prepare($sql . ' WHERE id = :id')->execute($parametros);

        $adminsAtivos = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin' AND ativo = 1")
            ->fetchColumn();
        if ($adminsAtivos === 0) {
            $pdo->rollBack();
            return ['Mantenha pelo menos um administrador ativo.'];
        }
        $pdo->commit();
        return [];
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

/**
 * Troca a senha do próprio usuário após conferir a atual. Encerra as demais sessões.
 *
 * @return 'ok'|'senha_incorreta'|'acesso_mudou'
 */
function alterarPropriaSenha(array $usuario, string $senhaAtual, string $novaSenha): string
{
    $stmt = db()->prepare('SELECT senha_hash FROM usuarios WHERE id = :id');
    $stmt->execute(['id' => $usuario['id']]);
    $hash = $stmt->fetchColumn();
    if (!$hash || !password_verify($senhaAtual, $hash)) {
        return 'senha_incorreta';
    }
    // A condição em senha_hash e versao_sessao evita sobrescrever uma alteração concorrente.
    $stmt = db()->prepare(
        'UPDATE usuarios SET senha_hash = :nova, versao_sessao = versao_sessao + 1
         WHERE id = :id AND senha_hash = :anterior AND versao_sessao = :versao'
    );
    $stmt->execute([
        'nova' => hashSenha($novaSenha),
        'id' => $usuario['id'],
        'anterior' => $hash,
        'versao' => $usuario['versao_sessao'],
    ]);
    return $stmt->rowCount() === 1 ? 'ok' : 'acesso_mudou';
}

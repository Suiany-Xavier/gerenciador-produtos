<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('usuarios');
$erros = [];
$valoresUsuario = ['nome' => '', 'email' => '', 'perfil' => 'consulta'];
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        validarCsrf();
        $acao = $_POST['acao'] ?? '';
        if ($acao === 'criar') {
            foreach ($valoresUsuario as $campo => $valor) {
                $valoresUsuario[$campo] = is_string($_POST[$campo] ?? null) ? trim($_POST[$campo]) : '';
            }
            $valoresUsuario['email'] = strtolower($valoresUsuario['email']);
            $dados = $valoresUsuario + ['senha' => $_POST['senha'] ?? ''];
            $erros = validarDadosUsuario($dados);
            if (!$erros) {
                $stmt = db()->prepare('INSERT INTO usuarios (nome, email, senha_hash, perfil) VALUES (:nome, :email, :senha, :perfil)');
                $stmt->execute($valoresUsuario + ['senha' => hashSenha($dados['senha'])]);
            }
        } elseif ($acao === 'atualizar') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $perfil = $_POST['perfil'] ?? '';
            $ativo = $_POST['ativo'] ?? '';
            $senha = $_POST['senha'] ?? '';
            $erros = validarDadosUsuario(['nome' => 'Validação', 'email' => 'validacao@example.com', 'perfil' => $perfil, 'senha' => $senha], false);
            if (!$id || $id < 1 || $id === (int) $usuarioLogado['id'] || !in_array($ativo, ['0', '1'], true)) {
                $erros[] = 'Selecione outra conta e informe uma situação válida. Sua própria conta não pode ser alterada nesta tela.';
            }
            if (!$erros) {
                $pdo = db();
                $pdo->beginTransaction();
                try {
                    // Serializa alterações de administradores para preservar ao menos um ativo.
                    $pdo->query("SELECT id FROM usuarios WHERE perfil = 'admin' AND ativo = 1 ORDER BY id FOR UPDATE")->fetchAll();
                    $stmt = $pdo->prepare('SELECT id FROM usuarios WHERE id = :id FOR UPDATE');
                    $stmt->execute(['id' => $id]);
                    if (!$stmt->fetch()) {
                        $erros[] = 'Usuário não encontrado.';
                    } else {
                        $stmt = $pdo->prepare('UPDATE usuarios SET perfil = :perfil, ativo = :ativo, versao_sessao = versao_sessao + 1, tentativas = 0, bloqueado_ate = NULL' . ($senha !== '' ? ', senha_hash = :senha' : '') . ' WHERE id = :id');
                        $parametros = ['perfil' => $perfil, 'ativo' => $ativo, 'id' => $id];
                        if ($senha !== '') {
                            $parametros['senha'] = hashSenha($senha);
                        }
                        $stmt->execute($parametros);
                        if ((int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE perfil = 'admin' AND ativo = 1")->fetchColumn() === 0) {
                            $pdo->rollBack();
                            $erros[] = 'Mantenha pelo menos um administrador ativo.';
                        }
                    }
                    if ($pdo->inTransaction()) {
                        $pdo->commit();
                    }
                } catch (Throwable $erro) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    throw $erro;
                }
            }
        } else {
            $erros[] = 'Ação inválida.';
        }
        if (!$erros) {
            definirFlash('success', 'Usuário salvo com sucesso.');
            redirecionar('usuarios.php');
        }
    }
    $usuarios = db()->query('SELECT id, nome, email, perfil, ativo FROM usuarios ORDER BY nome, id')->fetchAll();
} catch (PDOException $erro) {
    if (($erro->errorInfo[1] ?? null) === 1062) {
        $erros[] = 'Este e-mail já está cadastrado.';
        try {
            $usuarios = db()->query('SELECT id, nome, email, perfil, ativo FROM usuarios ORDER BY nome, id')->fetchAll();
        } catch (PDOException $falha) {
            registrarFalhaBanco($falha, 'listar_usuarios');
            exibirFalhaBanco('Não foi possível carregar os usuários. Aguarde um momento e tente novamente.');
        }
    } else {
        registrarFalhaBanco($erro, 'gerenciar_usuarios');
        exibirFalhaBanco('Não foi possível concluir a gestão de usuários. Consulte a lista de usuários antes de repetir uma alteração.');
    }
}
$tituloPagina = 'Usuários';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading"><div><h1>Usuários e permissões.</h1><p class="page-subtitle">Crie acessos e controle quem pode alterar seu estoque.</p></div></section>
<?php if ($erros): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="panel form-panel">
    <div class="form-panel-heading"><h2>Novo usuário</h2></div>
    <form class="product-form" action="usuarios.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="acao" value="criar">
        <div class="field-group"><label for="usuario-nome">Nome</label><input class="text-input" id="usuario-nome" name="nome" required maxlength="120" value="<?= e($valoresUsuario['nome']) ?>"></div>
        <div class="field-group"><label for="usuario-email">E-mail</label><input class="text-input" id="usuario-email" name="email" type="email" required maxlength="190" autocomplete="off" value="<?= e($valoresUsuario['email']) ?>"></div>
        <div class="field-group"><label for="usuario-senha">Senha inicial</label><input class="text-input" id="usuario-senha" name="senha" type="password" required minlength="12" autocomplete="new-password"><small>Pelo menos 12 caracteres e até 72 bytes.</small></div>
        <div class="field-group"><label for="usuario-perfil">Perfil</label><select class="text-input" id="usuario-perfil" name="perfil"><?php foreach (perfis() as $perfil => $rotulo): ?><option value="<?= e($perfil) ?>" <?= $valoresUsuario['perfil'] === $perfil ? 'selected' : '' ?>><?= e($rotulo) ?></option><?php endforeach; ?></select><small>Consulta: visualizar. Editor: cadastrar e editar. Administrador: também excluir e gerenciar usuários.</small></div>
        <button class="button button-primary" type="submit">Criar usuário</button>
    </form>
</section>
<section class="panel users-panel"><div class="panel-heading"><h2>Acessos cadastrados</h2></div><div class="table-wrap"><table>
    <thead><tr><th>USUÁRIO</th><th>PERFIL E SITUAÇÃO</th><th>ALTERAR ACESSO</th></tr></thead><tbody>
    <?php foreach ($usuarios as $usuario): ?>
        <tr><td><strong><?= e($usuario['nome']) ?></strong><br><?= e($usuario['email']) ?></td><td><?= e(perfis()[$usuario['perfil']]) ?> · <?= $usuario['ativo'] ? 'Ativo' : 'Inativo' ?></td><td>
        <?php if ((int) $usuario['id'] === (int) $usuarioLogado['id']): ?>Sua conta<?php else: ?>
            <form class="user-access-form" action="usuarios.php" method="post">
                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="acao" value="atualizar"><input type="hidden" name="id" value="<?= (int) $usuario['id'] ?>">
                <select class="text-input" name="perfil" aria-label="Perfil de <?= e($usuario['nome']) ?>"><?php foreach (perfis() as $perfil => $rotulo): ?><option value="<?= e($perfil) ?>" <?= $usuario['perfil'] === $perfil ? 'selected' : '' ?>><?= e($rotulo) ?></option><?php endforeach; ?></select>
                <select class="text-input" name="ativo" aria-label="Situação de <?= e($usuario['nome']) ?>"><option value="1" <?= $usuario['ativo'] ? 'selected' : '' ?>>Ativo</option><option value="0" <?= !$usuario['ativo'] ? 'selected' : '' ?>>Inativo</option></select>
                <input class="text-input" type="password" name="senha" autocomplete="new-password" placeholder="Nova senha (opcional)" aria-label="Nova senha de <?= e($usuario['nome']) ?>">
                <button class="button button-secondary" type="submit">Salvar acesso</button>
            </form>
        <?php endif; ?></td></tr>
    <?php endforeach; ?>
</tbody></table></div></section>
<?php require __DIR__ . '/includes/footer.php'; ?>

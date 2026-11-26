<?php
/**
 * @var array $usuarioLogado
 * @var list<string> $erros
 * @var array $novoUsuario valores do formulário de criação
 * @var array $usuarios
 */
$opcoesPerfil = static function (string $selecionado): string {
    $html = '';
    foreach (perfis() as $perfil => $rotulo) {
        $html .= '<option value="' . e($perfil) . '"' . ($perfil === $selecionado ? ' selected' : '') . '>'
            . e($rotulo) . '</option>';
    }
    return $html;
};
?>
<section class="page-heading">
    <div>
        <h1>Usuários e permissões.</h1>
        <p class="page-subtitle">Crie acessos e controle quem pode alterar seu estoque.</p>
    </div>
</section>
<?php incluirTemplate('parciais/lista-erros', ['erros' => $erros]); ?>

<section class="panel form-panel">
    <div class="form-panel-heading"><h2>Novo usuário</h2></div>
    <form class="product-form" action="usuarios.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <input type="hidden" name="acao" value="criar">
        <div class="field-group">
            <label for="usuario-nome">Nome</label>
            <input class="text-input" id="usuario-nome" name="nome" required maxlength="120"
                   value="<?= e($novoUsuario['nome']) ?>">
        </div>
        <div class="field-group">
            <label for="usuario-email">E-mail</label>
            <input class="text-input" id="usuario-email" name="email" type="email" required maxlength="190"
                   autocomplete="off" value="<?= e($novoUsuario['email']) ?>">
        </div>
        <div class="field-group">
            <label for="usuario-senha">Senha inicial</label>
            <input class="text-input" id="usuario-senha" name="senha" type="password" required minlength="12"
                   autocomplete="new-password">
            <small>Pelo menos 12 caracteres e até 72 bytes.</small>
        </div>
        <div class="field-group">
            <label for="usuario-perfil">Perfil</label>
            <select class="text-input" id="usuario-perfil" name="perfil">
                <?= $opcoesPerfil($novoUsuario['perfil']) ?>
            </select>
            <small>
                Consulta: visualizar. Editor: cadastrar e editar. Administrador: também excluir e gerenciar usuários.
            </small>
        </div>
        <button class="button button-primary" type="submit">Criar usuário</button>
    </form>
</section>

<section class="panel users-panel">
    <div class="panel-heading"><h2>Acessos cadastrados</h2></div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>USUÁRIO</th><th>PERFIL E SITUAÇÃO</th><th>ALTERAR ACESSO</th></tr></thead>
            <tbody>
            <?php foreach ($usuarios as $usuario): ?>
                <tr>
                    <td><strong><?= e($usuario['nome']) ?></strong><br><?= e($usuario['email']) ?></td>
                    <td><?= e(perfis()[$usuario['perfil']]) ?> · <?= $usuario['ativo'] ? 'Ativo' : 'Inativo' ?></td>
                    <td>
                        <?php if ((int) $usuario['id'] === (int) $usuarioLogado['id']): ?>
                            Sua conta
                        <?php else: ?>
                            <form class="user-access-form" action="usuarios.php" method="post">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="acao" value="atualizar">
                                <input type="hidden" name="id" value="<?= (int) $usuario['id'] ?>">
                                <select class="text-input" name="perfil" aria-label="Perfil de <?= e($usuario['nome']) ?>">
                                    <?= $opcoesPerfil($usuario['perfil']) ?>
                                </select>
                                <select class="text-input" name="ativo" aria-label="Situação de <?= e($usuario['nome']) ?>">
                                    <option value="1"<?= $usuario['ativo'] ? ' selected' : '' ?>>Ativo</option>
                                    <option value="0"<?= !$usuario['ativo'] ? ' selected' : '' ?>>Inativo</option>
                                </select>
                                <input class="text-input" type="password" name="senha" autocomplete="new-password"
                                       placeholder="Nova senha (opcional)"
                                       aria-label="Nova senha de <?= e($usuario['nome']) ?>">
                                <button class="button button-secondary" type="submit">Salvar acesso</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

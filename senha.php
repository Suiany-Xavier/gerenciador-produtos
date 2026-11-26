<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('consultar');
$erros = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    $nova = $_POST['senha'] ?? '';
    $atual = $_POST['senha_atual'] ?? '';
    $erros = validarDadosUsuario($usuarioLogado + ['senha' => $nova]);
    if (!is_string($atual) || strlen($atual) > 72 || str_contains($atual, "\0")) {
        $erros[] = 'Informe sua senha atual.';
    }
    if (!$erros) {
        try {
            $stmt = db()->prepare('SELECT senha_hash FROM usuarios WHERE id = :id');
            $stmt->execute(['id' => $usuarioLogado['id']]);
            $hash = $stmt->fetchColumn();
            if (!$hash || !password_verify($atual, $hash)) {
                $erros[] = 'A senha atual está incorreta.';
            } else {
                $stmt = db()->prepare('UPDATE usuarios SET senha_hash = :nova, versao_sessao = versao_sessao + 1 WHERE id = :id AND senha_hash = :anterior AND versao_sessao = :versao');
                $stmt->execute(['nova' => hashSenha($nova), 'id' => $usuarioLogado['id'], 'anterior' => $hash, 'versao' => $usuarioLogado['versao_sessao']]);
                if ($stmt->rowCount() !== 1) {
                    $erros[] = 'Seu acesso mudou. Entre novamente para alterar a senha.';
                } else {
                    $_SESSION['auth']['versao']++;
                    session_regenerate_id(true);
                    unset($_SESSION['csrf_token']);
                    definirFlash('success', 'Senha alterada. As outras sessões foram encerradas.');
                    redirecionar('index.php');
                }
            }
        } catch (PDOException $erro) {
            registrarFalhaBanco($erro, 'alterar_senha');
            exibirFalhaBanco('Não foi possível confirmar a alteração da senha. Tente entrar novamente antes de repetir a operação.');
        }
    }
}
$tituloPagina = 'Alterar senha';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading"><h1>Alterar senha.</h1></section>
<?php if ($erros): ?><div class="alert alert-error" role="alert"><ul><?php foreach ($erros as $erro): ?><li><?= e($erro) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<section class="panel form-panel login-panel"><form class="product-form" action="senha.php" method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
    <div class="field-group"><label for="senha-atual">Senha atual</label><input class="text-input" id="senha-atual" name="senha_atual" type="password" required autocomplete="current-password"></div>
    <div class="field-group"><label for="senha-nova">Nova senha</label><input class="text-input" id="senha-nova" name="senha" type="password" required minlength="12" autocomplete="new-password"><small>Pelo menos 12 caracteres e até 72 bytes.</small></div>
    <button class="button button-primary" type="submit">Alterar senha</button>
</form></section>
<?php require __DIR__ . '/includes/footer.php'; ?>

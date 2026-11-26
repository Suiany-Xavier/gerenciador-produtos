<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$erroLogin = null;
$email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
try {
    if (usuarioAtual()) {
        redirecionar('index.php');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        validarCsrf();
        $senha = $_POST['senha'] ?? '';
        if (is_string($senha) && strlen($senha) <= 72 && !str_contains($senha, "\0") && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) && autenticar($email, $senha)) {
            redirecionar('index.php');
        }
        $erroLogin = 'Não foi possível entrar. Confira o e-mail e a senha. Após 5 tentativas incorretas, aguarde 15 minutos.';
    }
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'login');
    http_response_code(503);
    $erroLogin = 'Não foi possível acessar o serviço. Aguarde um momento e tente novamente.';
}
$tituloPagina = 'Entrar';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading"><div><h1>Entre na sua conta.</h1><p class="page-subtitle">Use o acesso fornecido pelo administrador.</p></div></section>
<?php if ($erroLogin): ?><div class="alert alert-error" role="alert"><?= e($erroLogin) ?></div><?php endif; ?>
<section class="panel form-panel login-panel">
    <form class="product-form" action="login.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="field-group"><label for="email">E-mail</label><input class="text-input" id="email" name="email" type="email" maxlength="190" required autocomplete="username" value="<?= e($email) ?>" autofocus></div>
        <div class="field-group"><label for="senha">Senha</label><input class="text-input" id="senha" name="senha" type="password" required autocomplete="current-password"></div>
        <button class="button button-primary" type="submit">Entrar</button>
    </form>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

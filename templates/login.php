<?php
/**
 * @var string $email
 * @var string|null $erroLogin
 */
?>
<section class="page-heading">
    <div>
        <h1>Entre na sua conta.</h1>
        <p class="page-subtitle">Use o acesso fornecido pelo administrador.</p>
    </div>
</section>
<?php if ($erroLogin): ?>
    <div class="alert alert-error" role="alert"><?= e($erroLogin) ?></div>
<?php endif; ?>
<section class="panel form-panel login-panel">
    <form class="product-form" action="login.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="field-group">
            <label for="email">E-mail</label>
            <input class="text-input" id="email" name="email" type="email" maxlength="190" required
                   autocomplete="username" value="<?= e($email) ?>" autofocus>
        </div>
        <div class="field-group">
            <label for="senha">Senha</label>
            <input class="text-input" id="senha" name="senha" type="password" required
                   autocomplete="current-password">
        </div>
        <button class="button button-primary" type="submit">Entrar</button>
    </form>
</section>

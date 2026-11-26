<?php
/** @var list<string> $erros */
?>
<section class="page-heading"><h1>Alterar senha.</h1></section>
<?php incluirTemplate('parciais/lista-erros', ['erros' => $erros]); ?>
<section class="panel form-panel login-panel">
    <form class="product-form" action="senha.php" method="post">
        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
        <div class="field-group">
            <label for="senha-atual">Senha atual</label>
            <input class="text-input" id="senha-atual" name="senha_atual" type="password" required
                   autocomplete="current-password">
        </div>
        <div class="field-group">
            <label for="senha-nova">Nova senha</label>
            <input class="text-input" id="senha-nova" name="senha" type="password" required minlength="12"
                   autocomplete="new-password">
            <small>Pelo menos 12 caracteres e até 72 bytes.</small>
        </div>
        <button class="button button-primary" type="submit">Alterar senha</button>
    </form>
</section>

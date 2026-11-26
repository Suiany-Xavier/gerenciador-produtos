<?php
/**
 * @var string $tituloPagina
 * @var string $mensagem
 * @var string|null $detalhe
 */
?>
<section class="page-heading">
    <div>
        <h1>Não foi possível concluir a operação.</h1>
        <?php if ($detalhe): ?><p class="page-subtitle"><?= e($detalhe) ?></p><?php endif; ?>
    </div>
</section>
<div class="alert alert-error" role="alert"><?= e($mensagem) ?></div>
<a class="button button-secondary" href="index.php">Voltar à lista</a>

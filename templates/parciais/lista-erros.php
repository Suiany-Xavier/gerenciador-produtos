<?php
/** @var list<string> $erros */
?>
<?php if ($erros): ?>
    <div class="alert alert-error" role="alert">
        <ul>
            <?php foreach ($erros as $erro): ?>
                <li><?= e($erro) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

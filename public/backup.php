<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/exportacao.php';

$usuarioLogado = exigirPermissao('backup');
exigirMetodo('GET', 'POST');

if (requisicaoPost()) {
    validarCsrf();
    enviarExportacao(
        'gerarBackup',
        'gerar_backup',
        'application/sql; charset=UTF-8',
        'backup-estoque-' . gmdate('Ymd-His') . 'Z.sql'
    );
}

renderizar('backup', [
    'tituloPagina' => 'Backup',
    'usuarioLogado' => $usuarioLogado,
]);

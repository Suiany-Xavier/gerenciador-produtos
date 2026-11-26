<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/exportacao.php';

exigirPermissao('exportar');
exigirMetodo('GET');

$filtros = lerFiltrosListagem($_GET);
enviarExportacao(
    static fn (PDO $pdo, $arquivo) => gerarCsv($pdo, $arquivo, $filtros),
    'exportar_csv',
    'text/csv; charset=UTF-8',
    'produtos-' . gmdate('Ymd-His') . 'Z.csv'
);

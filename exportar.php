<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/listagem.php';
require_once __DIR__ . '/includes/exportacao.php';
$usuarioLogado = exigirPermissao('exportar');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    exit('Método não permitido.');
}
$termo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$ordenacao = validarOrdenacao($_GET['ordenacao'] ?? null);
$arquivo = null;
try {
    $arquivo = arquivoExportacao();
    gerarCsv(db(), $arquivo, $termo, $ordenacao);
} catch (PDOException | RuntimeException $erro) {
    if (is_resource($arquivo)) {
        fclose($arquivo);
    }
    if ($erro instanceof PDOException) {
        registrarFalhaBanco($erro, 'exportar_csv');
    } else {
        error_log('[estoque] Falha ao criar arquivo CSV temporário.');
    }
    exibirFalhaBanco('Não foi possível gerar a exportação. Aguarde um momento e tente novamente.');
}
baixarArquivo($arquivo, 'text/csv; charset=UTF-8', 'produtos-' . gmdate('Ymd-His') . 'Z.csv');

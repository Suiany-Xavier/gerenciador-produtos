<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

exigirPermissao('excluir');
exigirMetodo('POST');
validarCsrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    definirFlash('error', 'Não foi possível identificar o produto.');
    redirecionar('index.php');
}

try {
    $excluido = excluirProduto($id);
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'excluir_produto');
    exibirFalhaBanco(
        'Não foi possível confirmar a exclusão. Consulte a lista para verificar o produto antes de tentar novamente.'
    );
}

if ($excluido) {
    definirFlash('success', 'Produto excluído com sucesso.');
} else {
    definirFlash('error', 'Produto não encontrado.');
}
redirecionar('index.php');

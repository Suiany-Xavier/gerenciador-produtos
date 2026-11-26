<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$usuarioLogado = exigirPermissao('editar');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    definirFlash('error', 'Produto não encontrado.');
    redirecionar('index.php');
}

$erros = [];
$erroBanco = null;
$enviado = requisicaoPost();
if ($enviado) {
    validarCsrf();
}

try {
    $produto = buscarProduto($id);
    if (!$produto) {
        definirFlash('error', 'Produto não encontrado.');
        redirecionar('index.php');
    }

    if ($enviado) {
        $produto = ['id' => $id] + lerDadosProduto($_POST);
        $erros = validarProduto($produto, $_POST);
        if (!$erros) {
            $encontrado = atualizarProduto($id, $produto);
            // Pode ter sido excluído por outra pessoa entre a leitura e a gravação.
            if ($encontrado) {
                definirFlash('success', 'Alterações salvas com sucesso.');
            } else {
                definirFlash('error', 'Produto não encontrado. Ele pode ter sido excluído.');
            }
            redirecionar('index.php');
        }
    } else {
        $produto['preco'] = precoParaFormulario($produto['preco']);
    }
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, $enviado ? 'salvar_produto' : 'carregar_produto');
    if (!$enviado) {
        exibirFalhaBanco('Não foi possível carregar o produto. Aguarde um momento e tente novamente.');
    }
    http_response_code(503);
    $produto = ['id' => $id] + lerDadosProduto($_POST);
    $erroBanco = 'Não foi possível confirmar as alterações. Seus dados foram mantidos. '
        . 'Consulte a lista antes de tentar novamente.';
}

renderizar('produto-form', [
    'tituloPagina' => 'Editar produto',
    'usuarioLogado' => $usuarioLogado,
    'produto' => $produto,
    'erros' => $erros,
    'erroBanco' => $erroBanco,
]);

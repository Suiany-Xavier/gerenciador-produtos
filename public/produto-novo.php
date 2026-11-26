<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$usuarioLogado = exigirPermissao('editar');

$produto = null;
$erros = [];
$erroBanco = null;

if (requisicaoPost()) {
    validarCsrf();
    $produto = lerDadosProduto($_POST);
    $erros = validarProduto($produto, $_POST);

    if (!$erros) {
        try {
            inserirProduto($produto);
            definirFlash('success', 'Produto cadastrado com sucesso.');
            redirecionar('index.php');
        } catch (PDOException $erro) {
            registrarFalhaBanco($erro, 'cadastrar_produto');
            http_response_code(503);
            $erroBanco = 'Não foi possível confirmar o cadastro. Seus dados foram mantidos. '
                . 'Consulte a lista antes de tentar novamente.';
        }
    }
}

renderizar('produto-form', [
    'tituloPagina' => 'Novo produto',
    'usuarioLogado' => $usuarioLogado,
    'produto' => $produto,
    'erros' => $erros,
    'erroBanco' => $erroBanco,
]);

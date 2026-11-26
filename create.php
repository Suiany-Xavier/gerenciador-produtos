<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('editar');

$erros = [];
$erroBanco = null;
$produto = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCsrf();
    $produto = lerDadosProduto($_POST);
    $erros = validarProduto($produto, $_POST);

    if (!$erros) {
        try {
            $stmt = db()->prepare('INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo) VALUES (:nome, :descricao, :preco, :quantidade, :estoque_minimo)');
            $stmt->execute(array_replace($produto, ['preco' => normalizarPreco($produto['preco'])]));
            definirFlash('success', 'Produto cadastrado com sucesso.');
            redirecionar('index.php');
        } catch (PDOException $erro) {
            registrarFalhaBanco($erro, 'cadastrar_produto');
            http_response_code(503);
            $erroBanco = 'Não foi possível confirmar o cadastro. Seus dados foram mantidos. Consulte a lista antes de tentar novamente.';
        }
    }
}

$tituloPagina = 'Novo produto';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/form.php';
require __DIR__ . '/includes/footer.php';

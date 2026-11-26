<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('editar');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    definirFlash('error', 'Produto não encontrado.');
    redirecionar('index.php');
}

$erros = [];
$erroBanco = null;
$enviado = $_SERVER['REQUEST_METHOD'] === 'POST';
if ($enviado) {
    validarCsrf();
}

try {
    $stmt = db()->prepare('SELECT id, nome, descricao, preco, quantidade, estoque_minimo FROM produtos WHERE id = :id');
    $stmt->execute(['id' => $id]);
    $produto = $stmt->fetch();
    if (!$produto) {
        definirFlash('error', 'Produto não encontrado.');
        redirecionar('index.php');
    }

    if ($enviado) {
        $produto = array_merge($produto, lerDadosProduto($_POST));
        $erros = validarProduto($produto, $_POST);

        if (!$erros) {
            $update = db()->prepare('UPDATE produtos SET nome = :nome, descricao = :descricao, preco = :preco, quantidade = :quantidade, estoque_minimo = :estoque_minimo, atualizado_em = CURRENT_TIMESTAMP WHERE id = :id');
            $update->execute([
                'nome' => $produto['nome'],
                'descricao' => $produto['descricao'],
                'preco' => normalizarPreco($produto['preco']),
                'quantidade' => $produto['quantidade'],
                'estoque_minimo' => $produto['estoque_minimo'],
                'id' => $id,
            ]);
            definirFlash('success', 'Alterações salvas com sucesso.');
            redirecionar('index.php');
        }
    }
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, $enviado ? 'salvar_produto' : 'carregar_produto');
    if (!$enviado) {
        exibirFalhaBanco('Não foi possível carregar o produto. Aguarde um momento e tente novamente.');
    }
    http_response_code(503);
    $produto = ['id' => $id] + lerDadosProduto($_POST);
    $erroBanco = 'Não foi possível confirmar as alterações. Seus dados foram mantidos. Consulte a lista antes de tentar novamente.';
}

$tituloPagina = 'Editar produto';
require __DIR__ . '/includes/header.php';
require __DIR__ . '/form.php';
require __DIR__ . '/includes/footer.php';

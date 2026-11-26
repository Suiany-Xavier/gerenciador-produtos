<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('excluir');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Método não permitido.');
}

validarCsrf();
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    definirFlash('error', 'Não foi possível identificar o produto.');
    redirecionar('index.php');
}

try {
    $stmt = db()->prepare('DELETE FROM produtos WHERE id = :id');
    $stmt->execute(['id' => $id]);
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'excluir_produto');
    exibirFalhaBanco('Não foi possível confirmar a exclusão. Consulte a lista para verificar o produto antes de tentar novamente.');
}
definirFlash($stmt->rowCount() ? 'success' : 'error', $stmt->rowCount() ? 'Produto excluído com sucesso.' : 'Produto não encontrado.');
redirecionar('index.php');

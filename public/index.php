<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$usuarioLogado = exigirPermissao('consultar');
$filtros = lerFiltrosListagem($_GET);

try {
    $resumo = resumoEstoque();
    $totalResultados = filtrosAtivos($filtros) ? contarProdutos($filtros) : $resumo['total'];
    $paginacao = paginar($totalResultados, $_GET['pagina'] ?? 1, $filtros['porPagina']);
    $produtos = listarProdutos($filtros, $paginacao['porPagina'], $paginacao['offset']);
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'listar_produtos');
    exibirFalhaBanco('Não foi possível carregar os produtos. Aguarde um momento e tente acessar a lista novamente.');
}

renderizar('produtos-lista', [
    'tituloPagina' => 'Produtos',
    'usuarioLogado' => $usuarioLogado,
    'resumo' => $resumo,
    'filtros' => $filtros,
    'produtos' => $produtos,
    'totalResultados' => $totalResultados,
    'paginacao' => $paginacao,
]);

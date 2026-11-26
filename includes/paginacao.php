<?php
declare(strict_types=1);

function paginar(int $total, mixed $paginaSolicitada): array
{
    $porPagina = 20;
    $totalPaginas = intdiv(max(0, $total - 1), $porPagina) + 1;
    $pagina = filter_var($paginaSolicitada, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
    $pagina = min($pagina, $totalPaginas);

    return [
        'pagina' => $pagina,
        'totalPaginas' => $totalPaginas,
        'porPagina' => $porPagina,
        'offset' => ($pagina - 1) * $porPagina,
    ];
}

function urlPagina(int $pagina, string $termo, string $ordenacao = 'recentes'): string
{
    $parametros = ['pagina' => $pagina];
    if ($termo !== '') {
        $parametros['q'] = $termo;
    }
    if ($ordenacao !== 'recentes') {
        $parametros['ordenacao'] = $ordenacao;
    }
    return 'index.php?' . http_build_query($parametros, '', '&', PHP_QUERY_RFC3986);
}

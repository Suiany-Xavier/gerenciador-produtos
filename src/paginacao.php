<?php

declare(strict_types=1);

/**
 * Calcula a página atual a partir do valor da URL. Valores inválidos viram 1;
 * páginas além do fim viram a última.
 */
function paginar(int $total, mixed $paginaSolicitada, int $porPagina = POR_PAGINA_PADRAO): array
{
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

/**
 * Números exibidos na paginação: sempre a primeira e a última página, mais $vizinhas
 * páginas ao redor da atual. null marca um intervalo omitido ("…").
 * Ex.: atual 6 de 20 → [1, null, 4, 5, 6, 7, 8, null, 20].
 *
 * @return list<int|null>
 */
function paginasVisiveis(int $pagina, int $totalPaginas, int $vizinhas = 2): array
{
    $numeros = range(max(1, $pagina - $vizinhas), min($totalPaginas, $pagina + $vizinhas));
    $numeros = array_unique([1, ...$numeros, $totalPaginas]);
    sort($numeros);

    $paginas = [];
    $anterior = 0;
    foreach ($numeros as $numero) {
        if ($numero - $anterior === 2) {
            $paginas[] = $numero - 1; // Uma única página omitida: exibe o número em vez de "…".
        } elseif ($numero - $anterior > 2) {
            $paginas[] = null;
        }
        $paginas[] = $numero;
        $anterior = $numero;
    }
    return $paginas;
}

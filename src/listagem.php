<?php

declare(strict_types=1);

const POR_PAGINA_PADRAO = 20;
const OPCOES_POR_PAGINA = [10, 20, 50];

function opcoesOrdenacao(): array
{
    return [
        'recentes' => ['rotulo' => 'Mais recentes', 'sql' => 'criado_em DESC, id DESC'],
        'antigos' => ['rotulo' => 'Mais antigos', 'sql' => 'criado_em ASC, id ASC'],
        'nome_asc' => ['rotulo' => 'Nome: A a Z', 'sql' => 'nome ASC, id ASC'],
        'nome_desc' => ['rotulo' => 'Nome: Z a A', 'sql' => 'nome DESC, id DESC'],
        'preco_asc' => ['rotulo' => 'Preço: menor primeiro', 'sql' => 'preco ASC, id ASC'],
        'preco_desc' => ['rotulo' => 'Preço: maior primeiro', 'sql' => 'preco DESC, id DESC'],
    ];
}

function validarOrdenacao(mixed $valor): string
{
    // Só permite trechos SQL definidos pela aplicação.
    return is_string($valor) && isset(opcoesOrdenacao()[$valor]) ? $valor : 'recentes';
}

function sqlOrdenacao(string $ordenacao): string
{
    return opcoesOrdenacao()[validarOrdenacao($ordenacao)]['sql'];
}

/**
 * Lê busca, ordenação e filtros da URL. Valores inválidos são ignorados e geram um aviso.
 *
 * @return array{q: string, ordenacao: string, repor: bool, preco_min: string, preco_max: string,
 *               precoMinimo: ?string, precoMaximo: ?string, porPagina: int, avisos: list<string>}
 */
function lerFiltrosListagem(array $get): array
{
    $porPagina = filter_var($get['por_pagina'] ?? null, FILTER_VALIDATE_INT);
    $filtros = [
        'q' => textoRequisicao($get, 'q'),
        'ordenacao' => validarOrdenacao($get['ordenacao'] ?? null),
        'repor' => ($get['repor'] ?? null) === '1',
        'preco_min' => textoRequisicao($get, 'preco_min'),
        'preco_max' => textoRequisicao($get, 'preco_max'),
        'precoMinimo' => null,
        'precoMaximo' => null,
        'porPagina' => in_array($porPagina, OPCOES_POR_PAGINA, true) ? $porPagina : POR_PAGINA_PADRAO,
        'avisos' => [],
    ];
    foreach (['preco_min' => 'precoMinimo', 'preco_max' => 'precoMaximo'] as $campo => $normalizado) {
        if ($filtros[$campo] === '') {
            continue;
        }
        $filtros[$normalizado] = normalizarPreco($filtros[$campo]);
        if ($filtros[$normalizado] === null) {
            $rotulo = $campo === 'preco_min' ? 'mínimo' : 'máximo';
            $filtros['avisos'][] = "O preço {$rotulo} \"{$filtros[$campo]}\" é inválido e foi ignorado. Ex.: 12,50.";
            $filtros[$campo] = '';
        }
    }
    if (
        $filtros['precoMinimo'] !== null && $filtros['precoMaximo'] !== null
        && (float) $filtros['precoMinimo'] > (float) $filtros['precoMaximo']
    ) {
        [$filtros['precoMinimo'], $filtros['precoMaximo']] = [$filtros['precoMaximo'], $filtros['precoMinimo']];
        [$filtros['preco_min'], $filtros['preco_max']] = [$filtros['preco_max'], $filtros['preco_min']];
        $filtros['avisos'][] = 'O preço mínimo era maior que o máximo; os valores foram invertidos.';
    }
    return $filtros;
}

function filtrosAtivos(array $filtros): bool
{
    return $filtros['q'] !== '' || $filtros['repor']
        || $filtros['precoMinimo'] !== null || $filtros['precoMaximo'] !== null;
}

/** Escapa % e _ para que a busca trate esses caracteres como texto comum no LIKE. */
function padraoLike(string $termo): string
{
    return '%' . addcslashes($termo, '%_\\') . '%';
}

/**
 * Monta o WHERE da listagem e do CSV. Os valores vão sempre como parâmetros preparados.
 *
 * @return array{0: string, 1: array<string, string>}
 */
function condicaoFiltros(array $filtros): array
{
    $condicoes = [];
    $parametros = [];
    if ($filtros['q'] !== '') {
        $condicoes[] = '(nome LIKE :nome OR descricao LIKE :descricao)';
        $parametros['nome'] = padraoLike($filtros['q']);
        $parametros['descricao'] = $parametros['nome'];
    }
    if ($filtros['repor']) {
        $condicoes[] = 'quantidade <= estoque_minimo';
    }
    if ($filtros['precoMinimo'] !== null) {
        $condicoes[] = 'preco >= :preco_min';
        $parametros['preco_min'] = $filtros['precoMinimo'];
    }
    if ($filtros['precoMaximo'] !== null) {
        $condicoes[] = 'preco <= :preco_max';
        $parametros['preco_max'] = $filtros['precoMaximo'];
    }
    return [$condicoes ? ' WHERE ' . implode(' AND ', $condicoes) : '', $parametros];
}

/** Parâmetros de URL que reproduzem a listagem atual, omitindo os valores padrão. */
function parametrosListagem(array $filtros, ?int $pagina = null): array
{
    $parametros = $pagina !== null ? ['pagina' => $pagina] : [];
    if ($filtros['q'] !== '') {
        $parametros['q'] = $filtros['q'];
    }
    if ($filtros['ordenacao'] !== 'recentes') {
        $parametros['ordenacao'] = $filtros['ordenacao'];
    }
    if ($filtros['repor']) {
        $parametros['repor'] = '1';
    }
    if ($filtros['preco_min'] !== '') {
        $parametros['preco_min'] = $filtros['preco_min'];
    }
    if ($filtros['preco_max'] !== '') {
        $parametros['preco_max'] = $filtros['preco_max'];
    }
    if ($pagina !== null && $filtros['porPagina'] !== POR_PAGINA_PADRAO) {
        $parametros['por_pagina'] = $filtros['porPagina'];
    }
    return $parametros;
}

function urlListagem(array $filtros, int $pagina): string
{
    return 'index.php?' . http_build_query(parametrosListagem($filtros, $pagina), '', '&', PHP_QUERY_RFC3986);
}

/** O CSV exporta todos os resultados dos filtros, sem paginação. */
function urlExportacao(array $filtros): string
{
    $consulta = http_build_query(parametrosListagem($filtros), '', '&', PHP_QUERY_RFC3986);
    return 'exportar.php' . ($consulta !== '' ? '?' . $consulta : '');
}

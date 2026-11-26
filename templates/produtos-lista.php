<?php
/**
 * @var array $usuarioLogado
 * @var array $resumo total, valor e reposicao do catálogo inteiro
 * @var array $filtros resultado de lerFiltrosListagem()
 * @var array $produtos
 * @var int $totalResultados
 * @var array $paginacao resultado de paginar()
 */
$podeEditar = pode($usuarioLogado['perfil'], 'editar');
$podeExcluir = pode($usuarioLogado['perfil'], 'excluir');
$primeiroResultado = $produtos ? $paginacao['offset'] + 1 : 0;
$ultimoResultado = $produtos ? $paginacao['offset'] + count($produtos) : 0;
$filtrando = filtrosAtivos($filtros);
?>
<section class="page-heading">
    <div>
        <div class="eyebrow"><span class="eyebrow-line"></span> VISÃO GERAL</div>
        <h1>Seus produtos<span class="heading-period">.</span></h1>
        <p class="page-subtitle">Acompanhe e organize os itens do seu estoque.</p>
    </div>
    <div class="heading-actions">
        <a class="button button-secondary" href="<?= e(urlExportacao($filtros)) ?>">Exportar CSV</a>
        <?php if (pode($usuarioLogado['perfil'], 'backup')): ?>
            <a class="button button-secondary" href="backup.php">Backup</a>
        <?php endif; ?>
        <?php if ($podeEditar): ?>
            <a class="button button-primary" href="produto-novo.php">
                <span class="button-plus">＋</span> Cadastrar produto
            </a>
        <?php endif; ?>
    </div>
</section>

<section class="stats-grid" aria-label="Resumo do estoque">
    <article class="stat-card">
        <span class="stat-icon stat-icon-violet" aria-hidden="true">▦</span>
        <div>
            <span class="stat-label">PRODUTOS CADASTRADOS</span>
            <strong class="stat-value"><?= $resumo['total'] ?></strong>
            <span class="stat-caption">itens no catálogo</span>
        </div>
        <span class="stat-decoration" aria-hidden="true">↗</span>
    </article>
    <article class="stat-card">
        <span class="stat-icon stat-icon-mint" aria-hidden="true">R$</span>
        <div>
            <span class="stat-label">VALOR DO ESTOQUE</span>
            <strong class="stat-value stat-price"><?= e(formatarPreco($resumo['valor'])) ?></strong>
            <span class="stat-caption">preço unitário × quantidade disponível</span>
        </div>
        <span class="stat-decoration stat-decoration-mint" aria-hidden="true">✦</span>
    </article>
</section>

<?php if ($resumo['reposicao'] > 0): ?>
    <div class="alert alert-warning" role="status">
        <span>
            <strong>Reposição necessária:</strong>
            <?= $resumo['reposicao'] ?> produto(s) no catálogo com quantidade igual ou inferior ao estoque mínimo.
            <?php if (!$filtros['repor']): ?>
                <a href="<?= e(urlListagem(['repor' => true] + $filtros, 1)) ?>">Ver somente esses</a>
            <?php endif; ?>
        </span>
    </div>
<?php endif; ?>

<?php foreach ($filtros['avisos'] as $aviso): ?>
    <div class="alert alert-warning" role="status"><span><?= e($aviso) ?></span></div>
<?php endforeach; ?>

<section class="panel">
    <div class="panel-heading">
        <div><h2>Lista de produtos</h2><p>Consulte, edite ou remova itens do catálogo.</p></div>
        <form class="search-form" action="index.php" method="get" role="search">
            <div class="search-field">
                <label class="sr-only" for="busca">Buscar por nome ou descrição</label>
                <span class="search-icon" aria-hidden="true">⌕</span>
                <input id="busca" type="search" name="q" value="<?= e($filtros['q']) ?>"
                       placeholder="Nome ou descrição...">
                <?php if ($filtros['q'] !== ''): ?>
                    <a class="clear-search" href="<?= e(urlListagem(['q' => ''] + $filtros, 1)) ?>"
                       aria-label="Limpar busca">×</a>
                <?php endif; ?>
            </div>
            <div class="sort-control">
                <label for="ordenacao">Ordenar por</label>
                <select id="ordenacao" name="ordenacao" data-enviar-ao-mudar>
                    <?php foreach (opcoesOrdenacao() as $chave => $opcao): ?>
                        <option value="<?= e($chave) ?>"<?= $filtros['ordenacao'] === $chave ? ' selected' : '' ?>>
                            <?= e($opcao['rotulo']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-row">
                <div class="filter-field">
                    <label for="preco_min">Preço mín.</label>
                    <input id="preco_min" name="preco_min" type="text" inputmode="decimal" placeholder="0,00"
                           value="<?= e($filtros['preco_min']) ?>">
                </div>
                <div class="filter-field">
                    <label for="preco_max">Preço máx.</label>
                    <input id="preco_max" name="preco_max" type="text" inputmode="decimal" placeholder="999,99"
                           value="<?= e($filtros['preco_max']) ?>">
                </div>
                <div class="filter-field">
                    <label for="por_pagina">Por página</label>
                    <select id="por_pagina" name="por_pagina" data-enviar-ao-mudar>
                        <?php foreach (OPCOES_POR_PAGINA as $opcao): ?>
                            <option value="<?= $opcao ?>"<?= $filtros['porPagina'] === $opcao ? ' selected' : '' ?>>
                                <?= $opcao ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <label class="filter-check">
                    <input type="checkbox" name="repor" value="1"<?= $filtros['repor'] ? ' checked' : '' ?>
                           data-enviar-ao-mudar>
                    Só para repor
                </label>
            </div>
            <button class="button button-primary search-submit" type="submit">Buscar</button>
            <?php if ($filtrando): ?>
                <a class="button button-secondary search-submit" href="<?= e(urlListagem(
                    lerFiltrosListagem(['ordenacao' => $filtros['ordenacao'], 'por_pagina' => $filtros['porPagina']]),
                    1
                )) ?>">Limpar filtros</a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($produtos): ?>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>PRODUTO</th><th>DESCRIÇÃO</th><th>PREÇO UNITÁRIO</th><th>QUANTIDADE</th>
                        <th>MÍNIMO</th><th>SITUAÇÃO</th><th>CADASTRADO EM</th>
                        <?php if ($podeEditar): ?><th class="actions-heading">AÇÕES</th><?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($produtos as $produto): ?>
                    <?php $inicial = mb_strtoupper(mb_substr($produto['nome'], 0, 1, 'UTF-8'), 'UTF-8'); ?>
                    <tr>
                        <td>
                            <div class="product-cell">
                                <span class="product-avatar"><?= e($inicial) ?></span>
                                <span class="product-name"><?= e($produto['nome']) ?></span>
                            </div>
                        </td>
                        <td class="description-cell"><?= e($produto['descricao'] !== '' ? $produto['descricao'] : '—') ?></td>
                        <td><span class="price-cell"><?= e(formatarPreco($produto['preco'])) ?></span></td>
                        <td><?= (int) $produto['quantidade'] ?></td>
                        <td><?= (int) $produto['estoque_minimo'] ?></td>
                        <td>
                            <?php if (precisaRepor($produto)): ?>
                                <span class="stock-status stock-low">Repor estoque</span>
                            <?php else: ?>
                                <span class="stock-status stock-ok">Em estoque</span>
                            <?php endif; ?>
                        </td>
                        <td class="date-cell"><?= e(date('d/m/Y', strtotime($produto['criado_em']))) ?></td>
                        <?php if ($podeEditar): ?>
                            <td class="row-actions">
                                <a class="icon-button edit-action" href="produto-editar.php?id=<?= (int) $produto['id'] ?>"
                                   aria-label="Editar <?= e($produto['nome']) ?>" title="Editar">✎</a>
                                <?php if ($podeExcluir): ?>
                                    <form action="produto-excluir.php" method="post"
                                          data-confirmar="Tem certeza que deseja excluir este produto?">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="id" value="<?= (int) $produto['id'] ?>">
                                        <button class="icon-button delete-action" type="submit"
                                                aria-label="Excluir <?= e($produto['nome']) ?>" title="Excluir">⌫</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-illustration" aria-hidden="true"><span>▦</span><i>＋</i></div>
            <h3><?= $filtrando ? 'Nenhum resultado encontrado' : 'Seu catálogo está vazio' ?></h3>
            <p>
                <?= $filtrando
                    ? 'Tente buscar por outro nome ou descrição, ou ajuste os filtros.'
                    : 'Cadastre seu primeiro produto para começar a organizar o estoque.' ?>
            </p>
            <?php if (!$filtrando && $podeEditar): ?>
                <a class="button button-primary" href="produto-novo.php">Cadastrar primeiro produto</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="panel-footer">
        <span>
            Exibindo <strong><?= $primeiroResultado ?>–<?= $ultimoResultado ?></strong>
            de <strong><?= $totalResultados ?></strong> produtos
        </span>
        <?php if ($paginacao['totalPaginas'] > 1): ?>
            <?php $pagina = $paginacao['pagina']; ?>
            <nav class="pagination" aria-label="Paginação dos produtos">
                <?php if ($pagina > 1): ?>
                    <a class="button button-secondary" href="<?= e(urlListagem($filtros, $pagina - 1)) ?>" rel="prev">
                        ← Anterior
                    </a>
                <?php else: ?>
                    <span class="button button-secondary" aria-disabled="true">← Anterior</span>
                <?php endif; ?>

                <?php foreach (paginasVisiveis($pagina, $paginacao['totalPaginas']) as $numero): ?>
                    <?php if ($numero === null): ?>
                        <span class="page-gap" aria-hidden="true">…</span>
                    <?php elseif ($numero === $pagina): ?>
                        <span class="page-number page-current" aria-current="page"
                              aria-label="Página <?= $numero ?> de <?= $paginacao['totalPaginas'] ?>"><?= $numero ?></span>
                    <?php else: ?>
                        <a class="page-number" href="<?= e(urlListagem($filtros, $numero)) ?>"
                           aria-label="Página <?= $numero ?>"><?= $numero ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($pagina < $paginacao['totalPaginas']): ?>
                    <a class="button button-secondary" href="<?= e(urlListagem($filtros, $pagina + 1)) ?>" rel="next">
                        Próxima →
                    </a>
                <?php else: ?>
                    <span class="button button-secondary" aria-disabled="true">Próxima →</span>
                <?php endif; ?>
            </nav>
        <?php else: ?>
            <span class="live-status"><i></i> Dados atualizados</span>
        <?php endif; ?>
    </div>
</section>

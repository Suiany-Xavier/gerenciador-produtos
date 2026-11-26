<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$usuarioLogado = exigirPermissao('consultar');
require_once __DIR__ . '/includes/paginacao.php';
require_once __DIR__ . '/includes/listagem.php';

$termo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$opcoesOrdenacao = opcoesOrdenacao();
$ordenacao = validarOrdenacao($_GET['ordenacao'] ?? null);
try {
    $resumo = db()->query('SELECT COUNT(*) AS total, COALESCE(SUM(preco * quantidade), 0) AS valor, COALESCE(SUM(quantidade <= estoque_minimo), 0) AS reposicao FROM produtos')->fetch();
    $totalProdutos = (int) $resumo['total'];
    $valorEstoque = $resumo['valor'];
    $totalReposicao = (int) $resumo['reposicao'];
    $filtro = '';
    $parametros = [];
    $totalResultados = $totalProdutos;
    if ($termo !== '') {
        $filtro = ' WHERE nome LIKE :nome OR descricao LIKE :descricao';
        $parametros = ['nome' => '%' . $termo . '%', 'descricao' => '%' . $termo . '%'];
        $contagem = db()->prepare('SELECT COUNT(*) FROM produtos' . $filtro);
        $contagem->execute($parametros);
        $totalResultados = (int) $contagem->fetchColumn();
    }
    $paginacao = paginar($totalResultados, $_GET['pagina'] ?? 1);
    $stmt = db()->prepare('SELECT id, nome, descricao, preco, quantidade, estoque_minimo, criado_em FROM produtos' . $filtro . ' ORDER BY ' . $opcoesOrdenacao[$ordenacao]['sql'] . ' LIMIT :limite OFFSET :offset');
    foreach ($parametros as $nome => $valor) {
        $stmt->bindValue(':' . $nome, $valor, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limite', $paginacao['porPagina'], PDO::PARAM_INT);
    $stmt->bindValue(':offset', $paginacao['offset'], PDO::PARAM_INT);
    $stmt->execute();
    $produtos = $stmt->fetchAll();
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'listar_produtos');
    exibirFalhaBanco('Não foi possível carregar os produtos. Aguarde um momento e tente acessar a lista novamente.');
}
$primeiroResultado = $produtos ? $paginacao['offset'] + 1 : 0;
$ultimoResultado = $produtos ? $paginacao['offset'] + count($produtos) : 0;
$tituloPagina = 'Produtos';
require __DIR__ . '/includes/header.php';
?>
<section class="page-heading">
    <div>
        <div class="eyebrow"><span class="eyebrow-line"></span> VISÃO GERAL</div>
        <h1>Seus produtos<span class="heading-period">.</span></h1>
        <p class="page-subtitle">Acompanhe e organize os itens do seu estoque.</p>
    </div>
    <div class="heading-actions">
        <a class="button button-secondary" href="exportar.php?<?= e(http_build_query(['q' => $termo, 'ordenacao' => $ordenacao], '', '&', PHP_QUERY_RFC3986)) ?>">Exportar CSV</a>
        <?php if (pode($usuarioLogado['perfil'], 'backup')): ?><a class="button button-secondary" href="backup.php">Backup</a><?php endif; ?>
        <?php if (pode($usuarioLogado['perfil'], 'editar')): ?><a class="button button-primary" href="create.php"><span class="button-plus">＋</span> Cadastrar produto</a><?php endif; ?>
    </div>
</section>

<section class="stats-grid" aria-label="Resumo do estoque">
    <article class="stat-card">
        <span class="stat-icon stat-icon-violet" aria-hidden="true">▦</span>
        <div><span class="stat-label">PRODUTOS CADASTRADOS</span><strong class="stat-value"><?= $totalProdutos ?></strong><span class="stat-caption">itens no catálogo</span></div>
        <span class="stat-decoration" aria-hidden="true">↗</span>
    </article>
    <article class="stat-card">
        <span class="stat-icon stat-icon-mint" aria-hidden="true">R$</span>
        <div><span class="stat-label">VALOR DO ESTOQUE</span><strong class="stat-value stat-price"><?= e(formatarPreco($valorEstoque)) ?></strong><span class="stat-caption">preço unitário × quantidade disponível</span></div>
        <span class="stat-decoration stat-decoration-mint" aria-hidden="true">✦</span>
    </article>
</section>

<?php if ($totalReposicao > 0): ?>
    <div class="alert alert-warning" role="status">
        <span><strong>Reposição necessária:</strong> <?= $totalReposicao ?> produto(s) no catálogo com quantidade igual ou inferior ao estoque mínimo.</span>
    </div>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading">
        <div><h2>Lista de produtos</h2><p>Consulte, edite ou remova itens do catálogo.</p></div>
        <form class="search-form" action="index.php" method="get" role="search">
            <div class="search-field">
                <label class="sr-only" for="busca">Buscar por nome ou descrição</label>
                <span class="search-icon" aria-hidden="true">⌕</span>
                <input id="busca" type="search" name="q" value="<?= e($termo) ?>" placeholder="Nome ou descrição...">
                <?php if ($termo !== ''): ?><a class="clear-search" href="<?= e(urlPagina(1, '', $ordenacao)) ?>" aria-label="Limpar busca">×</a><?php endif; ?>
            </div>
            <div class="sort-control">
                <label for="ordenacao">Ordenar por</label>
                <select id="ordenacao" name="ordenacao">
                    <?php foreach ($opcoesOrdenacao as $chave => $opcao): ?>
                        <option value="<?= e($chave) ?>" <?= $ordenacao === $chave ? 'selected' : '' ?>><?= e($opcao['rotulo']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button class="button button-primary search-submit" type="submit">Buscar</button>
        </form>
    </div>

    <?php if ($produtos): ?>
        <div class="table-wrap">
            <table>
                <thead><tr><th>PRODUTO</th><th>DESCRIÇÃO</th><th>PREÇO UNITÁRIO</th><th>QUANTIDADE</th><th>MÍNIMO</th><th>SITUAÇÃO</th><th>CADASTRADO EM</th><?php if (pode($usuarioLogado['perfil'], 'editar')): ?><th class="actions-heading">AÇÕES</th><?php endif; ?></tr></thead>
                <tbody>
                <?php foreach ($produtos as $produto): ?>
                    <tr>
                        <td><div class="product-cell"><span class="product-avatar"><?= e(mb_strtoupper(mb_substr($produto['nome'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><span class="product-name"><?= e($produto['nome']) ?></span></div></td>
                        <td class="description-cell"><?= e($produto['descricao'] !== '' ? $produto['descricao'] : '—') ?></td>
                        <td><span class="price-cell"><?= e(formatarPreco($produto['preco'])) ?></span></td>
                        <td><?= (int) $produto['quantidade'] ?></td>
                        <td><?= (int) $produto['estoque_minimo'] ?></td>
                        <td><span class="stock-status <?= $produto['quantidade'] <= $produto['estoque_minimo'] ? 'stock-low' : 'stock-ok' ?>"><?= $produto['quantidade'] <= $produto['estoque_minimo'] ? 'Repor estoque' : 'Em estoque' ?></span></td>
                        <td class="date-cell"><?= e(date('d/m/Y', strtotime($produto['criado_em']))) ?></td>
                        <?php if (pode($usuarioLogado['perfil'], 'editar')): ?><td class="row-actions">
                            <a class="icon-button edit-action" href="edit.php?id=<?= (int) $produto['id'] ?>" aria-label="Editar <?= e($produto['nome']) ?>" title="Editar">✎</a>
                            <?php if (pode($usuarioLogado['perfil'], 'excluir')): ?><form action="delete.php" method="post" onsubmit="return confirm('Tem certeza que deseja excluir este produto?');">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="id" value="<?= (int) $produto['id'] ?>">
                                <button class="icon-button delete-action" type="submit" aria-label="Excluir <?= e($produto['nome']) ?>" title="Excluir">⌫</button>
                            </form><?php endif; ?>
                        </td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="empty-state">
            <div class="empty-illustration" aria-hidden="true"><span>▦</span><i>＋</i></div>
            <h3><?= $termo !== '' ? 'Nenhum resultado encontrado' : 'Seu catálogo está vazio' ?></h3>
            <p><?= $termo !== '' ? 'Tente buscar por outro nome ou descrição.' : 'Cadastre seu primeiro produto para começar a organizar o estoque.' ?></p>
            <?php if ($termo === '' && pode($usuarioLogado['perfil'], 'editar')): ?><a class="button button-primary" href="create.php">Cadastrar primeiro produto</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <div class="panel-footer">
        <span>Exibindo <strong><?= $primeiroResultado ?>–<?= $ultimoResultado ?></strong> de <strong><?= $totalResultados ?></strong> produtos</span>
        <?php if ($paginacao['totalPaginas'] > 1): ?>
            <nav class="pagination" aria-label="Paginação dos produtos">
                <?php if ($paginacao['pagina'] > 1): ?>
                    <a class="button button-secondary" href="<?= e(urlPagina($paginacao['pagina'] - 1, $termo, $ordenacao)) ?>" rel="prev">← Anterior</a>
                <?php else: ?>
                    <span class="button button-secondary" aria-disabled="true">← Anterior</span>
                <?php endif; ?>
                <span aria-current="page">Página <?= $paginacao['pagina'] ?> de <?= $paginacao['totalPaginas'] ?></span>
                <?php if ($paginacao['pagina'] < $paginacao['totalPaginas']): ?>
                    <a class="button button-secondary" href="<?= e(urlPagina($paginacao['pagina'] + 1, $termo, $ordenacao)) ?>" rel="next">Próxima →</a>
                <?php else: ?>
                    <span class="button button-secondary" aria-disabled="true">Próxima →</span>
                <?php endif; ?>
            </nav>
        <?php else: ?>
            <span class="live-status"><i></i> Dados atualizados</span>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>

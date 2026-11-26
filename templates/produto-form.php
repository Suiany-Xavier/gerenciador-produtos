<?php
/**
 * Formulário compartilhado pelo cadastro (produto-novo.php) e pela edição (produto-editar.php).
 *
 * @var array|null $produto valores exibidos nos campos; com 'id' o formulário fica em modo de edição
 * @var array<string, string> $erros mensagem de validação por campo
 * @var string|null $erroBanco
 */
$produto ??= [];
$erros ??= [];
$erroBanco ??= null;
$modoEdicao = isset($produto['id']);
$valores = $produto + ['nome' => '', 'descricao' => '', 'preco' => '', 'quantidade' => '0', 'estoque_minimo' => '0'];
$acao = $modoEdicao ? 'produto-editar.php?id=' . (int) $produto['id'] : 'produto-novo.php';

// aria-describedby/aria-invalid ligam cada campo à ajuda e ao erro; o primeiro campo inválido recebe o foco.
$atributosValidacao = static function (string $campo) use ($erros): string {
    $invalido = isset($erros[$campo]);
    return ' aria-describedby="' . e($campo) . '-ajuda' . ($invalido ? ' ' . e($campo) . '-erro' : '') . '"'
        . ($invalido ? ' aria-invalid="true"' : '')
        . ($campo === array_key_first($erros) ? ' autofocus' : '');
};
$mensagemErro = static function (string $campo) use ($erros): string {
    return isset($erros[$campo])
        ? '<span class="field-error" id="' . e($campo) . '-erro">' . e($erros[$campo]) . '</span>'
        : '';
};
?>
<section class="page-heading compact-heading">
    <div>
        <div class="eyebrow"><span class="eyebrow-line"></span> CATÁLOGO</div>
        <h1><?= $modoEdicao ? 'Editar produto' : 'Novo produto' ?><span class="heading-period">.</span></h1>
        <p class="page-subtitle">
            <?= $modoEdicao
                ? 'Atualize as informações do item selecionado.'
                : 'Preencha os dados para adicionar um item ao seu catálogo.' ?>
        </p>
    </div>
    <a class="button button-secondary" href="index.php"><span aria-hidden="true">←</span> Voltar à lista</a>
</section>

<?php if ($erroBanco): ?>
    <div class="alert alert-error" role="alert"><?= e($erroBanco) ?></div>
<?php endif; ?>

<?php if ($erros): ?>
    <div class="alert alert-error" role="alert">
        <div>
            <strong>Confira os campos:</strong>
            <ul>
                <?php foreach ($erros as $campo => $erro): ?>
                    <li><a href="#<?= e($campo) ?>"><?= e($erro) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<section class="form-layout">
    <div class="panel form-panel">
        <div class="form-panel-heading">
            <span class="form-heading-icon" aria-hidden="true"><?= $modoEdicao ? '✎' : '＋' ?></span>
            <div>
                <h2>Informações do produto</h2>
                <p>Os campos marcados com <span class="required-mark">*</span> são obrigatórios.</p>
            </div>
        </div>
        <form class="product-form" action="<?= e($acao) ?>" method="post" novalidate>
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

            <div class="field-group">
                <label for="nome">Nome do produto <span class="required-mark">*</span></label>
                <input class="text-input" id="nome" name="nome" type="text" maxlength="120" required
                       placeholder="Ex.: Caderno universitário" value="<?= e((string) $valores['nome']) ?>"
                       autocomplete="off"<?= $atributosValidacao('nome') ?>>
                <small id="nome-ajuda">Use um nome claro, com até 120 caracteres.</small>
                <?= $mensagemErro('nome') ?>
            </div>

            <div class="field-group">
                <label for="descricao">Descrição <span class="optional-label">OPCIONAL</span></label>
                <textarea class="text-input textarea" id="descricao" name="descricao" rows="4"
                          placeholder="Adicione detalhes ou características do produto..."
                          <?= $atributosValidacao('descricao') ?>><?= e((string) $valores['descricao']) ?></textarea>
                <small id="descricao-ajuda">Inclua informações que ajudem a identificar este item.</small>
                <?= $mensagemErro('descricao') ?>
            </div>

            <div class="field-group price-field">
                <label for="preco">Preço unitário <span class="required-mark">*</span></label>
                <div class="input-with-prefix<?= isset($erros['preco']) ? ' input-invalid' : '' ?>">
                    <span aria-hidden="true">R$</span>
                    <input class="text-input" id="preco" name="preco" type="text" inputmode="decimal" required
                           placeholder="12,50" value="<?= e((string) $valores['preco']) ?>"<?= $atributosValidacao('preco') ?>>
                </div>
                <small id="preco-ajuda">
                    Valor em reais. Ex.: 12,50 ou 1.234,56. Até duas casas decimais; o ponto decimal também é aceito.
                </small>
                <?= $mensagemErro('preco') ?>
            </div>

            <div class="field-group">
                <label for="quantidade">Quantidade disponível <span class="required-mark">*</span></label>
                <input class="text-input" id="quantidade" name="quantidade" type="text" inputmode="numeric" required value="<?= e((string) $valores['quantidade']) ?>"<?= $atributosValidacao('quantidade') ?>>
                <small id="quantidade-ajuda">
                    Total de unidades disponíveis. Use um número inteiro; 0 indica estoque vazio.
                </small>
                <?= $mensagemErro('quantidade') ?>
            </div>

            <div class="field-group">
                <label for="estoque_minimo">Estoque mínimo <span class="required-mark">*</span></label>
                <input class="text-input" id="estoque_minimo" name="estoque_minimo" type="text" inputmode="numeric" required value="<?= e((string) $valores['estoque_minimo']) ?>"<?= $atributosValidacao('estoque_minimo') ?>>
                <small id="estoque_minimo-ajuda">
                    Número inteiro a partir de 0. O aviso de reposição aparece quando a quantidade for igual
                    ou inferior ao mínimo.
                </small>
                <?= $mensagemErro('estoque_minimo') ?>
            </div>

            <div class="form-actions">
                <a class="button button-secondary" href="index.php">Cancelar</a>
                <button class="button button-primary" type="submit">
                    <span aria-hidden="true"><?= $modoEdicao ? '✓' : '＋' ?></span>
                    <?= $modoEdicao ? 'Salvar alterações' : 'Cadastrar produto' ?>
                </button>
            </div>
        </form>
    </div>
    <aside class="form-aside">
        <div class="tip-card">
            <span class="tip-icon" aria-hidden="true">✦</span>
            <h3>Dica rápida</h3>
            <p>Descrições claras ajudam a encontrar e reconhecer seus produtos com mais facilidade.</p>
        </div>
        <div class="form-steps">
            <span class="step-number">01</span>
            <div><strong>Preencha os dados</strong><p>Informe nome, preço, quantidade e estoque mínimo.</p></div>
        </div>
        <div class="form-steps">
            <span class="step-number">02</span>
            <div><strong>Salve no catálogo</strong><p>O produto aparecerá na lista.</p></div>
        </div>
    </aside>
</section>

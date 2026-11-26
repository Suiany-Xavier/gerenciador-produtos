<?php

declare(strict_types=1);

const CAMPOS_PRODUTO = ['nome', 'descricao', 'preco', 'quantidade', 'estoque_minimo'];

// ---------------------------------------------------------------------------
// Leitura e validação do formulário
// ---------------------------------------------------------------------------

/** Extrai os campos do produto de $_POST, com espaços removidos. Arrays viram ''. */
function lerDadosProduto(array $dados): array
{
    $produto = [];
    foreach (CAMPOS_PRODUTO as $campo) {
        $produto[$campo] = textoRequisicao($dados, $campo);
    }
    return $produto;
}

/**
 * Valida o produto lido por lerDadosProduto().
 * $dadosOriginais é o $_POST bruto, usado para recusar campos enviados como array.
 *
 * @return array<string, string> mensagem de erro por campo (vazio = válido)
 */
function validarProduto(array $produto, array $dadosOriginais): array
{
    $erros = [];
    foreach (CAMPOS_PRODUTO as $campo) {
        if (array_key_exists($campo, $dadosOriginais) && !is_string($dadosOriginais[$campo])) {
            $erros[$campo] = 'Informe um único valor neste campo.';
        }
    }

    if (!isset($erros['nome'])) {
        if ($produto['nome'] === '') {
            $erros['nome'] = 'Informe o nome do produto.';
        } elseif (!mb_check_encoding($produto['nome'], 'UTF-8')) {
            $erros['nome'] = 'O nome contém caracteres inválidos. Digite-o novamente.';
        } elseif (mb_strlen($produto['nome'], 'UTF-8') > 120) {
            $erros['nome'] = 'Use no máximo 120 caracteres no nome.';
        }
    }
    if (!isset($erros['descricao'])) {
        if (!mb_check_encoding($produto['descricao'], 'UTF-8')) {
            $erros['descricao'] = 'A descrição contém caracteres inválidos. Digite-a novamente.';
        } elseif (strlen($produto['descricao']) > 65535) {
            $erros['descricao'] = 'A descrição está muito longa. Reduza o texto e tente novamente.';
        }
    }
    if (!isset($erros['preco'])) {
        if ($produto['preco'] === '') {
            $erros['preco'] = 'Informe o preço unitário do produto.';
        } elseif (normalizarPreco($produto['preco']) === null) {
            $erros['preco'] = 'Use um valor entre 0,00 e 99.999.999,99, com até duas casas decimais. '
                . 'Ex.: 12,50 ou 1.234,56.';
        }
    }
    $rotulos = ['quantidade' => 'a quantidade disponível', 'estoque_minimo' => 'o estoque mínimo'];
    foreach ($rotulos as $campo => $rotulo) {
        if (isset($erros[$campo])) {
            continue;
        }
        $valor = $produto[$campo];
        if ($valor === '') {
            $erros[$campo] = 'Informe ' . $rotulo . '. Use 0 se não houver.';
        } elseif (!preg_match('/\A(?:0|[1-9][0-9]{0,9})\z/', $valor) || (float) $valor > 4294967295) {
            $erros[$campo] = 'Use um número inteiro entre 0 e 4.294.967.295, sem sinais ou casas decimais.';
        }
    }
    return $erros;
}

/** Converte um produto já validado para os parâmetros do INSERT/UPDATE. */
function parametrosProduto(array $produto): array
{
    return [
        'nome' => $produto['nome'],
        'descricao' => $produto['descricao'],
        'preco' => normalizarPreco($produto['preco']),
        'quantidade' => $produto['quantidade'],
        'estoque_minimo' => $produto['estoque_minimo'],
    ];
}

// ---------------------------------------------------------------------------
// Acesso ao banco (todas as consultas de produtos ficam aqui)
// ---------------------------------------------------------------------------

function buscarProduto(int $id): ?array
{
    $stmt = db()->prepare(
        'SELECT id, nome, descricao, preco, quantidade, estoque_minimo FROM produtos WHERE id = :id'
    );
    $stmt->execute(['id' => $id]);
    return $stmt->fetch() ?: null;
}

function inserirProduto(array $produto): void
{
    $stmt = db()->prepare(
        'INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo)
         VALUES (:nome, :descricao, :preco, :quantidade, :estoque_minimo)'
    );
    $stmt->execute(parametrosProduto($produto));
}

/** @return bool false se o produto não existe mais (ex.: excluído por outra pessoa). */
function atualizarProduto(int $id, array $produto): bool
{
    // atualizado_em é definido explicitamente para registrar o salvamento mesmo sem mudanças.
    $stmt = db()->prepare(
        'UPDATE produtos
         SET nome = :nome, descricao = :descricao, preco = :preco, quantidade = :quantidade,
             estoque_minimo = :estoque_minimo, atualizado_em = CURRENT_TIMESTAMP
         WHERE id = :id'
    );
    $stmt->execute(parametrosProduto($produto) + ['id' => $id]);
    // A conexão usa ATTR_FOUND_ROWS: rowCount() conta linhas encontradas, não só alteradas.
    return $stmt->rowCount() > 0;
}

function excluirProduto(int $id): bool
{
    $stmt = db()->prepare('DELETE FROM produtos WHERE id = :id');
    $stmt->execute(['id' => $id]);
    return $stmt->rowCount() > 0;
}

/** Totais do catálogo inteiro, independentes de busca e filtros. */
function resumoEstoque(): array
{
    $resumo = db()->query(
        'SELECT COUNT(*) AS total,
                COALESCE(SUM(preco * quantidade), 0) AS valor,
                COALESCE(SUM(quantidade <= estoque_minimo), 0) AS reposicao
         FROM produtos'
    )->fetch();
    return [
        'total' => (int) $resumo['total'],
        'valor' => (string) $resumo['valor'],
        'reposicao' => (int) $resumo['reposicao'],
    ];
}

function contarProdutos(array $filtros): int
{
    [$where, $parametros] = condicaoFiltros($filtros);
    $stmt = db()->prepare('SELECT COUNT(*) FROM produtos' . $where);
    $stmt->execute($parametros);
    return (int) $stmt->fetchColumn();
}

function listarProdutos(array $filtros, int $limite, int $offset): array
{
    [$where, $parametros] = condicaoFiltros($filtros);
    $stmt = db()->prepare(
        'SELECT id, nome, descricao, preco, quantidade, estoque_minimo, criado_em FROM produtos'
        . $where . ' ORDER BY ' . sqlOrdenacao($filtros['ordenacao']) . ' LIMIT :limite OFFSET :offset'
    );
    foreach ($parametros as $nome => $valor) {
        $stmt->bindValue(':' . $nome, $valor, PDO::PARAM_STR);
    }
    $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

function precisaRepor(array $produto): bool
{
    return (int) $produto['quantidade'] <= (int) $produto['estoque_minimo'];
}

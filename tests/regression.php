<?php
declare(strict_types=1);

set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

session_save_path(sys_get_temp_dir());
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/paginacao.php';
require_once __DIR__ . '/../includes/listagem.php';
require_once __DIR__ . '/../includes/exportacao.php';

$verificacoes = 0;
function verificar(bool $condicao, string $mensagem): void
{
    global $verificacoes;
    if (!$condicao) {
        throw new RuntimeException($mensagem);
    }
    $verificacoes++;
}

$dados = ['nome' => 'Caderno', 'descricao' => '', 'preco' => '12.50', 'quantidade' => '10', 'estoque_minimo' => '2'];
foreach (['consulta' => ['consultar', 'exportar'], 'editor' => ['consultar', 'exportar', 'editar'], 'admin' => ['consultar', 'exportar', 'editar', 'excluir', 'usuarios', 'backup'], 'invalido' => []] as $perfil => $acoes) {
    foreach (['consultar', 'editar', 'excluir', 'usuarios', 'exportar', 'backup', 'invalida'] as $acao) {
        verificar(pode($perfil, $acao) === in_array($acao, $acoes, true), 'Permissão incorreta');
    }
}
foreach (['=1+1', '+1', '-1', '@SUM(1)', " \t=1+1", "\nNome", "\xEF\xBB\xBF=1+1", "\0=1+1", "\u{200B}=1+1"] as $texto) {
    verificar(textoCsv($texto) === "'" . $texto, 'Fórmula CSV sem proteção');
}
verificar(textoCsv('Café; "Azul"') === 'Café; "Azul"', 'Texto CSV comum alterado');
verificar(valorSql(null) === 'NULL', 'NULL não preservado no SQL');
verificar(valorSql('') === "CONVERT(X'' USING utf8mb4)", 'Texto vazio não preservado no SQL');
$usuarioValido = ['nome' => 'Usuário', 'email' => 'teste@example.com', 'perfil' => 'consulta', 'senha' => 'Senha-segura-123'];
verificar(validarDadosUsuario($usuarioValido) === [], 'Usuário válido rejeitado');
foreach ([['nome' => ''], ['email' => 'inválido'], ['perfil' => 'superadmin'], ['senha' => 'curta'], ['senha' => str_repeat('a', 73)], ['senha' => "Senha-nula-123\0"], ['senha' => ['array']]] as $alteracao) {
    verificar(validarDadosUsuario(array_replace($usuarioValido, $alteracao)) !== [], 'Usuário inválido aceito');
}
foreach (['0', '0.01', '12', '12.5', '99999999.99', '12,50', '1.234,56', '99.999.999,99'] as $preco) {
    $entrada = array_replace($dados, ['preco' => $preco]);
    verificar(validarProduto(lerDadosProduto($entrada), $entrada) === [], "Preço válido rejeitado: $preco");
}
foreach (['', '-1', '1.234', '1e2', '100000000', '99999999.999', 'NaN', '12,345', '1,234.56', '12.34,56', '1.000.000.000,00', '1\n'] as $preco) {
    $entrada = array_replace($dados, ['preco' => $preco]);
    verificar(validarProduto(lerDadosProduto($entrada), $entrada) !== [], "Preço inválido aceito: $preco");
}
foreach ([
    '12,50' => '12.50', '12.5' => '12.50', '0' => '0.00', '0,01' => '0.01',
    ' 1.234,56 ' => '1234.56', '99.999.999,99' => '99999999.99',
] as $entrada => $esperado) {
    verificar(normalizarPreco((string) $entrada) === $esperado, 'Preço normalizado incorretamente');
}
foreach (['nome', 'descricao', 'preco', 'quantidade', 'estoque_minimo'] as $campo) {
    $entrada = array_replace($dados, [$campo => ['valor']]);
    verificar(validarProduto(lerDadosProduto($entrada), $entrada) !== [], "Array aceito em $campo");
}
foreach ([
    ['nome' => '   '],
    ['nome' => str_repeat('á', 121)],
    ['nome' => "\xFF"],
    ['descricao' => "\xFF"],
    ['descricao' => str_repeat('á', 32768)],
] as $alteracao) {
    $entrada = array_replace($dados, $alteracao);
    verificar(validarProduto(lerDadosProduto($entrada), $entrada) !== [], 'Texto inválido aceito');
}
$entrada = array_replace($dados, ['nome' => str_repeat('á', 120), 'descricao' => str_repeat('a', 65535)]);
verificar(validarProduto(lerDadosProduto($entrada), $entrada) === [], 'Texto no limite foi rejeitado');
verificar(lerDadosProduto(['nome' => ' Caderno ', 'preco' => ' 1.20 ']) === [
    'nome' => 'Caderno', 'descricao' => '', 'preco' => '1.20',
    'quantidade' => '', 'estoque_minimo' => '',
], 'Normalização incorreta');
foreach (['quantidade', 'estoque_minimo'] as $campo) {
    foreach (['0', '1', '4294967295'] as $valor) {
        $entrada = array_replace($dados, [$campo => $valor]);
        verificar(validarProduto(lerDadosProduto($entrada), $entrada) === [], "$campo válido rejeitado: $valor");
    }
    foreach (['', '-1', '1.5', '1e2', '4294967296', '99999999999999999999', 'abc'] as $valor) {
        $entrada = array_replace($dados, [$campo => $valor]);
        verificar(validarProduto(lerDadosProduto($entrada), $entrada) !== [], "$campo inválido aceito: $valor");
    }
    $entrada = $dados;
    unset($entrada[$campo]);
    verificar(validarProduto(lerDadosProduto($entrada), $entrada) !== [], "$campo ausente foi aceito");
}
verificar(e('<script>"&') === '&lt;script&gt;&quot;&amp;', 'Escape HTML incorreto');
verificar(formatarPreco('1234.56') === 'R$ 1.234,56', 'Formatação monetária incorreta');
verificar(formatarPreco('429496729457050327.05') === 'R$ 429.496.729.457.050.327,05', 'Total alto perdeu centavos');
verificar(formatarPreco('0.01') === 'R$ 0,01', 'Centavo formatado incorretamente');
verificar(formatarPreco('12.5') === 'R$ 12,50', 'Preço com uma casa decimal formatado incorretamente');

foreach ([
    [0, 1, 1, 1, 0],
    [1, 1, 1, 1, 0],
    [20, 1, 1, 1, 0],
    [21, 2, 2, 2, 20],
    [40, 2, 2, 2, 20],
    [41, 3, 3, 3, 40],
    [41, 999, 3, 3, 40],
    [41, '2', 2, 3, 20],
    [41, 0, 1, 3, 0],
    [41, -1, 1, 3, 0],
    [41, 'abc', 1, 3, 0],
    [41, '1.5', 1, 3, 0],
    [41, ['2'], 1, 3, 0],
    [41, str_repeat('9', 50), 1, 3, 0],
] as [$total, $solicitada, $pagina, $paginas, $offset]) {
    $resultado = paginar($total, $solicitada);
    verificar($resultado === [
        'pagina' => $pagina, 'totalPaginas' => $paginas, 'porPagina' => 20, 'offset' => $offset,
    ], 'Paginação incorreta para ' . json_encode([$total, $solicitada]));
}
parse_str((string) parse_url(urlPagina(2, 'café & papel + "azul"'), PHP_URL_QUERY), $parametros);
verificar($parametros === ['pagina' => '2', 'q' => 'café & papel + "azul"'], 'Busca não foi preservada no link');
verificar(urlPagina(1, '') === 'index.php?pagina=1', 'Link sem busca incorreto');
foreach (['recentes', 'antigos', 'nome_asc', 'nome_desc', 'preco_asc', 'preco_desc'] as $opcao) {
    verificar(validarOrdenacao($opcao) === $opcao, 'Ordenação válida rejeitada');
}
foreach ([null, [], ['nome_asc'], '', 'preco', 'nome DESC; DROP TABLE produtos', 1] as $opcao) {
    verificar(validarOrdenacao($opcao) === 'recentes', 'Ordenação inválida aceita');
}
parse_str((string) parse_url(urlPagina(2, 'café & papel', 'preco_asc'), PHP_URL_QUERY), $parametros);
verificar($parametros === ['pagina' => '2', 'q' => 'café & papel', 'ordenacao' => 'preco_asc'], 'Busca e ordenação perdidas na paginação');
parse_str((string) parse_url(urlPagina(1, '', 'nome_desc'), PHP_URL_QUERY), $parametros);
verificar($parametros === ['pagina' => '1', 'ordenacao' => 'nome_desc'], 'Limpar busca descartou a ordenação');

// Reproduz o cadastro inválido sem precisar de conexão com o banco.
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['PHP_SELF'] = '/create.php';
$_POST = ['csrf_token' => csrfToken(), 'nome' => '<Caderno>', 'descricao' => 'Detalhes', 'preco' => '1.234', 'quantidade' => '12', 'estoque_minimo' => '3'];
ob_start();
$produto = lerDadosProduto($_POST);
$erros = validarProduto($produto, $_POST);
require __DIR__ . '/../form.php';
$html = ob_get_clean();
verificar(str_contains($html, 'action="create.php"'), 'Cadastro inválido mudou para edição');
verificar(str_contains($html, 'value="&lt;Caderno&gt;"'), 'Nome não foi preservado ou escapado');
verificar(str_contains($html, 'value="1.234"'), 'Preço inválido não foi preservado');
verificar(str_contains($html, 'Confira os campos:'), 'Erros de validação não foram exibidos');
verificar(!str_contains($html, 'action="edit.php'), 'Cadastro inválido aponta para edição');
verificar(str_contains($html, 'name="quantidade" type="text" inputmode="numeric" required value="12"'), 'Quantidade não foi preservada');
verificar(str_contains($html, 'name="estoque_minimo" type="text" inputmode="numeric" required value="3"'), 'Estoque mínimo não foi preservado');
verificar(str_contains($html, 'id="preco-erro"'), 'Erro não foi exibido junto ao preço');
verificar(str_contains($html, 'aria-describedby="preco-ajuda preco-erro" aria-invalid="true" autofocus'), 'Preço inválido sem associação acessível ou foco');
verificar(str_contains($html, 'href="#preco"'), 'Resumo não aponta para o campo inválido');

$_POST = ['csrf_token' => csrfToken(), 'nome' => '', 'descricao' => str_repeat('á', 32768), 'preco' => '-1', 'quantidade' => '1.5', 'estoque_minimo' => ['inválido']];
ob_start();
$produto = lerDadosProduto($_POST);
$erros = validarProduto($produto, $_POST);
require __DIR__ . '/../form.php';
$html = ob_get_clean();
verificar(count($erros) === 5, 'Nem todos os campos inválidos foram identificados');
foreach (['nome', 'descricao', 'preco', 'quantidade', 'estoque_minimo'] as $campo) {
    verificar(isset($erros[$campo]), "Erro sem identificação do campo $campo");
    verificar(str_contains($html, 'id="' . $campo . '-erro"'), "Mensagem ausente em $campo");
    verificar(str_contains($html, 'aria-describedby="' . $campo . '-ajuda ' . $campo . '-erro" aria-invalid="true"'), "Associação acessível ausente em $campo");
}
verificar(substr_count($html, ' autofocus') === 1, 'Mais de um campo recebeu foco');
verificar(str_contains($html, 'method="post" novalidate'), 'Formulário não utiliza validação uniforme do servidor');

$_POST = ['csrf_token' => csrfToken()] + array_replace($dados, ['nome' => '', 'preco' => '1.234,56']);
ob_start();
$produto = lerDadosProduto($_POST);
$erros = validarProduto($produto, $_POST);
require __DIR__ . '/../form.php';
$html = ob_get_clean();
verificar(array_keys($erros) === ['nome'], 'Preço brasileiro válido gerou erro');
verificar(str_contains($html, 'value="1.234,56"'), 'Preço brasileiro não foi preservado após erro em outro campo');

$produto = ['id' => 42, 'nome' => 'Caderno', 'descricao' => '', 'preco' => '1.20'];
$erros = [];
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
require __DIR__ . '/../form.php';
$html = ob_get_clean();
verificar(str_contains($html, 'action="edit.php?id=42"'), 'Formulário de edição perdeu o ID');
verificar(str_contains($html, 'Salvar alterações'), 'Edição exibe botão de cadastro');
verificar(str_contains($html, 'value="1,20"'), 'Edição não apresenta preço no formato brasileiro');
verificar(!str_contains($html, 'aria-invalid="true"'), 'Campo válido marcado como inválido');

session_destroy();
echo "$verificacoes verificações passaram.\n";

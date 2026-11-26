<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Lax',
    ]);
    session_start();
}
if (PHP_SAPI !== 'cli') {
    header('Cache-Control: no-store');
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/falhas-banco.php';
require_once __DIR__ . '/autenticacao.php';

function db(): PDO
{
    static $pdo = null;
    if (!$pdo instanceof PDO) {
        $pdo = conectarBanco();
    }
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validarCsrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!is_string($token) || !hash_equals(csrfToken(), $token)) {
        http_response_code(419);
        exit('Sua sessão expirou. Volte à página anterior e tente novamente.');
    }
}

function redirecionar(string $destino): never
{
    header('Location: ' . $destino);
    exit;
}

function definirFlash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

function consumirFlash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

function formatarPreco(string|float|int|null $valor): string
{
    // Os valores DECIMAL do PDO chegam como texto; evita perder centavos em totais altos.
    if (is_string($valor) && preg_match('/\A(-?)([0-9]+)(?:\.([0-9]{1,2}))?\z/', $valor, $partes)) {
        $inteiro = ltrim($partes[2], '0');
        $inteiro = $inteiro !== '' ? $inteiro : '0';
        $inteiro = preg_replace('/\B(?=([0-9]{3})+(?![0-9]))/', '.', $inteiro);
        return 'R$ ' . $partes[1] . $inteiro . ',' . str_pad($partes[3] ?? '', 2, '0');
    }
    return 'R$ ' . number_format((float) $valor, 2, ',', '.');
}

function lerDadosProduto(array $dados): array
{
    $produto = [];
    foreach (['nome', 'descricao', 'preco', 'quantidade', 'estoque_minimo'] as $campo) {
        $valor = $dados[$campo] ?? '';
        $produto[$campo] = is_string($valor) ? trim($valor) : '';
    }
    return $produto;
}

function normalizarPreco(string $valor): ?string
{
    $valor = trim($valor);
    // Separador de milhares só é aceito junto à vírgula decimal: 1.234,56.
    if (preg_match('/\A[0-9]{1,3}(?:\.[0-9]{3})+,[0-9]{1,2}\z/', $valor)) {
        $valor = str_replace('.', '', $valor);
    }
    $valor = str_replace(',', '.', $valor);
    if (!preg_match('/\A([0-9]{1,8})(?:\.([0-9]{1,2}))?\z/', $valor, $partes)) {
        return null;
    }
    $inteiro = ltrim($partes[1], '0');
    return ($inteiro !== '' ? $inteiro : '0') . '.' . str_pad($partes[2] ?? '', 2, '0');
}

function validarProduto(array $produto, array $dadosOriginais): array
{
    $erros = [];
    foreach (['nome', 'descricao', 'preco', 'quantidade', 'estoque_minimo'] as $campo) {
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
            $erros['preco'] = 'Use um valor entre 0,00 e 99.999.999,99, com até duas casas decimais. Ex.: 12,50 ou 1.234,56.';
        }
    }
    foreach (['quantidade' => 'a quantidade disponível', 'estoque_minimo' => 'o estoque mínimo'] as $campo => $rotulo) {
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

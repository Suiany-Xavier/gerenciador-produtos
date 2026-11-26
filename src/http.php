<?php

declare(strict_types=1);

/** Escapa texto para HTML (conteúdo e atributos). Use em toda saída de dados. */
function e(?string $valor): string
{
    return htmlspecialchars($valor ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function enviarCabecalhosSeguranca(): void
{
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header(
        "Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; "
        . "img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'"
    );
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

/** Encerra com HTTP 405 quando o método da requisição não é um dos permitidos. */
function exigirMetodo(string ...$permitidos): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $permitidos, true)) {
        http_response_code(405);
        header('Allow: ' . implode(', ', $permitidos));
        exit('Método não permitido.');
    }
}

function requisicaoPost(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Lê um campo de texto de $_GET/$_POST; arrays e valores ausentes viram ''. */
function textoRequisicao(array $origem, string $campo): string
{
    $valor = $origem[$campo] ?? '';
    return is_string($valor) ? trim($valor) : '';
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

/**
 * Renderiza uma página completa: cabeçalho, templates/{$template}.php e rodapé.
 * Cada template recebe somente as variáveis passadas em $dados.
 */
function renderizar(string $template, array $dados = []): void
{
    incluirTemplate('layout/cabecalho', [
        'tituloPagina' => $dados['tituloPagina'] ?? 'Produtos',
        'usuarioLogado' => $dados['usuarioLogado'] ?? null,
        'flash' => consumirFlash(),
    ]);
    incluirTemplate($template, $dados);
    incluirTemplate('layout/rodape');
}

function incluirTemplate(string $__template, array $__dados = []): void
{
    extract($__dados, EXTR_SKIP);
    require RAIZ_PROJETO . '/templates/' . $__template . '.php';
}

function exibirPaginaErro(int $status, string $titulo, string $mensagem, ?array $usuarioLogado = null): never
{
    http_response_code($status);
    renderizar('erro', [
        'tituloPagina' => $titulo,
        'usuarioLogado' => $usuarioLogado,
        'mensagem' => $mensagem,
        'detalhe' => $status >= 500 ? 'O serviço está temporariamente indisponível.' : null,
    ]);
    exit;
}

/** Última barreira: registra a falha no log e mostra uma página genérica, sem detalhes técnicos. */
function tratarExcecaoNaoCapturada(Throwable $erro): void
{
    if ($erro instanceof PDOException) {
        registrarFalhaBanco($erro, 'nao_tratada');
    } else {
        error_log('[estoque] ' . json_encode([
            'evento' => 'excecao_nao_tratada',
            'tipo' => $erro::class,
            'mensagem' => $erro->getMessage(),
            'arquivo' => $erro->getFile(),
            'linha' => $erro->getLine(),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Erro inesperado. Consulte o log do PHP.\n");
        exit(1);
    }
    if (headers_sent()) {
        exit;
    }
    exibirPaginaErro(500, 'Erro inesperado', 'Ocorreu um erro inesperado. Aguarde um momento e tente novamente.');
}

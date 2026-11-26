<?php
declare(strict_types=1);

function registrarFalhaBanco(PDOException $erro, string $operacao): void
{
    // Usa o log do servidor; não registra parâmetros SQL, POST ou stack trace.
    error_log('[estoque] ' . json_encode([
        'evento' => 'falha_banco',
        'operacao' => $operacao,
        'sqlstate' => (string) $erro->getCode(),
        'codigo_driver' => $erro->errorInfo[1] ?? null,
        'mensagem' => $erro->getMessage(),
        'arquivo' => $erro->getFile(),
        'linha' => $erro->getLine(),
    ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

function exibirFalhaBanco(string $mensagem): never
{
    http_response_code(503);
    $tituloPagina = 'Serviço indisponível';
    require __DIR__ . '/header.php';
    ?>
    <section class="page-heading">
        <div><h1>Não foi possível concluir a operação.</h1><p class="page-subtitle">O serviço está temporariamente indisponível.</p></div>
    </section>
    <div class="alert alert-error" role="alert"><?= e($mensagem) ?></div>
    <a class="button button-secondary" href="index.php">Voltar à lista</a>
    <?php
    require __DIR__ . '/footer.php';
    exit;
}

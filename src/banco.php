<?php

declare(strict_types=1);

/** Conexão única por requisição, criada só quando a primeira consulta precisa dela. */
function db(): PDO
{
    static $pdo = null;
    if (!$pdo instanceof PDO) {
        $pdo = conectarBanco();
    }
    return $pdo;
}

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
    exibirPaginaErro(503, 'Serviço indisponível', $mensagem);
}

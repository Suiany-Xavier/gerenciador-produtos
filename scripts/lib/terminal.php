<?php

declare(strict_types=1);

/**
 * Funções compartilhadas pelos scripts de terminal (criar-admin, definir-admin, popular-exemplos).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Lê uma linha da entrada padrão, sem a quebra de linha final. Retorna null se a entrada terminou.
 * Com $oculto, não mostra o que é digitado (em terminais Unix) e pula uma linha ao final.
 */
function lerLinhaTerminal(bool $oculto = false): ?string
{
    $ocultar = $oculto && stream_isatty(STDIN) && PHP_OS_FAMILY !== 'Windows' && is_callable('shell_exec');
    if ($ocultar) {
        shell_exec('stty -echo');
    }
    try {
        $linha = fgets(STDIN);
    } finally {
        if ($ocultar) {
            shell_exec('stty echo');
        }
        if ($oculto) {
            fwrite(STDOUT, "\n");
        }
    }
    return $linha === false ? null : rtrim($linha, "\r\n");
}

/** Escreve a mensagem na saída de erro e encerra o script com código 1. */
function falhar(string $mensagem): never
{
    fwrite(STDERR, $mensagem . "\n");
    exit(1);
}

/**
 * Explica uma falha do banco com uma dica de solução e a mensagem do driver.
 * A mensagem do driver não contém senhas; parâmetros SQL e stack trace não são exibidos.
 *
 * @param array<int, string> $dicasDoScript dicas específicas, que substituem as gerais pelo código do erro
 */
function explicarErroBanco(PDOException $erro, array $dicasDoScript = []): string
{
    $dicas = $dicasDoScript + [
        1044 => 'O usuário do banco não tem acesso a DB_NAME: confira DB_USER e as permissões (GRANT).',
        1045 => 'Usuário ou senha do banco recusados: confira DB_USER/DB_PASSWORD '
            . '(variáveis exportadas no shell têm prioridade sobre o .env).',
        1049 => 'O banco DB_NAME não existe: importe database.sql.',
        2002 => 'Servidor MySQL inacessível: confira se ele está rodando e DB_HOST/DB_PORT.',
    ];
    $codigo = $erro->errorInfo[1] ?? null;
    return ($dicas[$codigo] ?? 'Erro no banco.') . "\n" . 'Detalhe: ' . $erro->getMessage();
}

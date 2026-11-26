<?php

declare(strict_types=1);

/**
 * Leitura de configuração: variáveis de ambiente reais têm prioridade;
 * em seguida vale o arquivo .env da raiz do projeto (fora da pasta pública).
 */
function env(string $chave, ?string $padrao = null): ?string
{
    $valor = getenv($chave);
    if ($valor !== false) {
        return $valor;
    }
    return valoresArquivoEnv()[$chave] ?? $padrao;
}

/** @return array<string, string> */
function valoresArquivoEnv(?string $caminho = null): array
{
    static $cache = [];
    $caminho ??= dirname(__DIR__) . '/.env';
    if (!array_key_exists($caminho, $cache)) {
        $conteudo = is_readable($caminho) ? file_get_contents($caminho) : false;
        $cache[$caminho] = $conteudo === false ? [] : interpretarEnv($conteudo);
    }
    return $cache[$caminho];
}

/**
 * Interpreta linhas CHAVE=valor. Aceita comentários (#), valores entre aspas
 * simples ou duplas e o prefixo opcional "export".
 *
 * @return array<string, string>
 */
function interpretarEnv(string $conteudo): array
{
    $valores = [];
    foreach (preg_split('/\R/', $conteudo) as $linha) {
        $linha = trim($linha);
        if ($linha === '' || $linha[0] === '#') {
            continue;
        }
        if (!preg_match('/\A(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)\z/', $linha, $partes)) {
            continue;
        }
        $valor = $partes[2];
        if (preg_match('/\A"(.*)"\z/', $valor, $aspas) || preg_match("/\\A'(.*)'\\z/", $valor, $aspas)) {
            $valor = $aspas[1];
        } else {
            // Sem aspas, " #" inicia um comentário no fim da linha.
            $valor = rtrim(preg_replace('/\s+#.*\z/', '', $valor));
        }
        $valores[$partes[1]] = $valor;
    }
    return $valores;
}

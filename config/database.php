<?php

declare(strict_types=1);

require_once __DIR__ . '/ambiente.php';

/**
 * Cria a conexão PDO com o MySQL usando DB_HOST, DB_PORT, DB_NAME, DB_USER e DB_PASSWORD
 * (variáveis de ambiente ou arquivo .env). Veja .env.example.
 */
function conectarBanco(): PDO
{
    $host = env('DB_HOST', '127.0.0.1');
    $port = env('DB_PORT', '3306');
    $database = env('DB_NAME', 'gerenciador_produtos');
    $dsn = "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4";

    // Pdo\Mysql existe a partir do PHP 8.4; a constante antiga foi descontinuada no 8.5.
    $foundRows = defined('Pdo\Mysql::ATTR_FOUND_ROWS')
        ? constant('Pdo\Mysql::ATTR_FOUND_ROWS')
        : constant('PDO::MYSQL_ATTR_FOUND_ROWS');

    $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASSWORD', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        // UPDATE retorna as linhas encontradas, não só as modificadas (ver produto-editar.php).
        $foundRows => true,
    ]);
    // Exibe TIMESTAMPs no mesmo fuso configurado no PHP (APP_TIMEZONE).
    $pdo->exec("SET time_zone = '" . date('P') . "'");
    return $pdo;
}

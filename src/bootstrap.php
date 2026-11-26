<?php

declare(strict_types=1);

/**
 * Ponto de entrada comum de todas as páginas em public/.
 * Carrega a configuração, define o tratamento de erros, a sessão e os módulos da aplicação.
 */

define('RAIZ_PROJETO', dirname(__DIR__));

require_once RAIZ_PROJETO . '/config/ambiente.php';
require_once RAIZ_PROJETO . '/config/database.php';

date_default_timezone_set(env('APP_TIMEZONE', 'America/Sao_Paulo'));

// Em produção, erros nunca aparecem na página; ficam apenas no log do PHP.
$modoDesenvolvimento = env('APP_ENV', 'producao') === 'desenvolvimento';
ini_set('display_errors', $modoDesenvolvimento ? '1' : '0');
ini_set('log_errors', '1');
unset($modoDesenvolvimento);

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/banco.php';
require_once __DIR__ . '/formatacao.php';
require_once __DIR__ . '/autenticacao.php';
require_once __DIR__ . '/usuarios.php';
require_once __DIR__ . '/produtos.php';
require_once __DIR__ . '/listagem.php';
require_once __DIR__ . '/paginacao.php';

set_exception_handler('tratarExcecaoNaoCapturada');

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
    enviarCabecalhosSeguranca();
}

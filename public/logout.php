<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

exigirMetodo('POST');
validarCsrf();
encerrarSessao();
redirecionar('login.php');

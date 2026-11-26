<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$erroLogin = null;
$email = strtolower(textoRequisicao($_POST, 'email'));

try {
    if (usuarioAtual()) {
        redirecionar('index.php');
    }
    if (requisicaoPost()) {
        validarCsrf();
        $senha = $_POST['senha'] ?? '';
        // Entradas fora do formato nem chegam ao banco, mas recebem a mesma mensagem genérica.
        $formatoValido = is_string($senha) && strlen($senha) <= 72 && !str_contains($senha, "\0")
            && validarEmailUsuario($email) === null;
        if ($formatoValido && autenticar($email, $senha)) {
            redirecionar('index.php');
        }
        $erroLogin = 'Não foi possível entrar. Confira o e-mail e a senha. '
            . 'Após 5 tentativas incorretas, aguarde 15 minutos.';
    }
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'login');
    http_response_code(503);
    $erroLogin = 'Não foi possível acessar o serviço. Aguarde um momento e tente novamente.';
}

renderizar('login', [
    'tituloPagina' => 'Entrar',
    'email' => $email,
    'erroLogin' => $erroLogin,
]);

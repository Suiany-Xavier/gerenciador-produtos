<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

// Limite de erros da senha atual por sessão: impede descobrir a senha com uma sessão roubada.
const SENHA_ATUAL_TENTATIVAS_MAXIMAS = 5;

$usuarioLogado = exigirPermissao('consultar');
$erros = [];

if (requisicaoPost()) {
    validarCsrf();
    $nova = $_POST['senha'] ?? '';
    $atual = $_POST['senha_atual'] ?? '';
    if ($erroSenha = validarSenha($nova)) {
        $erros[] = $erroSenha;
    }
    if (!is_string($atual) || $atual === '' || strlen($atual) > 72 || str_contains($atual, "\0")) {
        $erros[] = 'Informe sua senha atual.';
    }
    if (!$erros) {
        try {
            $resultado = alterarPropriaSenha($usuarioLogado, $atual, $nova);
        } catch (PDOException $erro) {
            registrarFalhaBanco($erro, 'alterar_senha');
            exibirFalhaBanco('Não foi possível confirmar a alteração da senha. '
                . 'Tente entrar novamente antes de repetir a operação.');
        }
        if ($resultado === 'ok') {
            unset($_SESSION['tentativas_senha'], $_SESSION['csrf_token']);
            $_SESSION['auth']['versao']++;
            session_regenerate_id(true);
            definirFlash('success', 'Senha alterada. As outras sessões foram encerradas.');
            redirecionar('index.php');
        }
        if ($resultado === 'senha_incorreta') {
            $_SESSION['tentativas_senha'] = ($_SESSION['tentativas_senha'] ?? 0) + 1;
            if ($_SESSION['tentativas_senha'] >= SENHA_ATUAL_TENTATIVAS_MAXIMAS) {
                $_SESSION = [];
                session_regenerate_id(true);
                definirFlash('error', 'Senha atual incorreta muitas vezes. Por segurança, entre novamente.');
                redirecionar('login.php');
            }
            $erros[] = 'A senha atual está incorreta.';
        } else {
            $erros[] = 'Seu acesso mudou. Entre novamente para alterar a senha.';
        }
    }
}

renderizar('senha', [
    'tituloPagina' => 'Alterar senha',
    'usuarioLogado' => $usuarioLogado,
    'erros' => $erros,
]);

<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/bootstrap.php';

$usuarioLogado = exigirPermissao('usuarios');
$erros = [];
$novoUsuario = ['nome' => '', 'email' => '', 'perfil' => 'consulta'];

try {
    if (requisicaoPost()) {
        validarCsrf();
        $acao = $_POST['acao'] ?? '';

        if ($acao === 'criar') {
            $novoUsuario = [
                'nome' => textoRequisicao($_POST, 'nome'),
                'email' => strtolower(textoRequisicao($_POST, 'email')),
                'perfil' => textoRequisicao($_POST, 'perfil'),
            ];
            $senha = $_POST['senha'] ?? '';
            $erros = validarDadosUsuario($novoUsuario + ['senha' => $senha]);
            if (!$erros) {
                try {
                    criarUsuario($novoUsuario['nome'], $novoUsuario['email'], $senha, $novoUsuario['perfil']);
                } catch (PDOException $erro) {
                    if (!emailDuplicado($erro)) {
                        throw $erro;
                    }
                    $erros[] = 'Este e-mail já está cadastrado.';
                }
            }
        } elseif ($acao === 'atualizar') {
            $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
            $perfil = $_POST['perfil'] ?? '';
            $ativo = $_POST['ativo'] ?? '';
            $senha = $_POST['senha'] ?? '';
            $erros = array_values(array_filter([validarPerfil($perfil), validarSenha($senha, false)]));
            if (!$id || $id < 1 || $id === (int) $usuarioLogado['id'] || !in_array($ativo, ['0', '1'], true)) {
                $erros[] = 'Selecione outra conta e informe uma situação válida. '
                    . 'Sua própria conta não pode ser alterada nesta tela.';
            }
            if (!$erros) {
                $erros = atualizarAcessoUsuario($id, $perfil, $ativo, $senha);
            }
        } else {
            $erros[] = 'Ação inválida.';
        }

        if (!$erros) {
            definirFlash('success', 'Usuário salvo com sucesso.');
            redirecionar('usuarios.php');
        }
    }
    $usuarios = listarUsuarios();
} catch (PDOException $erro) {
    registrarFalhaBanco($erro, 'gerenciar_usuarios');
    exibirFalhaBanco('Não foi possível concluir a gestão de usuários. '
        . 'Consulte a lista de usuários antes de repetir uma alteração.');
}

renderizar('usuarios', [
    'tituloPagina' => 'Usuários',
    'usuarioLogado' => $usuarioLogado,
    'erros' => $erros,
    'novoUsuario' => $novoUsuario,
    'usuarios' => $usuarios,
]);

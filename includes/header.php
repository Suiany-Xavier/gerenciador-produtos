<?php
if (!function_exists('consumirFlash')) {
    http_response_code(404);
    exit;
}
$tituloPagina = $tituloPagina ?? 'Produtos';
$usuarioLogado = $usuarioLogado ?? null;
$flash = consumirFlash();
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f7fb">
    <title><?= e($tituloPagina) ?> · Estoque</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="index.php" aria-label="Estoque, página inicial">
            <span class="brand-mark" aria-hidden="true">E</span>
            <span class="brand-copy"><strong>estoque</strong><small>gestão simples</small></span>
        </a>
        <div class="nav-label">MENU</div>
        <nav class="main-nav" aria-label="Navegação principal">
            <?php if ($usuarioLogado): ?>
            <a class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>" href="index.php">
                <span class="nav-icon" aria-hidden="true">▦</span> Produtos
            </a>
            <?php if (pode($usuarioLogado['perfil'], 'editar')): ?><a class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'create.php' ? 'active' : '' ?>" href="create.php">
                <span class="nav-icon" aria-hidden="true">＋</span> Novo produto
            </a><?php endif; ?>
            <?php if (pode($usuarioLogado['perfil'], 'usuarios')): ?><a class="nav-link <?= basename($_SERVER['PHP_SELF']) === 'usuarios.php' ? 'active' : '' ?>" href="usuarios.php"><span class="nav-icon" aria-hidden="true">♙</span> Usuários</a><?php endif; ?>
            <?php else: ?><a class="nav-link active" href="login.php"><span class="nav-icon" aria-hidden="true">↪</span> Entrar</a><?php endif; ?>
        </nav>
        <div class="sidebar-bottom">
            <div class="sidebar-note"><span class="note-dot"></span><span>Seu estoque, em ordem.</span></div>
            <small>Projeto prático · PHP + MySQL</small>
        </div>
    </aside>

    <main class="main-area">
        <header class="topbar">
            <div class="breadcrumb"><span>Painel</span><span class="crumb-sep">/</span><strong><?= e($tituloPagina) ?></strong></div>
            <?php if ($usuarioLogado): ?>
                <div class="topbar-user"><span><?= e($usuarioLogado['nome']) ?> · <?= e(perfis()[$usuarioLogado['perfil']]) ?></span><a href="senha.php">Alterar senha</a><form action="logout.php" method="post"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><button class="button button-secondary" type="submit">Sair</button></form></div>
            <?php endif; ?>
        </header>
        <div class="page-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['tipo']) ?>" role="status">
                    <span><?= e($flash['mensagem']) ?></span>
                    <button class="alert-close" type="button" aria-label="Fechar aviso" onclick="this.parentElement.remove()">×</button>
                </div>
            <?php endif; ?>

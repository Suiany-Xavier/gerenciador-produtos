<section class="page-heading">
    <div>
        <h1>Backup do estoque.</h1>
        <p class="page-subtitle">Baixe uma cópia dos dados para guardar e restaurar quando precisar.</p>
    </div>
    <a class="button button-secondary" href="index.php">Voltar à lista</a>
</section>
<section class="panel form-panel">
    <div class="form-panel-heading"><h2>Produtos e usuários</h2></div>
    <div class="backup-content">
        <p>
            O arquivo SQL inclui a estrutura das tabelas, os produtos, as quantidades e as contas de usuários
            com seus hashes de senha. Guarde-o em um local privado.
        </p>
        <p>Para restaurar, importe o arquivo em um banco vazio. O procedimento completo está no README do projeto.</p>
        <form action="backup.php" method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <button class="button button-primary" type="submit">Baixar backup SQL</button>
        </form>
    </div>
</section>

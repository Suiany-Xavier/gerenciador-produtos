<?php
declare(strict_types=1);

function textoCsv(string $valor): string
{
    // Impede que nomes/descrições sejam executados como fórmulas em planilhas.
    if (preg_match('/\A[\s\p{Z}\x{FEFF}\x{200B}\x00-\x1F]*[=+@-]/u', $valor) || preg_match('/\A[\x00-\x1F\x7F]/', $valor)) {
        return "'" . $valor;
    }
    return $valor;
}

function escreverArquivo($arquivo, string $texto): void
{
    $tamanho = strlen($texto);
    for ($offset = 0; $offset < $tamanho; $offset += $gravado) {
        $gravado = @fwrite($arquivo, substr($texto, $offset));
        if ($gravado === false || $gravado === 0) {
            throw new RuntimeException('Não foi possível gravar o arquivo temporário.');
        }
    }
}

function escreverLinhaCsv($arquivo, array $valores): void
{
    // Monta só uma linha em memória e confere a gravação completa no arquivo final.
    $linha = fopen('php://memory', 'w+');
    try {
        if (fputcsv($linha, $valores, ';', '"', '', "\r\n") === false) {
            throw new RuntimeException('Não foi possível escrever o CSV.');
        }
        rewind($linha);
        escreverArquivo($arquivo, stream_get_contents($linha));
    } finally {
        fclose($linha);
    }
}

function arquivoExportacao()
{
    $arquivo = @tmpfile();
    if ($arquivo === false) {
        throw new RuntimeException('Não foi possível criar o arquivo temporário.');
    }
    return $arquivo;
}

function iniciarSnapshot(PDO $pdo): void
{
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
}

function gerarCsv(PDO $pdo, $arquivo, string $termo, string $ordenacao): void
{
    $ordem = opcoesOrdenacao()[validarOrdenacao($ordenacao)]['sql'];
    iniciarSnapshot($pdo);
    try {
        escreverArquivo($arquivo, "\xEF\xBB\xBF");
        escreverLinhaCsv($arquivo, ['ID', 'Nome', 'Descrição', 'Preço unitário', 'Quantidade', 'Estoque mínimo', 'Criado em', 'Atualizado em']);
        $filtro = $termo !== '' ? ' WHERE nome LIKE :nome OR descricao LIKE :descricao' : '';
        $stmt = $pdo->prepare('SELECT id, nome, descricao, preco, quantidade, estoque_minimo, criado_em, atualizado_em FROM produtos' . $filtro . ' ORDER BY ' . $ordem . ' LIMIT 100 OFFSET :offset');
        for ($offset = 0; ; $offset += 100) {
            if ($termo !== '') {
                $stmt->bindValue(':nome', '%' . $termo . '%');
                $stmt->bindValue(':descricao', '%' . $termo . '%');
            }
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $linhas = $stmt->fetchAll();
            foreach ($linhas as $linha) {
                $linha['preco'] = str_replace('.', ',', (string) $linha['preco']);
                $valores = array_map(static fn ($valor): string => textoCsv((string) $valor), array_values($linha));
                escreverLinhaCsv($arquivo, $valores);
            }
            if (count($linhas) < 100) {
                break;
            }
        }
        if (!@fflush($arquivo)) {
            throw new RuntimeException('Não foi possível concluir o CSV.');
        }
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    }
}

function valorSql(mixed $valor): string
{
    // Literal independente de aspas, barras, controles e do SQL_MODE de destino.
    return $valor === null ? 'NULL' : "CONVERT(X'" . bin2hex((string) $valor) . "' USING utf8mb4)";
}

function gerarBackup(PDO $pdo, $arquivo): void
{
    $fuso = $pdo->query('SELECT @@session.time_zone')->fetchColumn();
    $pdo->exec("SET time_zone = '+00:00'");
    try {
        iniciarSnapshot($pdo);
        escreverArquivo($arquivo, "-- Backup Estoque: produtos e usuarios. Gerado em " . gmdate('Y-m-d H:i:s') . " UTC\n-- Restaure em um banco vazio. Contém dados pessoais e hashes de senha.\nSET @estoque_fuso = @@session.time_zone;\nSET @estoque_modo = @@session.sql_mode;\nSET time_zone = '+00:00';\nSET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\nSET NAMES utf8mb4;\n\n");
        foreach (['produtos', 'usuarios'] as $tabela) {
            $estrutura = $pdo->query('SHOW CREATE TABLE `' . $tabela . '`')->fetch(PDO::FETCH_NUM);
            escreverArquivo($arquivo, $estrutura[1] . ";\n\n");
            for ($offset = 0; ; $offset += 100) {
                $linhas = $pdo->query('SELECT * FROM `' . $tabela . '` ORDER BY id LIMIT 100 OFFSET ' . $offset)->fetchAll();
                foreach ($linhas as $linha) {
                    $colunas = array_map(static fn (string $coluna): string => '`' . str_replace('`', '``', $coluna) . '`', array_keys($linha));
                    escreverArquivo($arquivo, 'INSERT INTO `' . $tabela . '` (' . implode(', ', $colunas) . ') VALUES (' . implode(', ', array_map('valorSql', array_values($linha))) . ");\n");
                }
                if (count($linhas) < 100) {
                    break;
                }
            }
            escreverArquivo($arquivo, "\n");
        }
        escreverArquivo($arquivo, "SET time_zone = @estoque_fuso;\nSET sql_mode = @estoque_modo;\n-- Backup concluído.\n");
        if (!@fflush($arquivo)) {
            throw new RuntimeException('Não foi possível concluir o backup.');
        }
        $pdo->commit();
    } catch (Throwable $erro) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $erro;
    } finally {
        $pdo->exec('SET time_zone = ' . $pdo->quote((string) $fuso));
    }
}

function baixarArquivo($arquivo, string $tipo, string $nome): never
{
    rewind($arquivo);
    header('Content-Type: ' . $tipo);
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Content-Length: ' . fstat($arquivo)['size']);
    header('X-Content-Type-Options: nosniff');
    fpassthru($arquivo);
    fclose($arquivo);
    exit;
}

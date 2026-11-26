<?php

declare(strict_types=1);

function textoCsv(string $valor): string
{
    // Impede que nomes/descrições sejam executados como fórmulas em planilhas.
    $comecaComFormula = preg_match('/\A[\s\p{Z}\x{FEFF}\x{200B}\x00-\x1F]*[=+@-]/u', $valor);
    $comecaComControle = preg_match('/\A[\x00-\x1F\x7F]/', $valor);
    if ($comecaComFormula || $comecaComControle) {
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

/** Escreve no CSV todos os produtos que atendem aos filtros da listagem (lerFiltrosListagem). */
function gerarCsv(PDO $pdo, $arquivo, array $filtros): void
{
    [$where, $parametros] = condicaoFiltros($filtros);
    iniciarSnapshot($pdo);
    try {
        escreverArquivo($arquivo, "\xEF\xBB\xBF");
        escreverLinhaCsv($arquivo, [
            'ID', 'Nome', 'Descrição', 'Preço unitário',
            'Quantidade', 'Estoque mínimo', 'Criado em', 'Atualizado em',
        ]);
        $stmt = $pdo->prepare(
            'SELECT id, nome, descricao, preco, quantidade, estoque_minimo, criado_em, atualizado_em FROM produtos'
            . $where . ' ORDER BY ' . sqlOrdenacao($filtros['ordenacao']) . ' LIMIT 100 OFFSET :offset'
        );
        for ($offset = 0; ; $offset += 100) {
            foreach ($parametros as $nome => $valor) {
                $stmt->bindValue(':' . $nome, $valor, PDO::PARAM_STR);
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
        escreverArquivo(
            $arquivo,
            '-- Backup Estoque: produtos e usuarios. Gerado em ' . gmdate('Y-m-d H:i:s') . " UTC\n"
            . "-- Restaure em um banco vazio. Contém dados pessoais e hashes de senha.\n"
            . "SET @estoque_fuso = @@session.time_zone;\n"
            . "SET @estoque_modo = @@session.sql_mode;\n"
            . "SET time_zone = '+00:00';\n"
            . "SET sql_mode = 'NO_AUTO_VALUE_ON_ZERO';\n"
            . "SET NAMES utf8mb4;\n\n"
        );
        foreach (['produtos', 'usuarios'] as $tabela) {
            $estrutura = $pdo->query('SHOW CREATE TABLE `' . $tabela . '`')->fetch(PDO::FETCH_NUM);
            escreverArquivo($arquivo, $estrutura[1] . ";\n\n");
            for ($offset = 0; ; $offset += 100) {
                // $tabela vem da lista fixa acima e $offset é inteiro: não há entrada do usuário no SQL.
                $linhas = $pdo->query('SELECT * FROM `' . $tabela . '` ORDER BY id LIMIT 100 OFFSET ' . $offset)
                    ->fetchAll();
                foreach ($linhas as $linha) {
                    $colunas = array_map(
                        static fn (string $coluna): string => '`' . str_replace('`', '``', $coluna) . '`',
                        array_keys($linha)
                    );
                    $valores = array_map('valorSql', array_values($linha));
                    escreverArquivo(
                        $arquivo,
                        'INSERT INTO `' . $tabela . '` (' . implode(', ', $colunas) . ') '
                        . 'VALUES (' . implode(', ', $valores) . ");\n"
                    );
                }
                if (count($linhas) < 100) {
                    break;
                }
            }
            escreverArquivo($arquivo, "\n");
        }
        escreverArquivo(
            $arquivo,
            "SET time_zone = @estoque_fuso;\nSET sql_mode = @estoque_modo;\n-- Backup concluído.\n"
        );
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

/**
 * Gera o arquivo completo em uma pasta temporária e só então envia o download.
 * Em caso de falha, nada parcial é enviado: registra no log e mostra a página 503.
 *
 * @param callable(PDO, resource): void $gerador
 */
function enviarExportacao(callable $gerador, string $operacao, string $tipo, string $nome): never
{
    $arquivo = null;
    try {
        $arquivo = arquivoExportacao();
        $gerador(db(), $arquivo);
    } catch (PDOException | RuntimeException $erro) {
        if (is_resource($arquivo)) {
            fclose($arquivo);
        }
        if ($erro instanceof PDOException) {
            registrarFalhaBanco($erro, $operacao);
        } else {
            error_log('[estoque] Falha ao criar arquivo temporário: ' . $operacao);
        }
        exibirFalhaBanco('Não foi possível gerar ' . ($operacao === 'gerar_backup' ? 'o backup' : 'a exportação')
            . '. Aguarde um momento e tente novamente.');
    }
    baixarArquivo($arquivo, $tipo, $nome);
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

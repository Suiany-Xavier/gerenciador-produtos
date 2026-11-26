<?php

declare(strict_types=1);

/**
 * Insere produtos fictícios para testar o sistema no navegador (filtros, faixa de preço, paginação).
 * Uso:
 *   php scripts/popular-exemplos.php
 *
 * Só insere se a tabela produtos estiver vazia. Não lê nem altera a tabela usuarios.
 * Para remover os exemplos depois, apague os produtos pela tela ou com: DELETE FROM produtos;
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/database.php';

// [nome, descrição, preço, quantidade, estoque mínimo]
// Reposição = quantidade <= estoque mínimo (mesma regra de precisaRepor() em src/produtos.php).
$produtos = [
    // Papelaria
    ['Caneta esferográfica azul (caixa c/ 50)', 'Ponta média 1,0 mm, tinta azul de secagem rápida.', '42.90', 35, 10],
    ['Caneta esferográfica preta (caixa c/ 50)', 'Ponta média 1,0 mm, tinta preta de secagem rápida.', '42.90', 4, 10],
    ['Lápis grafite HB (caixa c/ 12)', 'Lápis sextavado com grafite resistente, ideal para escrita e desenho.', '9.50', 60, 15],
    ['Borracha branca macia', 'Borracha atóxica que não mancha o papel.', '1.20', 120, 30],
    ['Apontador com depósito', 'Apontador de plástico com lâmina de aço e depósito para resíduos.', '3.75', 48, 12],
    ['Caderno universitário 10 matérias', 'Capa dura, 200 folhas pautadas, espiral reforçada.', '27.90', 22, 8],
    ['Bloco de notas adesivas 76x76 mm', 'Bloco com 100 folhas amarelas reposicionáveis.', '6.40', 3, 20],
    ['Papel sulfite A4 75 g/m² (resma)', 'Resma com 500 folhas brancas, 210 x 297 mm.', '32.50', 80, 25],
    ['Papel sulfite A4 (caixa c/ 10 resmas)', 'Caixa com 10 resmas de 500 folhas, 75 g/m².', '299.00', 6, 2],
    ['Marca-texto amarelo', 'Ponta chanfrada, tinta fluorescente à base de água.', '3.90', 0, 15],
    ['Grampeador de mesa 26/6', 'Estrutura metálica, capacidade para 25 folhas.', '34.90', 14, 5],
    ['Grampos 26/6 (caixa c/ 5.000)', 'Grampos galvanizados compatíveis com grampeadores 26/6.', '7.80', 40, 10],
    ['Clipes niquelados nº 2/0 (caixa c/ 100)', 'Clipes de aço niquelado, 33 mm.', '4.30', 55, 10],
    ['Pasta suspensa kraft (pacote c/ 10)', 'Pastas com haste plástica, visor e etiqueta.', '24.90', 10, 10],
    ['Envelope pardo A4 (pacote c/ 50)', 'Envelopes kraft 229 x 324 mm, 80 g/m².', '38.00', 18, 5],
    ['Fita adesiva transparente 45 mm x 45 m', 'Fita para embalagens, alta aderência.', '5.60', 72, 20],
    ['Tesoura escolar sem ponta', 'Lâminas de aço inox, cabo emborrachado, 13 cm.', '6.90', 30, 10],
    ['Cola bastão 40 g', 'Cola atóxica, lavável, não enruga o papel.', '8.20', 25, 10],

    // Informática
    ['Mouse óptico USB', 'Mouse com fio, 1.200 DPI, três botões.', '29.90', 45, 10],
    ['Mouse sem fio 2.4 GHz', 'Receptor nano USB, 1.600 DPI, pilha AA inclusa.', '69.90', 2, 8],
    ['Teclado ABNT2 USB', 'Teclado com fio, teclas silenciosas e resistente a respingos.', '79.90', 20, 6],
    ['Kit teclado e mouse sem fio', 'Conjunto ABNT2 com receptor único USB.', '159.90', 9, 4],
    ['Monitor LED 24" Full HD', 'Painel IPS 1920 x 1080, 75 Hz, entradas HDMI e VGA.', '899.00', 7, 3],
    ['Monitor 27" QHD IPS', 'Resolução 2560 x 1440, 100 Hz, ajuste de altura.', '1899.00', 1, 2],
    ['Notebook 15,6" Core i5 16 GB', 'SSD de 512 GB, tela Full HD antirreflexo, Windows 11.', '4299.00', 5, 2],
    ['Notebook 14" Core i7 32 GB', 'SSD de 1 TB, tela 2.8K, carcaça em alumínio.', '7899.90', 2, 1],
    ['Webcam Full HD com microfone', 'Resolução 1080p a 30 fps, foco automático, clipe para monitor.', '249.90', 12, 4],
    ['Headset USB com cancelamento de ruído', 'Microfone com haste flexível e controle de volume no cabo.', '189.00', 16, 5],
    ['Pen drive 64 GB USB 3.0', 'Leitura de até 100 MB/s, corpo metálico.', '39.90', 64, 15],
    ['SSD externo 1 TB USB-C', 'Leitura de até 1.050 MB/s, resistente a quedas.', '549.00', 0, 3],
    ['HD externo 2 TB', 'Disco portátil USB 3.0, compatível com Windows e macOS.', '459.90', 8, 3],
    ['Cabo HDMI 2.0 1,8 m', 'Suporte a 4K a 60 Hz, conectores banhados a ouro.', '24.90', 90, 20],
    ['Hub USB-C 7 em 1', 'HDMI 4K, 3 portas USB 3.0, leitor SD/microSD e carregamento PD.', '199.90', 11, 4],
    ['Roteador Wi-Fi 6 dual band', 'Velocidade de até 1.800 Mbps, 4 antenas externas.', '429.00', 6, 2],
    ['Nobreak 1200 VA bivolt', 'Seis tomadas, autonomia para estação de trabalho completa.', '1249.00', 3, 3],
    ['Impressora multifuncional laser', 'Monocromática, imprime, copia e digitaliza, Wi-Fi.', '1699.00', 4, 1],
    ['Toner para impressora laser', 'Cartucho compatível, rendimento de 1.600 páginas.', '149.90', 5, 6],
    ['Filtro de linha 6 tomadas', 'Proteção contra surtos, cabo de 1,5 m, padrão brasileiro.', '49.90', 27, 8],

    // Limpeza
    ['Detergente neutro 500 ml', 'Detergente líquido biodegradável para louças.', '2.79', 150, 40],
    ['Desinfetante lavanda 2 L', 'Elimina 99,9% dos germes, perfume duradouro.', '11.90', 36, 12],
    ['Água sanitária 2 L', 'Alvejante e desinfetante à base de hipoclorito de sódio.', '7.49', 8, 12],
    ['Álcool 70% líquido 1 L', 'Indicado para limpeza e desinfecção de superfícies.', '9.90', 44, 15],
    ['Sabonete líquido refil 5 L', 'Sabonete neutro para dispensers, pH balanceado.', '39.90', 6, 3],
    ['Papel toalha interfolhado (fardo)', 'Fardo com 1.000 folhas brancas, 20 x 21 cm.', '18.90', 25, 10],
    ['Papel higiênico folha dupla (fardo c/ 64)', 'Rolos de 30 m, folha dupla, neutro.', '109.90', 12, 4],
    ['Saco de lixo 100 L (pacote c/ 100)', 'Sacos pretos reforçados para lixeiras grandes.', '49.90', 1, 5],
    ['Esponja dupla face (pacote c/ 4)', 'Lado macio para louças e lado abrasivo para sujeira pesada.', '5.99', 70, 20],
    ['Pano de microfibra 40x40 cm', 'Não solta fiapos, ideal para vidros e telas.', '4.50', 85, 20],
    ['Luva de borracha tamanho M', 'Luva de látex com forro de algodão, antiderrapante.', '6.20', 30, 10],
    ['Limpador multiuso 500 ml', 'Remove gordura de pias, fogões e azulejos.', '4.89', 60, 20],

    // Copa
    ['Café torrado e moído 500 g', 'Café tradicional, embalado a vácuo.', '24.90', 14, 6],
    ['Copo descartável 200 ml (pacote c/ 100)', 'Copos de polipropileno, translúcidos.', '6.50', 0, 10],
];

try {
    $pdo = conectarBanco();
    // Impede que duas execuções simultâneas insiram os exemplos em dobro.
    if (!$pdo->query("SELECT GET_LOCK('estoque_popular_exemplos', 10)")->fetchColumn()) {
        throw new RuntimeException('Não foi possível bloquear a inserção.');
    }
    try {
        $existentes = (int) $pdo->query('SELECT COUNT(*) FROM produtos')->fetchColumn();
        if ($existentes > 0) {
            fwrite(STDERR, "A tabela produtos já tem {$existentes} produto(s). Nada foi inserido.\n"
                . "Este script só insere exemplos em uma tabela vazia.\n");
            exit(1);
        }

        // criado_em escalonado (do mais antigo ao mais recente) para a ordenação por data fazer sentido.
        $stmt = $pdo->prepare(
            'INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo, criado_em, atualizado_em)
             VALUES (:nome, :descricao, :preco, :quantidade, :estoque_minimo,
                     NOW() - INTERVAL :horas1 HOUR, NOW() - INTERVAL :horas2 HOUR)'
        );
        $total = count($produtos);
        $inseridos = 0;
        $pdo->beginTransaction();
        foreach ($produtos as $i => [$nome, $descricao, $preco, $quantidade, $minimo]) {
            $horas = ($total - $i) * 7;
            $stmt->execute([
                'nome' => $nome,
                'descricao' => $descricao,
                'preco' => $preco,
                'quantidade' => $quantidade,
                'estoque_minimo' => $minimo,
                'horas1' => $horas,
                'horas2' => $horas,
            ]);
            $inseridos++;
        }
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->query("SELECT RELEASE_LOCK('estoque_popular_exemplos')");
    }

    $repor = count(array_filter($produtos, fn (array $p): bool => $p[3] <= $p[4]));
    $precos = array_map('floatval', array_column($produtos, 2));
    fwrite(STDOUT, sprintf(
        "%d produtos inseridos.\n  Para repor: %d\n  Preços de R$ %s a R$ %s\n",
        $inseridos,
        $repor,
        number_format(min($precos), 2, ',', '.'),
        number_format(max($precos), 2, ',', '.')
    ));
} catch (PDOException $erro) {
    $dicas = [
        1044 => 'O usuário do banco não tem acesso a DB_NAME: confira DB_USER e as permissões (GRANT).',
        1045 => 'Usuário ou senha do banco recusados: confira DB_USER/DB_PASSWORD '
            . '(variáveis exportadas no shell têm prioridade sobre o .env).',
        1049 => 'O banco DB_NAME não existe: importe database.sql.',
        1146 => 'A tabela produtos não existe: importe database.sql.',
        1054 => 'A tabela produtos está desatualizada: aplique as migrações.',
        2002 => 'Servidor MySQL inacessível: confira se ele está rodando e DB_HOST/DB_PORT.',
    ];
    $codigo = $erro->errorInfo[1] ?? null;
    fwrite(STDERR, "Não foi possível inserir os exemplos. Nenhum produto foi gravado.\n"
        . ($dicas[$codigo] ?? 'Erro no banco.') . "\n"
        . 'Detalhe: ' . $erro->getMessage() . "\n");
    exit(1);
} catch (Throwable $erro) {
    fwrite(STDERR, 'Não foi possível inserir os exemplos: ' . get_class($erro) . ': ' . $erro->getMessage() . "\n");
    exit(1);
}

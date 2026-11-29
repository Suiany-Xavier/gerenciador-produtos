-- DADOS DE DEMONSTRAÇÃO (opcional). Importe depois do database.sql.
-- Cria um administrador de demonstração e 12 produtos de exemplo.
--
--   E-mail: admin@exemplo.com
--   Senha:  Demo-Estoque-2026
--
-- Use somente para avaliação ou testes locais. Não importe em um ambiente real:
-- a senha é pública. Se precisar manter o banco, troque a senha pela tela
-- "Alterar senha" ou exclua este usuário.
--
-- Pode ser importado mais de uma vez: o usuário só é inserido se o e-mail ainda
-- não existir, e cada produto só é inserido se não houver outro com o mesmo nome.
-- Para usar outro nome de banco, troque "gerenciador_produtos" na linha abaixo.
USE gerenciador_produtos;
SET NAMES utf8mb4;

-- Hash bcrypt (custo 12) da senha acima, gerado com password_hash(), igual ao do sistema.
INSERT INTO usuarios (nome, email, senha_hash, perfil, ativo)
SELECT 'Administrador (demonstração)', 'admin@exemplo.com',
       '$2y$12$rxm9k6WMd8TB5pzUnNtPLevADElOzR2MMBhLlAcZk/9bZwyszHKJ2', 'admin', 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM usuarios WHERE email = 'admin@exemplo.com');

-- Alguns itens ficam com quantidade igual ou abaixo do mínimo para mostrar o aviso de reposição.
INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo)
SELECT d.nome, d.descricao, d.preco, d.quantidade, d.estoque_minimo
FROM (
    SELECT 'Caneta esferográfica azul (caixa c/ 50)' AS nome, 'Ponta média 1,0 mm, tinta azul de secagem rápida.' AS descricao, 42.90 AS preco, 35 AS quantidade, 10 AS estoque_minimo
    UNION ALL SELECT 'Caderno universitário 10 matérias', 'Capa dura, 200 folhas pautadas, espiral reforçada.', 27.90, 22, 8
    UNION ALL SELECT 'Bloco de notas adesivas 76x76 mm', 'Bloco com 100 folhas amarelas reposicionáveis.', 6.40, 3, 20
    UNION ALL SELECT 'Papel sulfite A4 75 g/m² (resma)', 'Resma com 500 folhas brancas, 210 x 297 mm.', 32.50, 80, 25
    UNION ALL SELECT 'Mouse óptico USB', 'Mouse com fio, 1.200 DPI, três botões.', 29.90, 45, 10
    UNION ALL SELECT 'Teclado ABNT2 USB', 'Teclado com fio, teclas silenciosas e resistente a respingos.', 79.90, 20, 6
    UNION ALL SELECT 'Monitor LED 24" Full HD', 'Painel IPS 1920 x 1080, 75 Hz, entradas HDMI e VGA.', 899.00, 7, 3
    UNION ALL SELECT 'Notebook 15,6" Core i5 16 GB', 'SSD de 512 GB, tela Full HD antirreflexo, Windows 11.', 4299.00, 5, 2
    UNION ALL SELECT 'SSD externo 1 TB USB-C', 'Leitura de até 1.050 MB/s, resistente a quedas.', 549.00, 0, 3
    UNION ALL SELECT 'Detergente neutro 500 ml', 'Detergente líquido biodegradável para louças.', 2.79, 150, 40
    UNION ALL SELECT 'Saco de lixo 100 L (pacote c/ 100)', 'Sacos pretos reforçados para lixeiras grandes.', 49.90, 1, 5
    UNION ALL SELECT 'Café torrado e moído 500 g', 'Café tradicional, embalado a vácuo.', 24.90, 14, 6
) AS d
WHERE NOT EXISTS (SELECT 1 FROM produtos p WHERE p.nome = d.nome);

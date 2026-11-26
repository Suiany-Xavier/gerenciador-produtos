# Sistema de Gerenciamento de Produtos

Aplicação web em PHP e MySQL para cadastrar, consultar, editar, pesquisar e excluir produtos de um estoque, com login, perfis de acesso, exportação CSV e backup.

Feita em PHP puro, sem frameworks, para praticar os fundamentos de uma aplicação web segura: organização em camadas, consultas preparadas, controle de sessão e permissões, tratamento de falhas e testes automatizados.

## Telas

![Lista de produtos com filtros e resumo do estoque](docs/screenshots/lista-produtos.png)

![Cadastro de produto com validação](docs/screenshots/cadastro-produto.png)

![Gestão de usuários e perfis](docs/screenshots/usuarios.png)

![Tela de login](docs/screenshots/login.png)

## Recursos

- **CRUD de produtos:** nome, descrição, preço unitário, quantidade disponível e estoque mínimo.
- **Estoque:** aviso de reposição quando a quantidade é igual ou inferior ao mínimo; valor total do estoque (preço × quantidade).
- **Listagem:** busca por nome ou descrição, filtro "só para repor", faixa de preço, ordenação (nome, preço ou data), paginação numerada e escolha de 10, 20 ou 50 itens por página. Busca e filtros são mantidos entre páginas e na exportação.
- **Validação:** mensagens junto aos campos, dados preservados após erro, preços no formato brasileiro (`12,50` ou `1.234,56`).
- **Usuários e permissões:** login com senha em hash bcrypt, perfis Consulta, Editor e Administrador, bloqueio após 5 senhas erradas, sessões com expiração.
- **Exportação CSV** dos resultados filtrados e **backup SQL** completo (somente administrador).
- **Segurança:** consultas preparadas (PDO), escape de HTML, proteção CSRF, cabeçalhos de segurança (CSP, anti-clickjacking) e apenas a pasta `public/` exposta na web.
- Layout responsivo para computador e celular.

## Tecnologias

- **Back-end:** PHP 8 (sem frameworks), PDO e sessões nativas
- **Banco de dados:** MySQL 8 (InnoDB, utf8mb4)
- **Front-end:** HTML, CSS e JavaScript puro, sem bibliotecas
- **Testes:** script PHP sem dependências e suíte de integração em Python 3 (biblioteca padrão), com MySQL e servidor PHP temporários

## Requisitos

- PHP 8.1 ou superior com as extensões `pdo_mysql` e `mbstring`.
- MySQL 8 (ou MariaDB compatível).
- Apache (XAMPP/WAMP) ou o servidor embutido do PHP para desenvolvimento.

## Instalação rápida

```bash
# 1. Crie o banco e as tabelas
mysql -u root -p < database.sql

# 2. Configure a conexão
cp .env.example .env        # depois edite DB_USER e DB_PASSWORD

# 3. Crie o primeiro administrador (a senha é pedida no terminal)
php scripts/criar-admin.php "Seu Nome" "seu-email@example.com"

# 4. Rode a aplicação
php -S localhost:8000 -t public
```

Acesse `http://localhost:8000` e entre com o e-mail e a senha do administrador.

Para testar com dados prontos, insira 52 produtos fictícios (só funciona com a tabela vazia):

```bash
php scripts/popular-exemplos.php
```

### Usando XAMPP / WAMP

1. Inicie o Apache e o MySQL no painel do XAMPP.
2. Importe `database.sql` pelo phpMyAdmin (aba **Importar**).
3. Copie a pasta do projeto para `htdocs` e crie o `.env` a partir do `.env.example`.
4. Crie o administrador pelo terminal (passo 3 acima).
5. Acesse `http://localhost/gerenciador-produtos/`.

O arquivo `.htaccess` da raiz direciona todas as requisições para `public/`. Assim, `config/`, `src/`, `tests/`, `.env` e os demais arquivos privados ficam inacessíveis pelo navegador (exige `mod_rewrite`, ativo por padrão no XAMPP; sem ele, o acesso é bloqueado). Em um servidor de produção, prefira apontar o `DocumentRoot` (ou VirtualHost) diretamente para a pasta `public/`.

## Configuração (`.env`)

A aplicação lê as configurações de variáveis de ambiente ou, na falta delas, do arquivo `.env` na raiz do projeto. O `.env` **não vai para o Git** (está no `.gitignore`); use o `.env.example` como modelo.

| Variável                  | Padrão                 | Descrição                                                                                   |
| ------------------------- | ---------------------- | ------------------------------------------------------------------------------------------- |
| `APP_ENV`                 | `producao`             | Use `desenvolvimento` para ver os erros na página. Em produção, eles vão apenas para o log. |
| `APP_TIMEZONE`            | `America/Sao_Paulo`    | Fuso usado para exibir datas (PHP e sessão MySQL).                                          |
| `DB_HOST` / `DB_PORT`     | `127.0.0.1` / `3306`   | Servidor MySQL.                                                                             |
| `DB_NAME`                 | `gerenciador_produtos` | Nome do banco.                                                                              |
| `DB_USER` / `DB_PASSWORD` | `root` / vazia         | Credenciais. Prefira um usuário próprio (abaixo).                                           |

### Usuário MySQL da aplicação (recomendado)

Não use `root` fora do computador de desenvolvimento. Crie um usuário com apenas as permissões de que a aplicação precisa:

```sql
CREATE USER 'estoque_app'@'localhost' IDENTIFIED BY 'troque-por-uma-senha-forte';
GRANT SELECT, INSERT, UPDATE, DELETE ON gerenciador_produtos.* TO 'estoque_app'@'localhost';
```

Coloque esse usuário e a senha em `DB_USER` e `DB_PASSWORD`. Migrações e restaurações de backup continuam sendo feitas com um usuário administrativo.

## Primeiro administrador e recuperação de acesso

Não há conta padrão. Depois de criar o banco e o `.env`, crie o primeiro administrador pelo terminal:

```bash
php scripts/criar-admin.php "Seu Nome" "seu-email@example.com"
```

A senha é pedida no terminal, sem aparecer na tela (mínimo de 12 caracteres e até 72 bytes), e nunca é passada como argumento. Para automação, o script também lê a variável `ESTOQUE_ADMIN_PASSWORD`. Ele se recusa a rodar se já existir um administrador; os demais acessos são criados na tela **Usuários**.

Se perder a senha do administrador:

```bash
php scripts/definir-admin.php
```

O script pede o e-mail e a nova senha (com confirmação). Se a conta existir, ele redefine a senha, torna a conta administradora ativa, remove o bloqueio e encerra as sessões abertas, mas só depois de pedir confirmação. Se a conta não existir, ele cria uma nova conta de administrador.

## Perfis e permissões

| Perfil        | Consultar, buscar e exportar CSV | Cadastrar e editar | Excluir produtos | Usuários e backup |
| ------------- | -------------------------------- | ------------------ | ---------------- | ----------------- |
| Consulta      | Sim                              | Não                | Não              | Não               |
| Editor        | Sim                              | Sim                | Não              | Não               |
| Administrador | Sim                              | Sim                | Sim              | Sim               |

- Não há conta ou senha padrão nem cadastro público (veja [Primeiro administrador](#primeiro-administrador-e-recuperação-de-acesso)).
- As permissões são verificadas no servidor a cada requisição. Alterar perfil, redefinir senha ou desativar uma conta encerra as sessões abertas dela. O administrador não pode alterar a própria conta pela tela de usuários, e sempre resta ao menos um administrador ativo.
- Sessões expiram após 30 minutos sem atividade ou 8 horas de uso. Após 5 senhas incorretas no login, a conta fica bloqueada por 15 minutos (um administrador pode desbloqueá-la salvando o acesso). Na troca de senha, 5 erros da senha atual encerram a sessão.
- Cookies usam `HttpOnly` e `SameSite=Lax`, e recebem `Secure` sob HTTPS. Ao publicar, configure HTTPS no servidor.

## Atualização de um banco existente

Novas instalações já recebem tudo pelo `database.sql`. Para atualizar um banco criado com uma versão anterior, execute **uma única vez**, em ordem, as migrações que ainda não foram aplicadas, já com o banco selecionado (troque o nome se o seu banco for outro):

```bash
mysql -u root -p gerenciador_produtos < migrations/001_controle_quantidade.sql
mysql -u root -p gerenciador_produtos < migrations/002_login_permissoes.sql
mysql -u root -p gerenciador_produtos < migrations/003_preco_check_indices.sql
```

| Migração | O que faz                                                                                                                                  |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| `001`    | Adiciona `quantidade` e `estoque_minimo` (iniciam em zero; edite os produtos para informar o estoque real).                                |
| `002`    | Cria a tabela `usuarios`. Depois, crie o primeiro administrador.                                                                           |
| `003`    | Troca `DECIMAL UNSIGNED` (descontinuado no MySQL 8) por uma regra `CHECK (preco >= 0)` e adiciona índices para ordenação por data e preço. |

Faça um backup antes de migrar. Reimportar `database.sql` não altera tabelas existentes.

## Exportação CSV e backup

**CSV:** na lista de produtos, clique em **Exportar CSV**. O arquivo traz todos os resultados da busca e dos filtros atuais, na ordenação escolhida, sem limite de página. Usa UTF-8 com BOM, separador `;` e vírgula decimal, para abrir direto em planilhas no formato brasileiro. Textos que poderiam ser interpretados como fórmulas recebem um apóstrofo de proteção.

**Backup SQL (administrador):** clique em **Backup** → **Baixar backup SQL**. O arquivo contém estrutura, índices, contadores e dados das tabelas `produtos` e `usuarios`, incluindo hashes de senha. Não inclui usuários do MySQL, configuração nem arquivos do projeto.

Os arquivos são gerados em uma pasta temporária do sistema e só são enviados depois de completos; nada fica salvo em pasta pública. As leituras usam uma transação consistente, em lotes de 100 registros, e não exigem `mysqldump`. Guarde os backups em local privado, de preferência em outro dispositivo, e teste a restauração periodicamente.

### Restaurar um backup

Restaure sempre em **um banco novo e vazio**. O arquivo já contém a estrutura completa; não importe `database.sql` nem as migrações antes.

```bash
mysql -u root -p -e "CREATE DATABASE gerenciador_restaurado CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p gerenciador_restaurado < /caminho/backup-estoque.sql
```

No phpMyAdmin: crie um banco vazio com `utf8mb4_unicode_ci`, selecione-o e use **Importar**.

Confira os dados restaurados. Para colocar a cópia em uso, faça a troca em uma janela de manutenção: encerre as sessões PHP antigas, ajuste `DB_NAME` no `.env` e entre novamente. Preserve o banco anterior até confirmar que a restauração funcionou.

## Falhas e logs

Falhas de banco retornam HTTP 503 com uma mensagem amigável, e erros inesperados retornam HTTP 500, sempre sem detalhes técnicos na página. Em falhas ao cadastrar ou editar, os dados digitados permanecem no formulário; antes de repetir a operação, confira na lista se ela foi aplicada.

Os detalhes vão para o log de erros do PHP com o prefixo `[estoque]` (operação, SQLSTATE, mensagem, arquivo e linha; nunca senhas ou dados do formulário). No servidor embutido, o log aparece no terminal. Para outro destino, configure `error_log` no `php.ini` com um caminho fora da pasta pública e de acesso restrito.

## Testes

```bash
# Validação, formulários, filtros, paginação e .env (sem banco de dados)
php tests/regression.php

# Respostas HTTP com o banco indisponível (requer Python 3)
python3 tests/database-errors.py

# Integração completa com MySQL 8 descartável (requer Python 3, mysql e mysqld no PATH)
python3 tests/mysql-integration.py
```

A suíte de integração inicializa uma instância MySQL temporária e um servidor PHP próprios, com portas, socket e credenciais exclusivos; não usa o MySQL do projeto nem as variáveis `DB_*` locais. Os 33 testes cobrem instalação e migrações, os quatro fluxos do CRUD, busca, filtros, ordenação e paginação, escape HTML, CSRF, cabeçalhos de segurança, arquivos privados não servidos, falhas SQL, autenticação, permissões, sessões, CSV, backup com restauração real e os scripts de terminal. Ao final, tudo é removido.

Para verificar a sintaxe de todos os arquivos PHP:

```bash
for f in $(git ls-files '*.php'); do php -l "$f"; done
```

## Estrutura

```text
gerenciador-produtos/
├── public/                 # Única pasta acessível pela web
│   ├── index.php           # Lista de produtos (busca, filtros, paginação)
│   ├── produto-novo.php    # Cadastro
│   ├── produto-editar.php  # Edição
│   ├── produto-excluir.php # Exclusão (POST)
│   ├── login.php, logout.php, senha.php
│   ├── usuarios.php        # Gestão de usuários (admin)
│   ├── exportar.php        # Download CSV
│   ├── backup.php          # Download do backup SQL (admin)
│   └── assets/             # style.css e app.js
├── src/                    # Lógica da aplicação
│   ├── bootstrap.php       # Inicialização: configuração, erros, sessão, cabeçalhos
│   ├── http.php            # Escape, CSRF, mensagens, redirecionamento, templates
│   ├── banco.php           # Conexão única e registro de falhas
│   ├── produtos.php        # Validação e consultas de produtos
│   ├── listagem.php        # Filtros, ordenação e links da listagem
│   ├── paginacao.php
│   ├── autenticacao.php    # Login, sessão e permissões
│   ├── usuarios.php        # Validação e operações de usuários
│   ├── formatacao.php      # Preços em formato brasileiro
│   └── exportacao.php      # CSV e backup
├── templates/              # HTML das páginas (layout, formulários, listas)
├── config/                 # Leitura do .env e conexão PDO
├── migrations/             # Atualizações de bancos existentes
├── scripts/                # Ferramentas de terminal
│   ├── criar-admin.php     # Primeiro administrador
│   ├── definir-admin.php   # Recuperação de acesso de administrador
│   ├── popular-exemplos.php  # Produtos fictícios para testes e prints
│   └── lib/terminal.php    # Funções comuns dos scripts
├── tests/                  # Testes de regressão e de integração
├── docs/screenshots/       # Imagens usadas neste README
├── database.sql            # Criação do banco do zero
├── .env.example
├── .htaccess               # Redireciona para public/ no Apache/XAMPP
└── LICENSE
```

Cada página em `public/` segue o mesmo fluxo: verifica a permissão, lê a requisição, chama as funções de `src/` e renderiza um template com `renderizar()`. Os templates recebem só as variáveis que a página passa e escapam toda saída com `e()`.

## Modelo de dados

- **`produtos`:** `id` (PK, auto incremento), `nome` `VARCHAR(120)`, `descricao` `TEXT`, `preco` `DECIMAL(10,2)` com `CHECK (preco >= 0)`, `quantidade` e `estoque_minimo` `INT UNSIGNED`, `criado_em` e `atualizado_em`. Índices em `nome`, `criado_em` e `preco`.
- **`usuarios`:** `id` (PK), `nome`, `email` (único), `senha_hash` (bcrypt), `perfil` (`consulta`, `editor` ou `admin`), `ativo`, `versao_sessao` (invalida sessões), `tentativas` e `bloqueado_ate` (bloqueio de login) e `criado_em`.

As tabelas ainda não se relacionam, por isso não há chaves estrangeiras.

## Licença

Distribuído sob a licença MIT. Veja [LICENSE](LICENSE).

## Contato

Feito por **Suiany Xavier**.

[![GitHub](https://img.shields.io/badge/GitHub-Suiany--Xavier-181717?logo=github)](https://github.com/Suiany-Xavier)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-Suiany%20Xavier-0077B5?logo=linkedin)](https://www.linkedin.com/in/suiany-xavier-b90668338/)

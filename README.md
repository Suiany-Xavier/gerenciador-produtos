# Sistema de Gerenciamento de Produtos

Aplicação web simples feita com PHP, MySQL, HTML e CSS para cadastrar, consultar, editar, pesquisar e excluir produtos.

## Recursos

- Cadastro de produto com nome, descrição, preço unitário, quantidade disponível e estoque mínimo.
- Avisos de reposição para quantidade igual ou inferior ao mínimo, inclusive estoque zerado.
- Valor do estoque calculado pela soma de preço unitário × quantidade de cada produto.
- Listagem com busca por nome ou descrição e paginação de 20 produtos por página.
- Botão de busca e ordenação por nome (A a Z ou Z a A), preço unitário (menor ou maior) e data de cadastro (recentes ou antigos). Busca e ordenação são mantidas entre páginas; ao enviar o formulário, a listagem volta à primeira página.
- Edição dos dados já cadastrados.
- Exclusão com confirmação.
- Validação dos campos, consultas preparadas com PDO, proteção CSRF e escape da saída HTML.
- Mensagens de validação junto aos campos, destaque visual, foco no primeiro erro e resumo com links. Os dados preenchidos são preservados; os preços aceitam vírgula decimal e formato brasileiro com milhares.
- Layout responsivo para computador e celular.
- Login com senhas armazenadas como hash, encerramento de sessão e troca da própria senha.
- Perfis de consulta, editor e administrador, com proteção das rotas no servidor e gestão de usuários pelo administrador.
- Exportação CSV de todos os resultados da busca.
- Backup SQL de produtos e usuários, exclusivo de administradores.

## Requisitos

- PHP 8.1 ou superior com as extensões `pdo_mysql` e `mbstring`.
- MySQL 8 ou MariaDB compatível.

## Como configurar

1. Inicie o MySQL pelo XAMPP, WAMP ou pelo serviço instalado no computador.
2. Importe o arquivo `database.sql` pelo phpMyAdmin ou pelo terminal. Ele cria o banco `gerenciador_produtos` e as tabelas `produtos` e `usuarios`.
3. Se necessário, ajuste host, porta, banco, usuário e senha em `config/database.php` usando as variáveis de ambiente `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` e `DB_PASSWORD`. Por padrão, a aplicação usa `127.0.0.1`, porta `3306`, usuário `root` e senha vazia, uma configuração comum no XAMPP local.
4. Coloque a pasta `gerenciador-produtos` dentro de `htdocs` (XAMPP) e abra `http://localhost/gerenciador-produtos/`.

Também é possível usar o servidor embutido do PHP, executando dentro desta pasta:

```bash
php -S localhost:8000
```

Depois, acesse `http://localhost:8000`.

## Primeiro acesso e permissões

Depois de configurar o banco, crie o primeiro administrador pelo terminal, usando a mesma configuração `DB_*` da aplicação:

```bash
php scripts/criar-admin.php "Seu Nome" "seu-email@example.com"
```

O comando solicita uma senha com pelo menos 12 caracteres e até 72 bytes; ela fica oculta em terminais Unix compatíveis. A senha não é passada como argumento. Para execução automatizada, o script também aceita a variável `ESTOQUE_ADMIN_PASSWORD`. Não há conta ou senha padrão nem cadastro público. O comando se recusa a criar outro administrador quando já existe um.

Abra `login.php` e entre com o e-mail e a senha escolhidos. Na tela **Usuários**, o administrador pode criar contas, alterar perfis, ativar/desativar acessos e redefinir a senha de outras pessoas. Cada pessoa pode usar **Alterar senha** para trocar sua própria senha, informando a senha atual.

| Perfil | Consultar e buscar | Cadastrar e editar | Excluir produtos | Gerenciar usuários |
| --- | --- | --- | --- | --- |
| Consulta | Sim | Não | Não | Não |
| Editor | Sim | Sim | Não | Não |
| Administrador | Sim | Sim | Sim | Sim |

Todos os perfis podem exportar os produtos em CSV. O download do backup SQL é exclusivo do administrador.

As permissões são verificadas no servidor em cada requisição. Alterações de perfil, redefinição de senha e desativação invalidam as sessões anteriores da conta. A troca da própria senha mantém a sessão atual e encerra as demais. O administrador não pode desativar nem alterar o perfil da própria conta pela gestão de usuários, e a aplicação mantém pelo menos um administrador ativo.

As sessões expiram após 30 minutos sem atividade ou 8 horas de uso. Após cinco senhas incorretas, a conta fica bloqueada por 15 minutos; um administrador também pode salvar o acesso de outra conta para desbloqueá-la. Cookies usam `HttpOnly` e `SameSite=Lax`, e recebem `Secure` quando o servidor identifica HTTPS. Para publicar o sistema, configure HTTPS no servidor; se houver proxy reverso, configure o servidor para reconhecer a conexão HTTPS confiável.

## Atualização de um banco existente

Se você já importou a versão anterior de `database.sql`, execute **uma única vez** o arquivo `migrations/001_controle_quantidade.sql` pelo phpMyAdmin ou terminal. Para um banco com nome personalizado, ajuste o comando `USE` nesse arquivo. Reimportar `database.sql` não atualiza uma tabela existente.

A atualização mantém os produtos e acrescenta `quantidade` e `estoque_minimo`, ambos inicialmente em zero. Edite os produtos para informar o estoque real e o mínimo desejado; até esse ajuste, os itens zerados serão sinalizados para reposição e terão valor de estoque zero. Novas instalações já recebem os campos pelo `database.sql` atualizado.

Os dois campos aceitam inteiros de 0 a 4.294.967.295. A quantidade representa o saldo atual e pode ser ajustada pela edição do produto. Se o saldo for igual ao mínimo, o aviso de reposição já aparece.

Para ativar login em um banco já existente, importe `migrations/002_login_permissoes.sql` e execute o comando de criação do primeiro administrador descrito acima. Ajuste o `USE` da migração se o banco tiver outro nome. Essa migração cria apenas a tabela de usuários e mantém os produtos. Uma instalação nova com o `database.sql` atualizado já contém as duas tabelas.

## Exportação CSV e backup

Na lista de produtos, clique em **Exportar CSV**. O arquivo inclui todos os resultados da busca atual, na ordenação escolhida, sem o limite de 20 itens da página. Para exportar o catálogo completo, limpe a busca antes de baixar.

O CSV usa UTF-8 com BOM, separador `;` e vírgula decimal, para facilitar a abertura em planilhas no formato brasileiro. Inclui identificação, nome, descrição, preço unitário, quantidade, mínimo e datas dos produtos. Textos que possam ser interpretados como fórmulas recebem um apóstrofo de proteção; use o backup SQL quando precisar de uma cópia exata para restauração.

Como administrador, clique em **Backup** e depois em **Baixar backup SQL**. O arquivo contém estrutura, índices, contadores de identificação e dados das tabelas `produtos` e `usuarios`, incluindo hashes de senha e permissões. Ele não inclui usuários do servidor MySQL, configuração PHP nem arquivos do projeto. Guarde também uma cópia do código e da configuração necessária para acessar seu servidor.

Os arquivos são preparados em uma pasta temporária do sistema e enviados após a geração completa. Não ficam salvos em uma pasta pública do projeto. As leituras usam uma transação consistente e lotes de 100 registros; evite executar migrações de estrutura enquanto gera um backup. Não há alteração no banco de origem nem necessidade de instalar `mysqldump` para baixar o backup pela aplicação.

Faça backups regularmente e antes de migrações ou alterações importantes. Guarde cópias em local privado, preferencialmente em outro dispositivo, e teste a restauração periodicamente. Os nomes dos downloads contêm data e hora UTC com sufixo `Z`.

### Restaurar um backup SQL

Restaure primeiro em **um banco novo e vazio**. O arquivo não escolhe o banco de destino e não remove tabelas existentes. Não reimporte `database.sql` nem as migrações antes do backup: o arquivo já contém a estrutura completa.

Pelo terminal, substitua host, porta, usuário e caminho pelos valores do seu ambiente. O cliente solicitará a senha:

```bash
mysql -h 127.0.0.1 -P 3306 -u root -p -e "CREATE DATABASE gerenciador_restaurado CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -h 127.0.0.1 -P 3306 -u root -p gerenciador_restaurado < /caminho/backup-estoque.sql
```

No phpMyAdmin, crie um banco vazio com `utf8mb4_unicode_ci`, selecione-o, abra **Importar** e escolha o arquivo SQL. Em ambos os casos, a conta MySQL usada na restauração precisa de permissão para criar tabelas e inserir dados.

Confira produtos, quantidades, preços e contas restauradas. As senhas de acesso serão as que existiam no momento do backup. Para colocar a cópia em uso, faça a troca em uma janela de manutenção: encerre as sessões PHP antigas usando os recursos do seu servidor, ajuste `DB_NAME` e as demais configurações de conexão para o novo banco e entre novamente. Isso evita reutilizar uma sessão anterior com permissões que possam ter mudado desde o backup. Preserve o banco anterior até confirmar o funcionamento da restauração.

## Verificações

Execute os testes de regressão de validação e formulários (não exigem banco de dados):

```bash
php tests/regression.php
```

O preço aceita valores de `0` a `99.999.999,99`, com até duas casas decimais: `12,50`, `1.234,56` ou `12.50`. O agrupamento por milhares exige vírgula decimal para evitar ambiguidades: `1.234` sozinho é rejeitado. O valor só é convertido para o formato do banco após a validação, sem arredondamento. Na edição, o preço é exibido com vírgula. A descrição respeita o limite de 65.535 bytes do campo `TEXT`.

Para testar as respostas HTTP com o banco indisponível (requer Python 3 e permissão para abrir um servidor local; não altera um banco real):

```bash
python3 tests/database-errors.py
```

### Testes de integração com MySQL

Requisitos adicionais: Python 3, MySQL 8 com os executáveis `mysql` e `mysqld` no `PATH`, e permissão para criar uma pasta temporária e abrir portas locais. A suíte usa sockets Unix e a inicialização nativa do MySQL 8; foi validada em Linux com MySQL 8.4.

Execute a partir da pasta do projeto:

```bash
python3 tests/mysql-integration.py
```

O comando inicializa uma instância MySQL descartável e um servidor PHP em `127.0.0.1`, usando portas disponíveis, socket exclusivo e credenciais próprias. Não é necessário iniciar nem configurar o serviço MySQL do projeto. A suíte ignora as credenciais `DB_*` herdadas e os arquivos de configuração do cliente MySQL, recria o banco temporário antes de cada teste e encerra os servidores e remove os dados ao terminar.

Os 25 testes verificam instalação, migrações, os quatro fluxos de produtos, busca/ordenação/paginação, estoque, validação, escape HTML, CSRF e falhas SQL. Também verificam autenticação, permissões, gestão de usuários, sessões, CSV com mais de uma página e proteção contra fórmulas, autorização do backup e restauração real em outro banco temporário. As gravações feitas por HTTP são conferidas diretamente no banco. Uma falha faz o comando terminar com código diferente de zero e indicar o teste afetado.

## Falhas do banco e logs

Falhas de conexão ou consulta retornam HTTP 503 com uma mensagem amigável. Em falhas de cadastro ou edição, os dados preenchidos permanecem no formulário. Antes de repetir uma gravação cuja confirmação falhou, consulte a lista para conferir se ela foi aplicada.

Os detalhes técnicos são enviados ao log de erros do PHP com o prefixo `[estoque]`: operação, SQLSTATE, código do driver, mensagem, arquivo e linha. Consulte o log configurado no PHP/Apache; no servidor embutido, a saída normalmente aparece no terminal. Para escolher outro destino, configure `error_log` no `php.ini` com um caminho fora da pasta pública e permissão de escrita para o PHP. Restrinja o acesso aos logs, pois mensagens do driver podem conter informações sobre o banco.

## Estrutura

```text
gerenciador-produtos/
├── assets/style.css
├── config/database.php
├── includes/
│   ├── bootstrap.php
│   ├── autenticacao.php
│   ├── exportacao.php
│   ├── falhas-banco.php
│   ├── footer.php
│   ├── header.php
│   ├── listagem.php
│   └── paginacao.php
├── create.php
├── backup.php
├── database.sql
├── delete.php
├── edit.php
├── exportar.php
├── form.php
├── index.php
├── login.php
├── logout.php
├── senha.php
├── usuarios.php
├── scripts/criar-admin.php
├── migrations/
│   ├── 001_controle_quantidade.sql
│   └── 002_login_permissoes.sql
└── tests/
    ├── database-errors.py
    ├── fixtures/produtos_antes_quantidade.sql
    ├── mysql-integration.py
    └── regression.php
```

## Modelo de dados

A tabela `produtos` usa `id` como chave primária auto incremento, `nome` como `VARCHAR(120)`, `descricao` como `TEXT`, `preco` como `DECIMAL(10,2) UNSIGNED` e `quantidade` e `estoque_minimo` como `INT UNSIGNED NOT NULL DEFAULT 0`. Os campos de data registram a criação e a última atualização.

A tabela `usuarios` contém nome, e-mail único, hash bcrypt da senha, perfil, situação, versão de sessão e controle de tentativas de login. A sessão armazena apenas a identificação, versão e tempos de acesso; o perfil e a situação são consultados no banco.

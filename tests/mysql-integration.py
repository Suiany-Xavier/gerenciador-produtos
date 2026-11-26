"""Integração HTTP + MySQL 8 em instância descartável, sem dependências Python externas.

Execute: python3 tests/mysql-integration.py
Não usa o serviço MySQL existente nem credenciais/arquivos de configuração locais.
"""

import getpass
import csv
import html
import http.cookiejar
import json
import io
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request


ROOT = Path(__file__).resolve().parent.parent


def free_port():
    with socket.socket() as address:
        address.bind(("127.0.0.1", 0))
        return address.getsockname()[1]


class MySQLIntegration(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        for executable in ("php", "mysql", "mysqld"):
            if not shutil.which(executable):
                raise RuntimeError(f"Instale {executable} para executar os testes com MySQL 8.")
        if "MariaDB" in subprocess.check_output(["mysqld", "--version"], text=True):
            raise RuntimeError("Este inicializador requer MySQL 8 (mysqld --initialize-insecure).")
        cls.temp = Path(tempfile.mkdtemp(prefix="estoque-mysql-"))
        cls.mysql = cls.php = None
        cls.addClassCleanup(cls.cleanup)
        cls.client_env = {key: value for key, value in os.environ.items() if not key.startswith("MYSQL")}
        cls.socket = cls.temp / "mysql.sock"
        cls.mysql_port, cls.php_port = free_port(), free_port()
        cls.password = secrets.token_hex(16)
        # --no-defaults isola a instância dos arquivos de configuração do sistema.
        options = ["mysqld", "--no-defaults", f"--datadir={cls.temp / 'data'}",
                   f"--log-error={cls.temp / 'mysql.log'}", "--skip-name-resolve"]
        if os.geteuid() == 0:
            options.append(f"--user={getpass.getuser()}")
        subprocess.run(options + ["--initialize-insecure"], check=True, timeout=60,
                       stdout=subprocess.DEVNULL, stderr=subprocess.PIPE)
        with (cls.temp / "mysql-console.log").open("wb") as output:
            cls.mysql = subprocess.Popen(options + [f"--socket={cls.socket}",
                f"--pid-file={cls.temp / 'mysql.pid'}", "--bind-address=127.0.0.1",
                f"--port={cls.mysql_port}", "--mysqlx=OFF"], stdout=output, stderr=output)
        deadline = time.monotonic() + 30
        while True:
            try:
                cls.sql("SELECT 1;", database=False)
                break
            except subprocess.CalledProcessError:
                if cls.mysql.poll() is not None or time.monotonic() >= deadline:
                    raise RuntimeError((cls.temp / "mysql.log").read_text())
                time.sleep(0.1)
        cls.sql(f"CREATE USER 'estoque_test'@'127.0.0.1' IDENTIFIED BY '{cls.password}'; "
                "GRANT SELECT, INSERT, UPDATE, DELETE ON gerenciador_produtos.* "
                "TO 'estoque_test'@'127.0.0.1';", database=False)
        env = dict(os.environ, DB_HOST="127.0.0.1", DB_PORT=str(cls.mysql_port),
                   DB_NAME="gerenciador_produtos", DB_USER="estoque_test", DB_PASSWORD=cls.password)
        cls.env = env
        cls.admin_password = "Admin-seguro-" + secrets.token_hex(8)
        cls.url = f"http://127.0.0.1:{cls.php_port}/"
        with (cls.temp / "http.log").open("wb") as output:
            cls.php = subprocess.Popen(["php", "-d", f"session.save_path={cls.temp}",
                "-d", f"error_log={cls.temp / 'php.log'}", "-d", "display_errors=1",
                "-S", f"127.0.0.1:{cls.php_port}", "-t", str(ROOT / "public")], env=env,
                stdout=output, stderr=output)
        deadline = time.monotonic() + 10
        while True:
            try:
                with urllib.request.urlopen(cls.url + "produto-novo.php", timeout=2) as response:
                    if response.status == 200:
                        break
            except urllib.error.URLError:
                if cls.php.poll() is not None or time.monotonic() >= deadline:
                    raise RuntimeError((cls.temp / "http.log").read_text())
                time.sleep(0.1)

    @classmethod
    def sql(cls, query, database=True):
        # Socket exclusivo recém-criado; nunca conecta pelo host/porta do projeto.
        result = subprocess.run(["mysql", "--no-defaults", "--no-login-paths",
            "--protocol=SOCKET", f"--socket={cls.socket}", "--user=root", "--skip-password",
            "--default-character-set=utf8mb4", "--batch", "--raw", "--skip-column-names"],
            input=("USE gerenciador_produtos;\n" if database else "") + query,
            text=True, capture_output=True, check=True, timeout=10, env=cls.client_env)
        return result.stdout.strip()

    @classmethod
    def cleanup(cls):
        # O encerramento SQL funciona inclusive se mysqld mudar o usuário do processo.
        try:
            if cls.php is not None and cls.php.poll() is None:
                cls.php.terminate()
                cls.php.wait(timeout=5)
            if cls.mysql is not None and cls.mysql.poll() is None:
                cls.sql("SHUTDOWN;", database=False)
                cls.mysql.wait(timeout=15)
        finally:
            running = any(process is not None and process.poll() is None for process in (cls.php, cls.mysql))
            if running:
                print(f"Processo temporário ainda ativo; dados e logs preservados em {cls.temp}")
            else:
                shutil.rmtree(cls.temp)

    def setUp(self):
        self.sql("DROP DATABASE IF EXISTS gerenciador_produtos;\n" +
                 (ROOT / "database.sql").read_text(), database=False)
        result = subprocess.run(["php", str(ROOT / "scripts/criar-admin.php"), "Admin teste", "admin@example.test"],
            env=dict(self.env, ESTOQUE_ADMIN_PASSWORD=self.admin_password), text=True, capture_output=True, timeout=10)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.login_as("admin@example.test", self.admin_password)
        self.data = dict(csrf_token=self.token, nome="Caderno", descricao="Papel & café",
                         preco="12,50", quantidade="4", estoque_minimo="2")
        self.log_start = len(self.read_php_log())

    def login_as(self, email, password):
        self.cookies = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.cookies))
        status, page, _ = self.request("login.php")
        self.assertEqual(status, 200)
        login_token = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page).group(1)
        old_session = next(cookie.value for cookie in self.cookies if cookie.name == "PHPSESSID")
        status, page, _ = self.request("login.php", dict(csrf_token=login_token, email=email, senha=password))
        self.assertEqual(status, 200)
        self.assertIn('action="logout.php"', page)
        self.token = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page).group(1)
        self.assertNotEqual(self.token, login_token)
        self.assertNotEqual(next(cookie.value for cookie in self.cookies if cookie.name == "PHPSESSID"), old_session)
        if hasattr(self, "data"):
            self.data['csrf_token'] = self.token

    def add_user(self, profile="consulta", email="outro@example.test"):
        status, page, _ = self.request("usuarios.php", dict(csrf_token=self.token, acao="criar",
            nome="Outro usuário", email=email, senha="Outra-senha-segura", perfil=profile))
        self.assertEqual(status, 200)
        self.assertIn("Usuário salvo com sucesso.", page)
        return int(self.sql("SELECT MAX(id) FROM usuarios;"))

    def tearDown(self):
        log = self.read_php_log()[self.log_start:]
        self.assertNotRegex(log, r"PHP (?:Warning|Notice|Fatal error|Deprecated)")
        if self._testMethodName not in ("test_sql_failures", "test_session_validation_failure", "test_export_failures_do_not_download_partial_files"):
            self.assertNotIn('"evento":"falha_banco"', log)

    def read_php_log(self):
        path = self.temp / "php.log"
        return path.read_text() if path.exists() else ""

    def request(self, path, data=None):
        body = None if data is None else urllib.parse.urlencode(data).encode()
        try:
            response = self.opener.open(self.url + path, body, timeout=5)
        except urllib.error.HTTPError as error:
            response = error
        with response:
            page = response.read().decode()
            self.assertNotRegex(page, r"SQLSTATE|PDOException|Stack trace|<b>(?:Warning|Fatal error)</b>")
            self.assertNotIn(self.password, page)
            return response.status, page, response.headers

    def create(self, **changes):
        status, page, _ = self.request("produto-novo.php", dict(self.data, **changes))
        self.assertEqual(status, 200)
        self.assertIn("Produto cadastrado com sucesso.", page)
        return int(self.sql("SELECT MAX(id) FROM produtos;"))

    def product(self, product_id):
        return json.loads(self.sql("SELECT JSON_OBJECT('nome', nome, 'descricao', descricao, "
            "'preco', CAST(preco AS CHAR), 'quantidade', quantidade, 'estoque_minimo', estoque_minimo) "
            f"FROM produtos WHERE id={int(product_id)};"))

    def listing_ids(self, page):
        return [int(value) for value in re.findall(r'href="produto-editar.php\?id=(\d+)"', page)]

    def test_new_installation(self):
        status, page, _ = self.request("index.php")
        self.assertEqual(status, 200)
        self.assertIn("Seu catálogo está vazio", page)
        self.assertIn("R$ 0,00", page)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM information_schema.columns WHERE "
            "table_schema='gerenciador_produtos' AND table_name='produtos' "
            "AND column_name IN ('quantidade','estoque_minimo');"), "2")

    def test_migration_preserves_existing_products(self):
        self.sql((ROOT / "tests/fixtures/produtos_antes_quantidade.sql").read_text())
        self.sql((ROOT / "migrations/001_controle_quantidade.sql").read_text())
        self.assertEqual(self.product(7), dict(nome="Caderno legado", descricao="Descrição preservada",
            preco="12.50", quantidade=0, estoque_minimo=0))
        self.assertEqual(self.sql("SELECT criado_em, atualizado_em FROM produtos WHERE id=7;"),
                         "2026-01-01 12:00:00\t2026-01-02 12:00:00")
        self.assertGreater(self.create(), 7)
        self.sql((ROOT / "migrations/003_preco_check_indices.sql").read_text())
        self.assertEqual(self.product(7)['preco'], "12.50")
        self.assertEqual(self.sql("SELECT COUNT(*) FROM information_schema.statistics WHERE "
            "table_schema='gerenciador_produtos' AND table_name='produtos' "
            "AND index_name IN ('idx_produtos_criado_em','idx_produtos_preco');"), "2")
        with self.assertRaises(subprocess.CalledProcessError):
            self.sql("INSERT INTO produtos (nome, descricao, preco) VALUES ('Negativo', '', -1);")
        self.assertIn("Seus produtos", self.request("index.php")[1])

    def test_create_and_edit_brazilian_price(self):
        product_id = self.create(preco="1.234,56")
        self.assertEqual(self.product(product_id)['preco'], "1234.56")
        status, page, _ = self.request(f"produto-editar.php?id={product_id}")
        self.assertEqual(status, 200)
        self.assertIn('value="1234,56"', page)
        status, page, _ = self.request(f"produto-editar.php?id={product_id}",
            dict(self.data, nome="Atualizado", descricao="Descrição nova", preco="0,01", quantidade="3", estoque_minimo="1"))
        self.assertEqual(status, 200)
        self.assertIn("Alterações salvas com sucesso.", page)
        self.assertEqual(self.product(product_id), dict(nome="Atualizado", descricao="Descrição nova",
            preco="0.01", quantidade=3, estoque_minimo=1))

    def test_invalid_data_does_not_change_database(self):
        product_id = self.create()
        before = self.product(product_id)
        invalid = dict(self.data, nome="", preco="12,345", quantidade="-1", estoque_minimo="1.5")
        for route in ("produto-novo.php", f"produto-editar.php?id={product_id}"):
            with self.subTest(route=route):
                status, page, _ = self.request(route, invalid)
                self.assertEqual(status, 200)
                for field in ("nome", "preco", "quantidade", "estoque_minimo"):
                    self.assertIn(f'id="{field}-erro"', page)
                self.assertIn('value="12,345"', page)
                self.assertEqual(self.product(product_id), before)
                self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "1")
        malformed = dict(self.data, **{"descricao[]": "array"})
        del malformed['descricao']
        _, page, _ = self.request("produto-novo.php", malformed)
        self.assertIn('id="descricao-erro"', page)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "1")

    def test_stock_value_and_replenishment(self):
        product_id = self.create()
        for quantity, total, expected in [("4", "50,00", "Em estoque"),
                ("2", "25,00", "Repor estoque"), ("0", "0,00", "Repor estoque")]:
            with self.subTest(quantity=quantity):
                status, page, _ = self.request(f"produto-editar.php?id={product_id}", dict(self.data, quantidade=quantity))
                self.assertEqual(status, 200)
                self.assertIn(f"R$ {total}", page)
                self.assertIn(expected, page)
                self.assertEqual("Reposição necessária:" in page, quantity != "4")
        self.create(nome="Outro", preco="1,25", quantidade="2", estoque_minimo="0")
        self.assertIn("R$ 2,50", self.request("index.php")[1])
        self.request(f"produto-editar.php?id={product_id}", dict(self.data,
            preco="99.999.999,99", quantidade="4294967295", estoque_minimo="4294967295"))
        self.assertEqual(self.product(product_id)['quantidade'], 4294967295)
        self.assertIn("R$ 429.496.729.457.050.329,55", self.request("index.php")[1])

    def seed_catalog(self):
        rows = [f"('Item{i:02d}', 'Papel & café', {100-i}, 10, 2, '2026-01-{i+1:02d} 12:00:00')" for i in range(25)]
        self.sql("INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo, criado_em) VALUES " + ",".join(rows) + ";")

    def test_search_ordering_and_pagination(self):
        self.seed_catalog()
        ascending = list(range(1, 26))
        for order, expected in [("recentes", ascending[::-1]), ("antigos", ascending),
                ("nome_asc", ascending), ("nome_desc", ascending[::-1]),
                ("preco_asc", ascending[::-1]), ("preco_desc", ascending)]:
            with self.subTest(order=order):
                status, page, _ = self.request("index.php?" + urllib.parse.urlencode(dict(q="Papel & café", ordenacao=order)))
                self.assertEqual(status, 200)
                self.assertEqual(self.listing_ids(page), expected[:20])
                link = html.unescape(re.search(r'href="([^"]+)" rel="next"', page).group(1))
                params = urllib.parse.parse_qs(urllib.parse.urlsplit(link).query)
                self.assertEqual(params['q'], ["Papel & café"])
                self.assertEqual(params.get('ordenacao', ['recentes']), [order])
                status, page, _ = self.request(link)
                self.assertEqual(status, 200)
                self.assertEqual(self.listing_ids(page), expected[20:])
                self.assertIn("21–25", page)
        self.assertEqual(self.listing_ids(self.request("index.php?q=Item07")[1]), [8])
        self.assertIn("Nenhum resultado encontrado", self.request("index.php?q=Inexistente")[1])
        self.assertIn("Nenhum resultado encontrado", self.request("index.php?q=" + urllib.parse.quote("' OR 1=1 --"))[1])

    def test_ties_and_invalid_query_parameters(self):
        rows = ["('Empate', '', 1, 1, 0, '2026-01-01 12:00:00')"] * 25
        self.sql("INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo, criado_em) VALUES " + ",".join(rows) + ";")
        for order in ("nome_asc", "nome_desc", "preco_asc", "preco_desc", "recentes", "antigos"):
            ids = []
            for page in (1, 2):
                ids += self.listing_ids(self.request(f"index.php?ordenacao={order}&pagina={page}")[1])
            self.assertEqual(ids, list(range(25, 0, -1)) if order in ("nome_desc", "preco_desc", "recentes") else list(range(1, 26)))
        for query in ("pagina=-1", "pagina=abc", "pagina[]=2", "ordenacao[]=nome_asc",
                      "ordenacao=" + urllib.parse.quote("nome DESC; DROP TABLE produtos")):
            self.assertEqual(self.listing_ids(self.request("index.php?" + query)[1]), list(range(25, 5, -1)))
        self.assertEqual(self.listing_ids(self.request("index.php?pagina=999")[1]), [5, 4, 3, 2, 1])
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "25")

    def test_output_escaping(self):
        product_id = self.create(nome='<Caderno & "Azul">', descricao="<script>alert(1)</script>")
        _, page, _ = self.request("index.php")
        self.assertIn("&lt;script&gt;alert(1)&lt;/script&gt;", page)
        self.assertIn("&lt;Caderno &amp; &quot;Azul&quot;&gt;", page)
        self.assertNotIn("<script>", page)
        self.assertEqual(self.product(product_id)['descricao'], "<script>alert(1)</script>")

    def test_csrf_blocks_all_writes(self):
        product_id = self.create()
        before = self.product(product_id)
        for token in (None, "invalid"):
            for route in ("produto-novo.php", f"produto-editar.php?id={product_id}", "produto-excluir.php"):
                data = dict(self.data, nome="Modificado", id=str(product_id))
                if token is None:
                    del data['csrf_token']
                else:
                    data['csrf_token'] = token
                with self.subTest(route=route, token=token):
                    self.assertEqual(self.request(route, data)[0], 419)
                    self.assertEqual(self.product(product_id), before)
                    self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "1")

    def test_delete_and_missing_products(self):
        product_id = self.create()
        status, _, headers = self.request("produto-excluir.php")
        self.assertEqual(status, 405)
        self.assertEqual(headers['Allow'], "POST")
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "1")
        status, page, _ = self.request("produto-excluir.php", dict(csrf_token=self.token, id=str(product_id)))
        self.assertEqual(status, 200)
        self.assertIn("Produto excluído com sucesso.", page)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "0")
        _, page, _ = self.request("produto-excluir.php", dict(csrf_token=self.token, id=str(product_id)))
        self.assertIn("Produto não encontrado.", page)
        _, page, _ = self.request("produto-excluir.php", dict(csrf_token=self.token, id="-1"))
        self.assertIn("Não foi possível identificar o produto.", page)
        for route in (f"produto-editar.php?id={product_id}", "produto-editar.php?id=abc"):
            self.assertIn("Produto não encontrado.", self.request(route)[1])

    def test_sql_failures(self):
        self.sql("DROP TABLE produtos;")
        for route, body in [("index.php", None), ("produto-novo.php", self.data),
                ("produto-editar.php?id=1", None), ("produto-editar.php?id=1", self.data),
                ("produto-excluir.php", dict(csrf_token=self.token, id="1"))]:
            with self.subTest(route=route, method="POST" if body else "GET"):
                status, page, _ = self.request(route, body)
                self.assertEqual(status, 503)
                self.assertIn("Não foi possível", page)
                self.assertNotIn("Dados atualizados", page)
                if body is self.data:
                    self.assertIn('value="12,50"', page)
        events = [json.loads(line.split("[estoque] ", 1)[1]) for line in self.read_php_log()[self.log_start:].splitlines() if "[estoque] " in line]
        self.assertEqual(len(events), 5)
        self.assertEqual({event['operacao'] for event in events}, {
            'listar_produtos', 'cadastrar_produto', 'carregar_produto', 'salvar_produto', 'excluir_produto'})
        self.assertTrue(all(event['sqlstate'] and event['codigo_driver'] for event in events))

    def test_anonymous_access_and_logout(self):
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
        for route in ('index.php', 'produto-novo.php', 'produto-editar.php?id=1', 'produto-excluir.php', 'usuarios.php', 'senha.php', 'exportar.php', 'backup.php'):
            for body in (None, dict(self.data, perfil='admin')):
                status, page, _ = self.request(route, body)
                self.assertEqual(status, 200)
                self.assertIn('action="login.php"', page)
                self.assertNotIn('action="logout.php"', page)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM produtos;'), '0')
        self.login_as('admin@example.test', self.admin_password)
        self.assertEqual(self.request('logout.php')[0], 405)
        self.assertEqual(self.request('logout.php', dict(csrf_token='invalid'))[0], 419)
        self.assertIn('action="logout.php"', self.request('index.php')[1])
        self.assertIn('action="login.php"', self.request('logout.php', dict(csrf_token=self.token))[1])
        self.assertIn('action="login.php"', self.request('index.php')[1])

    def test_permissions_enforced_on_server(self):
        for profile in ('consulta', 'editor'):
            with self.subTest(profile=profile):
                self.login_as('admin@example.test', self.admin_password)
                self.add_user(profile, profile + '@example.test')
                self.login_as(profile + '@example.test', 'Outra-senha-segura')
                page = self.request('index.php')[1]
                self.assertNotIn('href="usuarios.php"', page)
                self.assertNotIn('action="produto-excluir.php"', page)
                for route in ('usuarios.php', 'produto-excluir.php', 'backup.php'):
                    self.assertEqual(self.request(route, dict(self.data, id='1', perfil='admin'))[0], 403)
                self.assertEqual(self.request('backup.php')[0], 403)
                self.assertEqual(self.request('exportar.php')[0], 200)
                if profile == 'consulta':
                    self.assertNotIn('href="produto-novo.php"', page)
                    for route in ('produto-novo.php', 'produto-editar.php?id=1'):
                        self.assertEqual(self.request(route)[0], 403)
                        self.assertEqual(self.request(route, dict(self.data, perfil='admin'))[0], 403)
                    self.assertEqual(self.sql('SELECT COUNT(*) FROM produtos;'), '0')
                else:
                    product_id = self.create()
                    status, page, _ = self.request(f'produto-editar.php?id={product_id}', dict(self.data, nome='Editado'))
                    self.assertEqual(status, 200)
                    self.assertEqual(self.product(product_id)['nome'], 'Editado')
                    self.assertNotIn('action="produto-excluir.php"', page)

    def test_user_management_and_session_revocation(self):
        user_id = self.add_user('editor')
        self.login_as('outro@example.test', 'Outra-senha-segura')
        old_session = self.opener
        self.login_as('admin@example.test', self.admin_password)
        status, page, _ = self.request('usuarios.php', dict(csrf_token=self.token, acao='atualizar', id=user_id, perfil='consulta', ativo='1', senha=''))
        self.assertEqual(status, 200)
        self.assertIn('Usuário salvo com sucesso.', page)
        admin_session, admin_token = self.opener, self.token
        self.opener = old_session
        self.assertIn('action="login.php"', self.request('index.php')[1])
        self.login_as('outro@example.test', 'Outra-senha-segura')
        self.assertEqual(self.request('produto-novo.php')[0], 403)
        old_session = self.opener
        self.opener, self.token = admin_session, admin_token
        self.request('usuarios.php', dict(csrf_token=self.token, acao='atualizar', id=user_id, perfil='consulta', ativo='0', senha='Senha-redefinida-123'))
        self.opener = old_session
        self.assertIn('action="login.php"', self.request('index.php')[1])
        token = re.search(r'name="csrf_token" value="([a-f0-9]+)"', self.request('login.php')[1]).group(1)
        self.assertIn('Não foi possível entrar.', self.request('login.php', dict(csrf_token=token, email='outro@example.test', senha='Senha-redefinida-123'))[1])
        self.opener, self.token = admin_session, admin_token
        self.request('usuarios.php', dict(csrf_token=self.token, acao='atualizar', id=user_id, perfil='consulta', ativo='1', senha=''))
        self.login_as('outro@example.test', 'Senha-redefinida-123')
        self.assertEqual(self.request('produto-novo.php')[0], 403)

    def test_admin_creation_and_self_protection(self):
        hashed = self.sql("SELECT senha_hash FROM usuarios WHERE email='admin@example.test';")
        self.assertNotEqual(hashed, self.admin_password)
        result = subprocess.run(['php', str(ROOT / 'scripts/criar-admin.php'), 'Outro', 'segundo@example.test'], env=dict(self.env, ESTOQUE_ADMIN_PASSWORD=self.admin_password), capture_output=True, text=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM usuarios;'), '1')
        _, page, _ = self.request('usuarios.php', dict(csrf_token=self.token, acao='atualizar', id='1', perfil='consulta', ativo='0', senha=''))
        self.assertIn('Sua própria conta não pode ser alterada', page)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM usuarios WHERE perfil='admin' AND ativo=1;"), '1')
        self.assertEqual(self.request('usuarios.php', dict(csrf_token='invalid', acao='criar'))[0], 419)
        self.add_user()
        _, page, _ = self.request('usuarios.php', dict(csrf_token=self.token, acao='criar', nome='Duplicado', email='outro@example.test', perfil='admin', senha='Outra-senha-segura'))
        self.assertIn('Este e-mail já está cadastrado.', page)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM usuarios;'), '2')

    def test_login_lockout_and_cookie_flags(self):
        self.request('logout.php', dict(csrf_token=self.token))
        page = self.request('login.php')[1]
        token = re.search(r'name="csrf_token" value="([a-f0-9]+)"', page).group(1)
        for attempt in range(5):
            _, page, _ = self.request('login.php', dict(csrf_token=token, email='admin@example.test', senha='incorreta'))
            self.assertIn('Não foi possível entrar.', page)
        self.assertEqual(self.sql("SELECT tentativas, bloqueado_ate IS NOT NULL FROM usuarios WHERE id=1;"), '5\t1')
        self.assertIn('Não foi possível entrar.', self.request('login.php', dict(csrf_token=token, email='admin@example.test', senha=self.admin_password))[1])
        self.sql('UPDATE usuarios SET bloqueado_ate=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND) WHERE id=1;')
        self.login_as('admin@example.test', self.admin_password)
        self.assertEqual(self.sql('SELECT tentativas, bloqueado_ate IS NULL FROM usuarios WHERE id=1;'), '0\t1')
        cookie = next(cookie for cookie in self.cookies if cookie.name == 'PHPSESSID')
        self.assertIn('HttpOnly', cookie._rest)
        self.assertEqual(cookie._rest.get('SameSite'), 'Lax')

    def test_password_change_revokes_other_sessions(self):
        first, token = self.opener, self.token
        self.login_as('admin@example.test', self.admin_password)
        second = self.opener
        self.opener, self.token = first, token
        self.assertIn('A senha atual está incorreta.', self.request('senha.php', dict(csrf_token=token, senha_atual='errada', senha='Nova-senha-segura-123'))[1])
        status, page, _ = self.request('senha.php', dict(csrf_token=token, senha_atual=self.admin_password, senha='Nova-senha-segura-123'))
        self.assertEqual(status, 200)
        self.assertIn('Senha alterada.', page)
        self.opener = second
        self.assertIn('action="login.php"', self.request('index.php')[1])
        self.login_as('admin@example.test', 'Nova-senha-segura-123')

    def test_authentication_migration(self):
        self.create()
        def structure():
            return re.sub(r' AUTO_INCREMENT=\d+', '', self.sql('SHOW CREATE TABLE usuarios;'))
        fresh_structure = structure()
        self.sql('DROP TABLE usuarios;')
        migration = (ROOT / 'migrations/002_login_permissoes.sql').read_text()
        self.sql(migration)
        self.sql(migration)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM produtos;'), '1')
        self.assertEqual(self.sql('SELECT COUNT(*) FROM usuarios;'), '0')
        # Banco migrado e banco criado pelo database.sql terminam com a mesma estrutura.
        self.assertEqual(structure(), fresh_structure)

    def test_expired_sessions(self):
        for field, seconds in [('atividade', 1900), ('inicio', 29000)]:
            with self.subTest(field=field):
                self.login_as('admin@example.test', self.admin_password)
                session_id = next(cookie.value for cookie in self.cookies if cookie.name == 'PHPSESSID')
                # Envelhece apenas a sessão de teste usando o próprio serializador do PHP.
                code = 'session_id($argv[1]); session_start(); $_SESSION["auth"][$argv[2]] = time() - (int) $argv[3]; session_write_close();'
                subprocess.run(['php', '-d', f'session.save_path={self.temp}', '-r', code, session_id, field, str(seconds)], check=True, capture_output=True)
                self.assertIn('action="login.php"', self.request('index.php')[1])

    def test_session_validation_failure(self):
        self.sql('DROP TABLE usuarios;')
        for route, body in [('index.php', None), ('produto-novo.php', self.data), ('usuarios.php', None)]:
            status, page, _ = self.request(route, body)
            self.assertEqual(status, 503)
            self.assertIn('Não foi possível verificar seu acesso.', page)
            self.assertNotIn('action="produto-novo.php"', page)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM produtos;'), '0')

    def test_csv_download_all_rows_and_filters(self):
        rows = [f"('Produto{i:03d}', 'Grupo{'A' if i < 70 else 'B'}', {i+1}, 10, 2)" for i in range(125)]
        self.sql('INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo) VALUES ' + ','.join(rows) + ';')
        status, document, headers = self.request('exportar.php?pagina=2')
        self.assertEqual(status, 200)
        self.assertIn('text/csv', headers['Content-Type'])
        self.assertIn('attachment;', headers['Content-Disposition'])
        self.assertIn('.csv', headers['Content-Disposition'])
        self.assertIn('no-store', headers['Cache-Control'])
        self.assertEqual(headers['X-Content-Type-Options'], 'nosniff')
        self.assertEqual(int(headers['Content-Length']), len(document.encode()))
        self.assertTrue(document.startswith('\ufeff'))
        exported = list(csv.DictReader(io.StringIO(document.lstrip('\ufeff')), delimiter=';'))
        self.assertEqual(len(exported), 125)
        self.assertEqual(exported[0]['ID'], '125')
        self.assertEqual(exported[-1]['ID'], '1')
        self.assertEqual(exported[0]['Preço unitário'], '125,00')
        self.assertNotIn('senha_hash', document)
        status, document, _ = self.request('exportar.php?q=GrupoA&ordenacao=preco_desc')
        self.assertEqual(status, 200)
        filtered = list(csv.DictReader(io.StringIO(document.lstrip('\ufeff')), delimiter=';'))
        self.assertEqual([int(row['ID']) for row in filtered], list(range(70, 0, -1)))
        status, empty, _ = self.request('exportar.php?q=Inexistente')
        self.assertEqual(status, 200)
        self.assertEqual(list(csv.DictReader(io.StringIO(empty.lstrip('\ufeff')), delimiter=';')), [])
        self.assertEqual(self.request('exportar.php', dict(csrf_token=self.token))[0], 405)

    def test_csv_preserves_text_and_prevents_formulas(self):
        self.create(nome='=1+1', descricao='Linha 1; "aspas"\nLinha 2 😃')
        self.create(nome='Café & papel', descricao='+SUM(1)')
        status, document, _ = self.request('exportar.php?ordenacao=nome_asc')
        self.assertEqual(status, 200)
        rows = list(csv.DictReader(io.StringIO(document.lstrip('\ufeff')), delimiter=';'))
        self.assertEqual(rows[0]['Nome'], "'=1+1")
        self.assertEqual(rows[0]['Descrição'], 'Linha 1; "aspas"\nLinha 2 😃')
        self.assertEqual(rows[1]['Nome'], 'Café & papel')
        self.assertEqual(rows[1]['Descrição'], "'+SUM(1)")

    def test_backup_restores_complete_data_in_separate_database(self):
        self.create(nome="O'Reilly 😃", descricao='Linha 1\n"aspas"; \\barra\0fim')
        rows = [f"('Carga{i:03d}', '', 0.01, {i}, 0)" for i in range(120)]
        self.sql('INSERT INTO produtos (nome, descricao, preco, quantidade, estoque_minimo) VALUES ' + ','.join(rows) + ';')
        self.sql('ALTER TABLE produtos AUTO_INCREMENT=1000;')
        self.add_user('editor')
        self.sql("UPDATE usuarios SET ativo=0, tentativas=3, bloqueado_ate='2026-01-01 12:00:00' WHERE id=2;")
        tables = {}
        for table in ('produtos', 'usuarios'):
            columns = self.sql(f'SHOW COLUMNS FROM {table};').splitlines()
            columns = [line.split('\t')[0] for line in columns]
            expression = 'JSON_ARRAY(' + ','.join(f'`{column}`' for column in columns) + ')'
            tables[table] = (expression, self.sql(f'SELECT {expression} FROM {table} ORDER BY id;'))
        self.assertEqual(self.request('backup.php', dict(csrf_token='invalid'))[0], 419)
        self.assertIn('Baixar backup SQL', self.request('backup.php')[1])
        status, backup, headers = self.request('backup.php', dict(csrf_token=self.token))
        self.assertEqual(status, 200)
        self.assertIn('application/sql', headers['Content-Type'])
        self.assertIn('.sql', headers['Content-Disposition'])
        self.assertEqual(int(headers['Content-Length']), len(backup.encode()))
        self.assertTrue(backup.endswith('-- Backup concluído.\n'))
        self.assertNotIn('CREATE DATABASE', backup)
        self.assertNotIn('USE gerenciador_produtos', backup)
        self.assertNotIn(self.admin_password, backup)
        self.sql('CREATE DATABASE estoque_restauracao CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; USE estoque_restauracao;\n' + backup, database=False)
        try:
            for table, (expression, expected) in tables.items():
                self.assertEqual(self.sql(f'SELECT {expression} FROM estoque_restauracao.{table} ORDER BY id;'), expected)
                self.assertEqual(self.sql(f'SELECT {expression} FROM {table} ORDER BY id;'), expected)
            self.sql("INSERT INTO estoque_restauracao.produtos (nome, descricao, preco) VALUES ('Após restaurar', '', 0);")
            self.assertEqual(self.sql('SELECT MAX(id) FROM estoque_restauracao.produtos;'), '1000')
            restored_hash = self.sql("SELECT senha_hash FROM estoque_restauracao.usuarios WHERE id=1;")
            self.assertEqual(restored_hash, self.sql('SELECT senha_hash FROM usuarios WHERE id=1;'))
        finally:
            self.sql('DROP DATABASE estoque_restauracao;')

    def test_backup_empty_catalog(self):
        status, backup, _ = self.request('backup.php', dict(csrf_token=self.token))
        self.assertEqual(status, 200)
        self.assertIn('CREATE TABLE `produtos`', backup)
        self.assertNotIn('INSERT INTO `produtos`', backup)
        self.assertIn('INSERT INTO `usuarios`', backup)

    def test_export_failures_do_not_download_partial_files(self):
        self.sql('DROP TABLE produtos;')
        for route, data in [('exportar.php', None), ('backup.php', dict(csrf_token=self.token))]:
            status, page, headers = self.request(route, data)
            self.assertEqual(status, 503)
            self.assertIn('Não foi possível gerar', page)
            self.assertNotIn('Content-Disposition', headers)
            self.assertNotIn('CREATE TABLE', page)

    def test_private_files_are_not_served(self):
        # Só public/ é servida: configuração, código, testes e scripts não podem vazar nem executar.
        for path in ('scripts/criar-admin.php', 'config/database.php', 'src/bootstrap.php', 'templates/erro.php',
                     'tests/regression.php', 'database.sql', 'README.md', '.env.example', '../config/database.php'):
            with self.subTest(path=path):
                _, page, _ = self.request(path)
                for secret in ('<?php', 'conectarBanco', 'CREATE TABLE', 'verificações passaram', 'DB_PASSWORD'):
                    self.assertNotIn(secret, page)
        self.assertEqual(self.sql('SELECT COUNT(*) FROM usuarios;'), '1')

    def test_security_headers_and_no_inline_scripts(self):
        self.create()
        for route in ('index.php', 'login.php'):
            _, page, headers = self.request(route)
            self.assertEqual(headers['X-Frame-Options'], 'DENY')
            self.assertEqual(headers['X-Content-Type-Options'], 'nosniff')
            self.assertIn("frame-ancestors 'none'", headers['Content-Security-Policy'])
            self.assertIn("script-src 'self'", headers['Content-Security-Policy'])
            self.assertNotRegex(page, r'\son[a-z]+=|<script>')
        self.assertIn('data-confirmar=', self.request('index.php')[1])
        status, script, _ = self.request('assets/app.js')
        self.assertEqual(status, 200)
        self.assertIn('data-fechar-aviso', script)

    def test_search_treats_like_wildcards_as_text(self):
        expected = {name: self.create(nome=name, descricao='') for name in ('Desconto 50%', 'Desconto 500', 'a_b', 'axb')}
        for term, names in (('50%', ['Desconto 50%']), ('a_b', ['a_b']), ('50', ['Desconto 500', 'Desconto 50%'])):
            with self.subTest(term=term):
                page = self.request('index.php?' + urllib.parse.urlencode(dict(q=term)))[1]
                self.assertEqual(self.listing_ids(page), [expected[name] for name in names])
        _, document, _ = self.request('exportar.php?q=' + urllib.parse.quote('50%'))
        rows = list(csv.DictReader(io.StringIO(document.lstrip('﻿')), delimiter=';'))
        self.assertEqual([row['Nome'] for row in rows], ['Desconto 50%'])

    def test_filters_and_numbered_pagination(self):
        self.seed_catalog()  # id 1..25, preço = 101 - id
        self.sql('UPDATE produtos SET quantidade = 1 WHERE id <= 5;')
        for query, expected in [
                (dict(repor='1'), [5, 4, 3, 2, 1]),
                (dict(preco_min='80', preco_max='90,00'), list(range(21, 10, -1))),
                (dict(preco_min='90', preco_max='80'), list(range(21, 10, -1))),
                (dict(repor='1', preco_max='97'), [5, 4]),
                (dict(repor='1', q='Item0', ordenacao='antigos'), [1, 2, 3, 4, 5])]:
            with self.subTest(query=query):
                status, page, _ = self.request('index.php?' + urllib.parse.urlencode(query))
                self.assertEqual(status, 200)
                self.assertEqual(self.listing_ids(page), expected)
        page = self.request('index.php?preco_min=abc')[1]
        self.assertIn('é inválido e foi ignorado', page)
        self.assertEqual(len(self.listing_ids(page)), 20)

        _, page, _ = self.request('index.php?por_pagina=10&repor=0')
        self.assertEqual(self.listing_ids(page), list(range(25, 15, -1)))
        self.assertRegex(page, r'aria-current="page"[^>]*>1<')
        link = html.unescape(re.search(r'href="([^"]+)"\s+aria-label="Página 3"', page).group(1))
        self.assertEqual(urllib.parse.parse_qs(urllib.parse.urlsplit(link).query), dict(pagina=['3'], por_pagina=['10']))
        _, page, _ = self.request(link)
        self.assertEqual(self.listing_ids(page), [5, 4, 3, 2, 1])
        self.assertIn('21–25', page)

        _, page, _ = self.request('index.php?' + urllib.parse.urlencode(dict(repor='1', ordenacao='antigos')))
        export = html.unescape(re.search(r'href="(exportar\.php[^"]*)"', page).group(1))
        _, document, _ = self.request(export)
        rows = list(csv.DictReader(io.StringIO(document.lstrip('﻿')), delimiter=';'))
        self.assertEqual([int(row['ID']) for row in rows], [1, 2, 3, 4, 5])

    def test_saving_unchanged_product_reports_success(self):
        product_id = self.create()
        for attempt in range(2):
            _, page, _ = self.request(f'produto-editar.php?id={product_id}', self.data)
            self.assertIn('Alterações salvas com sucesso.', page)

    def test_wrong_current_password_limit_ends_session(self):
        for attempt in range(4):
            page = self.request('senha.php', dict(csrf_token=self.token, senha_atual='errada', senha='Nova-senha-segura-123'))[1]
            self.assertIn('A senha atual está incorreta.', page)
        status, page, _ = self.request('senha.php', dict(csrf_token=self.token, senha_atual='errada', senha='Nova-senha-segura-123'))
        self.assertEqual(status, 200)
        self.assertIn('Por segurança, entre novamente.', page)
        self.assertIn('action="login.php"', self.request('index.php')[1])
        self.login_as('admin@example.test', self.admin_password)

    def run_script(self, name, stdin=""):
        return subprocess.run(["php", str(ROOT / "scripts" / name)], env=self.env, input=stdin,
                              text=True, capture_output=True, timeout=30)

    def test_sample_data_script_only_fills_empty_table(self):
        result = self.run_script("popular-exemplos.php")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("52 produtos inseridos.", result.stdout)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "52")
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos WHERE quantidade <= estoque_minimo;"),
                         re.search(r"Para repor: (\d+)", result.stdout).group(1))
        result = self.run_script("popular-exemplos.php")
        self.assertEqual(result.returncode, 1)
        self.assertIn("Nada foi inserido.", result.stderr)
        self.assertEqual(self.sql("SELECT COUNT(*) FROM produtos;"), "52")

    def test_define_admin_script_resets_existing_and_creates_new(self):
        result = self.run_script("definir-admin.php", "admin@example.test\nSenha-diferente-1\nOutra-senha-12\n")
        self.assertEqual(result.returncode, 1)
        self.assertIn("As senhas não conferem.", result.stderr)
        self.login_as("admin@example.test", self.admin_password)

        user_id = self.add_user("consulta")
        self.sql(f"UPDATE usuarios SET ativo = 0, tentativas = 5, bloqueado_ate = UTC_TIMESTAMP() + INTERVAL 1 HOUR WHERE id = {user_id};")
        result = self.run_script("definir-admin.php", "outro@example.test\nRecuperada-senha-1\nRecuperada-senha-1\nn\n")
        self.assertEqual(result.returncode, 1)
        self.assertIn("Cancelado.", result.stderr)
        self.assertEqual(self.sql(f"SELECT perfil, ativo FROM usuarios WHERE id = {user_id};"), "consulta\t0")

        result = self.run_script("definir-admin.php", "Outro@Example.test\nRecuperada-senha-1\nRecuperada-senha-1\ns\n")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(self.sql(f"SELECT perfil, ativo, tentativas, bloqueado_ate IS NULL, versao_sessao FROM usuarios WHERE id = {user_id};"),
                         "admin\t1\t0\t1\t2")
        self.login_as("outro@example.test", "Recuperada-senha-1")

        result = self.run_script("definir-admin.php", "novo@example.test\nNova-senha-admin-1\nNova-senha-admin-1\nNova Admin\n")
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertIn("Administrador criado.", result.stdout)
        self.assertEqual(self.sql("SELECT nome, perfil, ativo FROM usuarios WHERE email = 'novo@example.test';"),
                         "Nova Admin\tadmin\t1")
        self.login_as("novo@example.test", "Nova-senha-admin-1")

        result = self.run_script("definir-admin.php", "email-invalido\n")
        self.assertEqual(result.returncode, 1)
        self.assertIn("Informe um e-mail válido", result.stderr)


if __name__ == "__main__":
    unittest.main(verbosity=2)

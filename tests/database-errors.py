"""Testes HTTP de indisponibilidade; requer PHP e Python 3, sem banco real."""

import http.cookiejar
import json
import os
from pathlib import Path
import re
import socket
import subprocess
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request


ROOT = Path(__file__).resolve().parent.parent


def main():
    with tempfile.TemporaryDirectory(prefix="estoque-tests-") as directory:
        log = Path(directory) / "php.log"
        # Reserva uma porta sem escutá-la para garantir conexão recusada no PDO.
        with socket.socket() as unavailable, socket.socket() as address:
            unavailable.bind(("127.0.0.1", 0))
            address.bind(("127.0.0.1", 0))
            port = address.getsockname()[1]
            database_port = unavailable.getsockname()[1]
        env = dict(os.environ, DB_HOST="127.0.0.1", DB_PORT=str(database_port),
                   DB_NAME="estoque_tests", DB_USER="estoque_tests", DB_PASSWORD="test-secret")
        # Mantém a porta do banco reservada enquanto o servidor PHP roda.
        with socket.socket() as reserved:
            reserved.bind(("127.0.0.1", database_port))
            server = subprocess.Popen([
                "php", "-d", f"session.save_path={directory}",
                "-d", f"error_log={log}", "-d", "display_errors=1",
                "-S", f"127.0.0.1:{port}", "-t", str(ROOT / "public"),
            ], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            try:
                opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))

                def request(path, data=None):
                    body = None if data is None else urllib.parse.urlencode(data).encode()
                    try:
                        response = opener.open(f"http://127.0.0.1:{port}/{path}", body, timeout=3)
                    except urllib.error.HTTPError as error:
                        response = error
                    with response:
                        return response.status, response.read().decode()

                for attempt in range(50):
                    try:
                        status, html = request("login.php")
                        break
                    except urllib.error.URLError:
                        if server.poll() is not None:
                            raise RuntimeError("Não foi possível iniciar o servidor PHP")
                        time.sleep(0.05)
                else:
                    raise RuntimeError("O servidor PHP não iniciou a tempo")

                assert status == 200
                token = re.search(r'name="csrf_token" value="([a-f0-9]+)"', html).group(1)
                status, html = request("login.php", dict(csrf_token=token, email="admin@example.test", senha="Senha-de-teste-123"))
                assert status == 503
                assert 'Não foi possível acessar o serviço.' in html
                assert all(text not in html for text in ["SQLSTATE", "PDOException", "Stack trace", "test-secret", str(ROOT)])
                for route in ["index.php", "produto-novo.php", "produto-editar.php?id=1", "produto-excluir.php", "usuarios.php", "senha.php"]:
                    status, html = request(route)
                    assert status == 200 and 'action="login.php"' in html, route
                assert request("login.php", dict(csrf_token="invalid", email="admin@example.test", senha="Senha-de-teste-123"))[0] == 419
                assert request("logout.php")[0] == 405
                events = [json.loads(line.split("[estoque] ", 1)[1]) for line in log.read_text().splitlines() if "[estoque] " in line]
                assert len(events) == 1 and events[0]['operacao'] == 'login', events
                assert events[0]['mensagem'] and events[0]['sqlstate']
                assert 'test-secret' not in log.read_text() and 'Senha-de-teste-123' not in log.read_text()
                print("Testes HTTP passaram: login com banco indisponível, rotas protegidas, logs e CSRF.")
            finally:
                server.terminate()
                server.wait(timeout=5)


if __name__ == "__main__":
    main()

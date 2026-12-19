#!/usr/bin/env python3
"""Opt-in HTTP integration test against a DISPOSABLE MySQL/MariaDB server.

Set ARZ_TEST_DB_PORT, ARZ_TEST_DB_USER and ARZ_TEST_DB_PASSWORD. The account
must be allowed to create/drop a randomly named test database. Never use
production credentials. The PHP test router simulates a remote address over plain HTTP; it is not deployed to any CMS or used as a TLS proxy.
"""
import contextlib
import fcntl
import hashlib
import http.client
import io
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import sys
import tarfile
import tempfile
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
BASE = os.environ.get("ARZ_TEST_BASE", "efd9d4d6a5a04f6ac700ce22b0bd3730f23cfa82")
PASSWORD = "Test-only-password-2026"


def php(*args, env, cwd):
    return subprocess.check_output(["php", *args], env=env, cwd=cwd, text=True).strip()


def check(condition, label):
    if not condition:
        raise AssertionError(label)
    print("PASS:", label, flush=True)


def run():
    if not os.environ.get("ARZ_TEST_DB_PORT") or not os.environ.get("ARZ_TEST_DB_USER"):
        raise SystemExit("Set ARZ_TEST_DB_PORT and ARZ_TEST_DB_USER on a disposable database server")
    env = os.environ.copy()
    env.update(ARZ_TEST_DB_NAME="arz_update_test_" + secrets.token_hex(6), ARZ_TEST_ADMIN_PASSWORD=PASSWORD)
    with tempfile.TemporaryDirectory(prefix="arz-hosted-update-") as folder:
        tmp = Path(folder)
        site = tmp / "site"
        site.mkdir()
        archive = subprocess.check_output(["git", "archive", BASE], cwd=ROOT)
        with tarfile.open(fileobj=io.BytesIO(archive)) as tf:
            tf.extractall(site, filter="data")
        package = tmp / "update.zip"
        subprocess.run([sys.executable, str(ROOT / "tools/build-update.py"), BASE, "HEAD", str(package)], check=True, cwd=ROOT)
        digest = hashlib.sha256(package.read_bytes()).hexdigest()
        sessions = tmp / "sessions"
        sessions.mkdir()
        check("3.3.6" in (site / "core/bootstrap.php").read_text(), "source 3.3.6 without manual changes")
        # All test data and secrets are isolated from the source repository.
        db = """
        ['host'=>'127.0.0.1','port'=>(int)getenv('ARZ_TEST_DB_PORT'),
        'name'=>getenv('ARZ_TEST_DB_NAME'),'user'=>getenv('ARZ_TEST_DB_USER'),
        'password'=>getenv('ARZ_TEST_DB_PASSWORD')?:'']
        """
        init = "require 'core/bootstrap.php';require 'core/installer.php';install_cms(" + db + ",'Hosted test','testadmin',getenv('ARZ_TEST_ADMIN_PASSWORD'));"
        try:
            php("-r", init, env=env, cwd=site)
            config = (site / "site/config/local.php").read_bytes()
            (site / "site/uploads/fixture.png").write_bytes(b"fixture")
            snapshot = """require 'core/bootstrap.php';$rows=[];foreach(backup_tables() as $table){if($table==='cms_login_attempts')continue;$r=database()->query('SELECT * FROM '.$table)->fetchAll();usort($r,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));$rows[$table]=$r;}echo hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));"""
            before = php("-r", snapshot, env=env, cwd=site)
            router = tmp / "test-router.php"
            # No user supplied HTTP header is used to set HTTPS or REMOTE_ADDR.
            router.write_text("""<?php
                unset($_SERVER['HTTPS']); $_SERVER['REMOTE_ADDR']='203.0.113.9';
                $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
                if(!preg_match('~^/admin/[a-z-]+\.php$~D',$path)&&$path!=='/index.php'){
                    http_response_code(404);exit;
                }
                $_SERVER['SCRIPT_NAME']=$path; require getcwd().$path;
            """)
            with socket.socket() as sock:
                sock.bind(("127.0.0.1", 0))
                port = sock.getsockname()[1]
            with (tmp / "server.log").open("w+") as log:
                server = subprocess.Popen(["php", "-d", f"session.save_path={sessions}", "-S", f"127.0.0.1:{port}", str(router)], cwd=site, env=env, stdout=log, stderr=log)
                try:
                    cookie = ""
                    def request(path, body=None, content_type=None):
                        nonlocal cookie
                        headers = {"Cookie": cookie} if cookie else {}
                        if content_type:
                            headers["Content-Type"] = content_type
                        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=20)
                        try:
                            conn.request("POST" if body is not None else "GET", path, body, headers)
                            resp = conn.getresponse()
                            for name, value in resp.getheaders():
                                if name.lower() == "set-cookie":
                                    cookie = value.split(";", 1)[0]
                            return resp.status, resp.read().decode("utf-8"), resp.getheader("Location")
                        finally:
                            conn.close()
                    for _ in range(60):
                        try:
                            status, page, _ = request("/admin/core-update.php")
                            break
                        except OSError:
                            time.sleep(.1)
                    else:
                        raise AssertionError("PHP test server did not start")
                    check(status == 303, "unauthenticated update request rejected")
                    status, page, _ = request("/admin/login.php")
                    csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]
                    status, _, _ = request("/admin/login.php", urllib.parse.urlencode({"csrf": csrf, "username": "testadmin", "password": PASSWORD}), "application/x-www-form-urlencoded")
                    check(status == 303, "administrator login")
                    status, page, _ = request("/admin/core-update.php")
                    check(status == 200 and 'name="current_password"' in page, "remote HTTP update form")
                    csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]

                    def upload(**overrides):
                        form = dict(csrf=csrf, action="install", backup="1", current_password=PASSWORD, sha256=digest)
                        form.update(overrides)
                        boundary = "arz-" + secrets.token_hex(12)
                        chunks = []
                        for key, value in form.items():
                            chunks.append(f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode())
                        chunks.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="package"; filename="update.zip"\r\nContent-Type: application/zip\r\n\r\n'.encode(), package.read_bytes(), f'\r\n--{boundary}--\r\n'.encode()])
                        return request("/admin/core-update.php", b"".join(chunks), "multipart/form-data; boundary=" + boundary)

                    check(upload(csrf="invalid")[0] == 403, "invalid CSRF rejected")
                    check("Контрольная сумма ZIP не совпадает" in upload(sha256="0" * 64)[1], "invalid hash rejected")
                    check("Установка не производилась" in upload(action="inspect", current_password="")[1], "inspection without installation")
                    check("Сначала сохраните" in upload(backup="")[1], "backup confirmation required")
                    for index in range(5):
                        check("Неверный пароль администратора" in upload(current_password="wrong")[1], f"wrong password rejected {index+1}/5")
                    check("Слишком много попыток" in upload()[1], "correct password blocked after guessing limit")
                    php("-r", "require 'core/bootstrap.php';database()->exec('UPDATE cms_login_attempts SET window_started=0');", env=env, cwd=site)
                    lockpath = site / "site/config/.core-update.lock"
                    with lockpath.open("rb") as lock:
                        fcntl.flock(lock, fcntl.LOCK_SH)
                        check(upload()[0] == 409, "active request blocks installation")
                    check("3.3.6" in (site / "core/bootstrap.php").read_text(), "all refusals preserve core")
                    status, _, location = upload()
                    check(status == 303 and location.endswith("/admin/core-update.php"), "ZIP installed via remote admin POST")
                    status, page, _ = request("/admin/core-update.php")
                    check(status == 200 and "Ядро успешно обновлено до версии 3.3.7" in page, "3.3.7 success after redirect")
                    check((site / "site/config/local.php").read_bytes() == config, "configuration untouched")
                    check((site / "site/uploads/fixture.png").read_bytes() == b"fixture", "uploads untouched")
                    check(php("-r", snapshot, env=env, cwd=site) == before, "all 31 non-login-attempt tables unchanged")
                    with lockpath.open("rb") as lock:
                        fcntl.flock(lock, fcntl.LOCK_EX)
                        check(request("/index.php")[0] == 503, "public requests blocked during exclusive update")
                    check(request("/index.php")[0] == 200, "public page available after update")
                    status, page, _ = request("/admin/security.php")
                    check(status == 200 and "Диагностика безопасности" in page, "administrator security diagnostics")
                    check("HTTP: данные сеанса" in page, "diagnostics reports HTTP without blocking")
                    admin_cookie = cookie
                    cookie = ""
                    status, page, _ = request("/admin/login.php")
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]
                    status, page, _ = request("/admin/login.php", urllib.parse.urlencode({"csrf": token, "username": "testadmin' OR '1'='1", "password": PASSWORD}), "application/x-www-form-urlencoded")
                    check("Неверное имя пользователя или пароль" in page, "SQL injection rejected at login")
                    check(request("/admin/security.php")[0] == 303, "unauthenticated diagnostics rejected")
                    php("-r", "require 'core/bootstrap.php';user_save(0,'testmember',getenv('ARZ_TEST_ADMIN_PASSWORD'),false,[]);", env=env, cwd=site)
                    status, page, _ = request("/admin/login.php")
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]
                    status, _, _ = request("/admin/login.php", urllib.parse.urlencode({"csrf": token, "username": "testmember", "password": PASSWORD}), "application/x-www-form-urlencoded")
                    check(status == 303, "member login")
                    check(request("/admin/security.php")[0] == 403, "member cannot open diagnostics")
                    check(request("/admin/core-update.php")[0] == 403, "member cannot access updater")
                    for name in ("maintenance", "users", "user-edit", "roles", "role-edit", "modules", "module-install", "site", "layout", "menus", "materials-export", "materials-import", "types", "taxonomy", "views", "blocks", "themes", "materials"):
                        check(request("/admin/" + name + ".php")[0] == 403, "member without grants denied: " + name)
                    cookie = ""
                    status, page, _ = request("/admin/login.php")
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]
                    status, _, _ = request("/admin/login.php", urllib.parse.urlencode({"csrf": token, "username": "testadmin", "password": PASSWORD}), "application/x-www-form-urlencoded")
                    check(status == 303, "second administrator session")
                    other_cookie = cookie
                    cookie = admin_cookie
                    status, page, _ = request("/admin/profile.php")
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', page)[1]
                    new_password = PASSWORD + "-new"
                    status, _, _ = request("/admin/profile.php", urllib.parse.urlencode({"csrf": token, "old_password": PASSWORD, "password": new_password, "confirm_password": new_password}), "application/x-www-form-urlencoded")
                    check(status == 303, "password change")
                    cookie = other_cookie
                    check(request("/admin/security.php")[0] == 303, "other session revoked after password change")

                except BaseException:
                    log.seek(0)
                    print(log.read(), file=sys.stderr)
                    raise
                finally:
                    server.terminate()
                    try:
                        server.wait(timeout=5)
                    except subprocess.TimeoutExpired:
                        server.kill()
                        server.wait()
        finally:
            # Only the uniquely named temporary database defined above.
            php("-r", "require 'core/database.php';connect_database(" + db + ",false)->exec('DROP DATABASE IF EXISTS `'.getenv('ARZ_TEST_DB_NAME').'`');", env=env, cwd=site)


if __name__ == "__main__":
    run()

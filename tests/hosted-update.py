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
import json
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
import zipfile
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parents[1]
BASE = os.environ.get("ARZ_TEST_BASE", "bc1b765a2dd0b0db739437b34eb1a27ead8a521d")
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
        subprocess.run(["php", str(ROOT / "tools/build-update.php"), BASE, subprocess.check_output(["git", "rev-parse", "HEAD"], cwd=ROOT, text=True).strip(), str(package)], check=True, cwd=ROOT)
        digest = hashlib.sha256(package.read_bytes()).hexdigest()
        sessions = tmp / "sessions"
        sessions.mkdir()
        source_version = re.search(r"const CMS_VERSION = '([^']+)';", (site / "core/bootstrap.php").read_text())[1]
        target_version = re.search(r"const CMS_VERSION = '([^']+)';", (ROOT / "core/bootstrap.php").read_text())[1]
        check(source_version != target_version, "source " + source_version + " without manual changes")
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
            router.write_text(r"""<?php
                unset($_SERVER['HTTPS']); $_SERVER['REMOTE_ADDR']='203.0.113.9';
                $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
                if($path==='/'){$path='/index.php';}
                if(!preg_match('~^/admin/[a-z-]+\.php$~D',$path)&&!in_array($path,['/index.php','/material.php','/catalog.php','/search.php','/view.php','/route.php','/taxonomy.php','/term.php','/vocabulary.php','/views.php'],true)){
                    if(preg_match('~^/[a-z0-9_-]+$~D',$path)){$path='/route.php';}
                    else{http_response_code(404);exit;}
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
                    def request(path, body=None, content_type=None, extra_headers=None, binary=False):
                        nonlocal cookie
                        headers = {"Cookie": cookie} if cookie else {}
                        headers.update(extra_headers or {})
                        if content_type:
                            headers["Content-Type"] = content_type
                        conn = http.client.HTTPConnection("127.0.0.1", port, timeout=20)
                        try:
                            conn.request("POST" if body is not None else "GET", path, body, headers)
                            resp = conn.getresponse()
                            for name, value in resp.getheaders():
                                if name.lower() == "set-cookie":
                                    cookie = value.split(";", 1)[0]
                            data = resp.read()
                            return resp.status, data if binary else data.decode("utf-8"), resp.getheader("Location")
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
                    check("const CMS_VERSION = '" + source_version + "';" in (site / "core/bootstrap.php").read_text(), "all refusals preserve core")
                    status, _, location = upload()
                    check(status == 303 and location.endswith("/admin/core-update.php"), "ZIP installed via remote admin POST")
                    status, page, _ = request("/admin/core-update.php")
                    check(status == 200 and ("Ядро успешно обновлено до версии " + target_version) in page, target_version + " success after redirect")
                    check(re.search(r'name="backup" value="1" checked', page) and re.search(r'name="external_backup" value="1" checked', page), "backup options checked on fresh form")
                    # A POST lacking the explicit backup flag must still be rejected. The old
                    # updater installation test already checks this; exercise the new form using
                    # an inspection POST with absent fields, which preserves their unchecked state.
                    status, unchecked_page, _ = upload(action="inspect", backup="", external_backup="")
                    check(status == 200 and 'name="backup" value="1" checked' not in unchecked_page and 'name="external_backup" value="1" checked' not in unchecked_page, "explicit unchecked update options remain unchecked")

                    check((site / "site/config/local.php").read_bytes() == config, "configuration untouched")
                    check((site / "site/uploads/fixture.png").read_bytes() == b"fixture", "uploads untouched")
                    check(php("-r", snapshot, env=env, cwd=site) == before, "all 31 non-login-attempt tables unchanged")
                    with lockpath.open("rb") as lock:
                        fcntl.flock(lock, fcntl.LOCK_EX)
                        check(request("/index.php")[0] == 503, "public requests blocked during exclusive update")
                    check(request("/")[0] == 200, "public page available after update")
                    check(request("/index.php")[0] == 301, "legacy home URL redirects")
                    check(list((site/"site/config").glob("cms-backup-before-" + source_version + "-*.json")), "automatic pre-update backup")
                    # Theme packages: actual admin HTTP upload, password confirmation and round trip.
                    theme_path = "/admin/themes.php"
                    status, theme_page, _ = request(theme_path)
                    check(status == 200 and "Установить тему из ZIP" in theme_page, "theme upload is in Appearance")
                    theme_csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', theme_page)[1]
                    def theme_archive(css):
                        out = io.BytesIO()
                        with zipfile.ZipFile(out, "w") as z:
                            z.writestr("site/themes/test_theme/theme.json", json.dumps({"label":"Theme test"}))
                            z.writestr("site/themes/test_theme/style.css", css)
                        return out.getvalue()
                    theme_zip = theme_archive(".panel {}")
                    def theme_upload(payload=theme_zip, **overrides):
                        form = dict(csrf=theme_csrf, action="theme_install", form_complete="1", theme_password=PASSWORD, theme_trusted="1")
                        form.update(overrides)
                        boundary = "theme-" + secrets.token_hex(12)
                        chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in form.items()]
                        chunks += [f'--{boundary}\r\nContent-Disposition: form-data; name="theme_zip"; filename="theme.zip"\r\nContent-Type: application/zip\r\n\r\n'.encode(), payload, f'\r\n--{boundary}--\r\n'.encode()]
                        return request(theme_path, b"".join(chunks), "multipart/form-data; boundary=" + boundary)
                    installed_theme = site / "site/themes/test_theme"
                    check(theme_upload(csrf="bad")[0] == 403, "theme installation CSRF")
                    check("Проверена тема" in theme_upload(action="theme_inspect", theme_password="")[1] and not installed_theme.exists(), "inspection does not install")
                    check("Неверный пароль" in theme_upload(theme_password="wrong")[1] and not installed_theme.exists(), "theme password required")
                    check("SHA-256 не совпадает" in theme_upload(theme_sha256="0"*64)[1], "theme hash mismatch")
                    check(theme_upload()[0] == 303 and installed_theme.is_dir(), "theme installation without separate key")
                    check("Тема уже установлена" in theme_upload()[1], "explicit replacement required")
                    check(theme_upload(theme_archive(".panel {color:red}"), theme_replace="1")[0] == 303, "theme update")
                    check((installed_theme/"style.css").read_text()==".panel {color:red}", "updated bytes")
                    form = dict(csrf=theme_csrf, action="theme_export", form_complete="1", package_key="test_theme")
                    status, exported, _ = request(theme_path, urllib.parse.urlencode(form), "application/x-www-form-urlencoded", binary=True)
                    check(status == 200 and zipfile.ZipFile(io.BytesIO(exported)).read("site/themes/test_theme/style.css")==b".panel {color:red}", "theme ZIP export")
                    form.update(action="theme_delete", theme_password=PASSWORD, theme_trusted="1")
                    check(request(theme_path, urllib.parse.urlencode(form), "application/x-www-form-urlencoded")[0] == 303 and not installed_theme.exists(), "inactive theme deletion")
                    # Type settings: read routes, preserve schema, isolate field updates and enforce CSRF.
                    type_fixture = """require 'core/bootstrap.php';$p=database();$type=default_content_type_id();$p->exec("INSERT INTO cms_content_types(machine_name,label,description) VALUES('nav_test','Nav test','')");$other=(int)$p->lastInsertId();$q=$p->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,public_flag,weight,options_json,help_text) VALUES(?, 'nav_field','Nav field','text',0,1,10,'[]','')");$q->execute([$type]);$field=(int)$p->lastInsertId();$q->execute([$other]);echo json_encode([$type,$field,(int)$p->lastInsertId()]);"""
                    tid, fid, other_fid = json.loads(php("-r", type_fixture, env=env, cwd=site))
                    types_path = "/admin/types.php"
                    status, type_list, _ = request(types_path)
                    check(status == 200 and all(label in type_list for label in ("Настройка группового вывода полей", "Компоновка страницы", "Блоки")), "type actions visible")
                    status, arrays_page, _ = request("/admin/views.php")
                    check(status == 200 and "Массивы данных (Arrays)" in arrays_page and "Создать массив" in arrays_page, "array terminology")
                    status, image_field_page, _ = request(f"/admin/field-edit.php?type={tid}")
                    check(status == 200 and '<option value="image"' in image_field_page, "custom image field option")
                    status, page_settings, _ = request("/admin/page-presentations.php")
                    check(status == 200 and "<h1>Компоновки страниц</h1>" in page_settings and "Изменить компоновку" in page_settings, "layout overview with direct editor actions")
                    check(all(x in page_settings for x in ("<summary>Управление материалами</summary>", "<summary>Таксономия</summary>", "<summary>Система</summary>", "data-admin-nav")), "grouped admin navigation")
                    field_path = f"/admin/type-presentation.php?id={tid}"
                    status, field_page, _ = request(field_path)
                    check(status == 200 and "Nav field" in field_page, "field presentation opened")
                    check(request(f"/admin/type-blocks.php?id={tid}")[0] == 200, "context block list opened")
                    check(request(f"/admin/layout.php?scope=material&level=type&id={tid}")[0] == 200, "direct layout opened")
                    # A normal editor save applies immediately; an older unpublished layout stays untouched.
                    layout_path = "/admin/layout.php?scope=home"
                    fixture = """require 'core/bootstrap.php';$p=database();theme_setting_set($p,'home_kind','default');$id=block_save(0,array_replace(block_definition_defaults(),['label'=>'345 group fixture','kind'=>'material_fields']));layout_save($p,'home','active',layout_defaults());layout_save($p,'home','draft',['mode'=>'native','items'=>[['block_id'=>$id,'region'=>'content','weight'=>42,'enabled'=>true,'show_title'=>false]]]);echo $id;"""
                    layout_bid = php("-r", fixture, env=env, cwd=site)
                    status, layout_page, _ = request(layout_path)
                    check(status == 200 and "Сохранить компоновку" in layout_page and "Сохранить черновик" not in layout_page and "Открыть архив прежних настроек" in layout_page, "single layout save with archived settings")
                    layout_csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', layout_page)[1]
                    layout_snapshot = """require 'core/bootstrap.php';$s=site_settings();echo json_encode([$s[layout_key('home','active')]??'', $s[layout_key('home','draft')]??'']);"""
                    original_layouts = php("-r", layout_snapshot, env=env, cwd=site)
                    def layout_post(action, **extra):
                        form = dict(csrf=layout_csrf, action=action, form_complete="1", mode="native", add_block=layout_bid, add_region="content")
                        form.update(extra)
                        return request(layout_path, urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    check(layout_post("save", csrf="bad")[0] == 403, "layout save CSRF")
                    status, added, _ = layout_post("add")
                    check(status == 200 and "345 group fixture" in added and "главная страница не выводит отдельный материал" in added, "context explanation and add without saving")
                    check(php("-r", layout_snapshot, env=env, cwd=site) == original_layouts, "add does not change current or archived layout")
                    item = {"items[0][block_id]":layout_bid,"items[0][region]":"content","items[0][weight]":"10","items[0][enabled]":"1"}
                    check(layout_post("save", appearance="invalid", **item)[0] == 200, "invalid appearance rejected")
                    check(php("-r", layout_snapshot, env=env, cwd=site) == original_layouts, "invalid appearance does not mutate settings")
                    check(layout_post("save", appearance="unified", **item)[0] == 303, "layout save applies immediately")
                    new_layouts = json.loads(php("-r", layout_snapshot, env=env, cwd=site))
                    check(json.loads(new_layouts[0])["items"][0]["weight"] == 10 and new_layouts[1] == json.loads(original_layouts)[1], "active updated and archive untouched")
                    check(json.loads(new_layouts[0])["appearance"] == "unified", "appearance saved independently")
                    status, unified_html, _ = request("/")
                    check(status == 200 and 'data-layout-appearance="unified"' in unified_html and "cms-composition-surface" in unified_html, "unified public home")
                    check(layout_post("save", appearance="cards", **item)[0] == 303, "card appearance save")
                    status, cards_html, _ = request("/")
                    check(status == 200 and 'data-layout-appearance="cards"' in cards_html and "cms-composition-surface" not in cards_html, "separate public home")
                    status, registry_page, _ = request(f"/admin/fields.php?field=f_{fid}")
                    check(status == 200 and "главная страница не выводит отдельный материал" in registry_page, "field registry explains unavailable home placement")
                    check(layout_post("reset", confirm_reset="1")[0] == 303, "reset active layout")
                    reset_layouts = json.loads(php("-r", layout_snapshot, env=env, cwd=site))
                    check(reset_layouts[0] == "" and reset_layouts[1] == new_layouts[1], "restore default without deleting archive")
                    check(request(layout_path+"&archive=1")[0] == 200, "archive can be opened explicitly")
                    check(request("/admin/type-presentation.php?id=0")[0] == 404, "invalid type rejected")
                    field_token = re.search(r'name="csrf" value="([a-f0-9]+)"', field_page)[1]
                    def save_field(**overrides):
                        form = dict(csrf=field_token, action="field", form_complete="1", field_id=fid, public_flag="1", display_position="header", weight="42")
                        form.update(overrides)
                        return request(field_path, urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    check(save_field(csrf="invalid")[0] == 403, "field presentation CSRF")
                    check("Проверьте поле" in save_field(field_id=other_fid)[1], "cross-type field update rejected")
                    check("Проверьте поле" in save_field(display_position="invalid")[1], "invalid position rejected")
                    check(save_field()[0] == 303, "field presentation saves")
                    state = php("-r", f"require 'core/bootstrap.php';echo json_encode([content_field({tid},{fid})['weight'],field_display_position(site_settings(),{fid}),field_display_position(site_settings(),{other_fid})]);", env=env, cwd=site)
                    check(json.loads(state) == [42, "header", "legacy"] or json.loads(state) == ["42", "header", "legacy"], "field presentation isolated and persisted")
                    status, group_page, _ = request(field_path)
                    check(status == 200 and "Сохранить состав группы" in group_page and "Выбрать все публичные" in group_page, "central group selection UI")
                    revision = re.search(r'name="group_revision" value="([a-f0-9]+)"', group_page)[1]
                    def group_post(fields=(), standard=("title", "body"), **overrides):
                        form = dict(csrf=field_token, action="group", form_complete="1", group_revision=revision)
                        form.update(overrides)
                        pairs = list(form.items()) + [("group_fields[]", f) for f in fields] + [("standard[]", f) for f in standard]
                        return request(field_path, urllib.parse.urlencode(pairs), "application/x-www-form-urlencoded")
                    check(group_post(csrf="bad")[0] == 403, "group selection CSRF")
                    check("Выбрано недоступное поле" in group_post(fields=[other_fid])[1], "group selection rejects cross-type field")
                    check("Неизвестное стандартное поле" in group_post(standard=["unknown"])[1], "group selection rejects unknown standard")
                    check(group_post()[0] == 303, "group selection saved")
                    state = json.loads(php("-r", f"require 'core/bootstrap.php';$s=site_settings();echo json_encode([field_group_included($s,{fid}),field_group_included($s,{other_fid}),(int)content_field({tid},{fid})['public_flag'],field_display_position($s,{fid}),type_group_standard_config($s,{tid})]);", env=env, cwd=site))
                    check(state == [False, True, 1, "header", ["title","body"]], "group selection independent of public access, order and other types")
                    check(group_post(fields=[fid])[0] == 303, "group selection restored")
                    # Bulk field settings are scoped to one type and never modify data or field structures.
                    field_list_path = f"/admin/type-fields.php?id={tid}"
                    status, fields_page, _ = request(field_list_path)
                    check(status == 200 and all(x in fields_page for x in ("Добавить новое поле", "Правило заполнения", "Публикатор", "publisher_id", "Автоматическое отображение", "Использование", "Создать блок")), "new field table labels")
                    check("Изменить вид поля" not in fields_page and "Сделать обязательными" in fields_page and "Сделать необязательными" in fields_page, "approved bulk actions only")
                    check(f"field_id={fid}" in fields_page and f"field=f_{fid}#usage" in fields_page, "field block creation and usage links")
                    status, block_page, _ = request(f"/admin/block-edit.php?type={tid}&kind=material_field&field_id={fid}")
                    check(status == 200 and re.search(r'<option value="'+str(fid)+r'" selected>', block_page) is not None, "new block selects correct field")
                    # Real block editor POST (multipart), followed by a fresh GET:
                    # reproduce the exact administrator workflow for the subtitle.
                    subtitle_path = "/admin/block-edit.php?kind=material_subtitle"
                    status, subtitle_page, _ = request(subtitle_path)
                    check(status == 200 and 'name="library_style_fields[font-family]"' in subtitle_page, "subtitle library styling has native inputs")
                    subtitle_token = re.search(r'name="csrf" value="([a-f0-9]+)"', subtitle_page)[1]
                    style_names = set(re.findall(r'name="library_style_fields\[([^"]+)\]"', subtitle_page))
                    check("font-family" in style_names and "class" in style_names and len(style_names) == 15, "all native style controls are submitted")
                    def save_subtitle(path, font, missing=None):
                        boundary = "arz-style-" + secrets.token_hex(12)
                        form = dict(csrf=subtitle_token, action="save", form_complete="1", kind="material_subtitle",
                                    label="Subtitle native style fixture", body="", enabled="1", item_limit="5", library_style_form="1")
                        form.update({f"library_style_fields[{key}]": "" for key in sorted(style_names) if key != missing})
                        form["library_style_fields[font-family]"] = font
                        chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"\r\n\r\n{value}\r\n'.encode() for key, value in form.items()]
                        chunks.append(f"--{boundary}--\r\n".encode())
                        return request(path, b"".join(chunks), "multipart/form-data; boundary="+boundary)
                    check(save_subtitle(subtitle_path, "sans-serif")[0] == 303, "create subtitle with sans-serif from native form")
                    subtitle_bid = php("-r", """require 'core/bootstrap.php';echo database()->query("SELECT id FROM cms_blocks WHERE label='Subtitle native style fixture'")->fetchColumn();""", env=env, cwd=site)
                    subtitle_path = "/admin/block-edit.php?id=" + subtitle_bid
                    status, subtitle_page, _ = request(subtitle_path)
                    check(status == 200 and '<option value="sans-serif" selected>Без засечек</option>' in subtitle_page, "reopened subtitle retains sans-serif after actual HTTP save")
                    check(json.loads(php("-r", f"require 'core/bootstrap.php';echo json_encode(block_library_style(site_settings(),{subtitle_bid}));", env=env, cwd=site)) == {"style":{"font-family":"sans-serif"}}, "stored font matches form")
                    check(save_subtitle(subtitle_path, "Georgia", missing="color")[0] == 200, "incomplete native style form rejected")
                    check('<option value="sans-serif" selected>Без засечек</option>' in request(subtitle_path)[1], "incomplete form does not overwrite prior style")
                    check(save_subtitle(subtitle_path, "Georgia")[0] == 303, "change existing subtitle font")
                    check('<option value="Georgia" selected>Georgia</option>' in request(subtitle_path)[1], "new font persists after refresh")
                    check(save_subtitle(subtitle_path, "sans-serif")[0] == 303 and '<option value="sans-serif" selected>Без засечек</option>' in request(subtitle_path)[1], "existing subtitle switches back to sans-serif")
                    check(save_subtitle(subtitle_path, "")[0] == 303, "empty font resets theme")
                    check('<option value="" selected>По теме</option>' in request(subtitle_path)[1] and json.loads(php("-r", f"require 'core/bootstrap.php';echo json_encode(block_library_style(site_settings(),{subtitle_bid}));", env=env, cwd=site)) == [], "theme reset persists on reload")
                    status, publisher_page, _ = request("/admin/fields.php?field=s_author_id")
                    check(status == 200 and "Публикатор" in publisher_page, "legacy field registry key preserved")
                    def bulk_settings(action, ids=None, **overrides):
                        form = dict(csrf=field_token, section="fields", scope=tid, operation=action, ids=json.dumps(ids if ids is not None else [fid]), stage="preview")
                        form.update(overrides)
                        return request("/admin/bulk.php", urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    def settings_preview(action, ids, position=""):
                        form = dict(csrf=field_token, scope=tid, operation=action, ids=json.dumps(ids), field_settings_stage="preview", position=position)
                        return request("/admin/field-structure.php", urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    def settings_apply(preview, **overrides):
                        token = re.search(r'name="token" value="([a-f0-9]+)"', preview)[1]
                        form = dict(csrf=field_token, field_settings_stage="apply", token=token, confirmed="1")
                        form.update(overrides)
                        return request("/admin/field-structure.php", urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    check(bulk_settings("field_position", csrf="bad")[0] == 403, "field settings CSRF")
                    check("относится к другому типу" in bulk_settings("field_position", [other_fid])[1], "cross-type field selection rejected")
                    check("Выберите место автоматического отображения" in settings_preview("field_position", [fid], "wrong")[1], "invalid automatic position rejected")
                    check(bulk_settings("field_position")[0] == 200, "bulk position chooser")
                    # Snapshot before preview, verify no mutation, stale token and post-confirmation isolation.
                    before_settings = php("-r", snapshot, env=env, cwd=site)
                    status, position_preview, _ = settings_preview("field_position", [fid], "sidebar")
                    check(status == 200 and "В правой колонке" in position_preview and "Сохранить настройки" in position_preview, "bulk position preview")
                    check(php("-r", snapshot, env=env, cwd=site) == before_settings, "field settings preview writes nothing")
                    php("-r", f"require 'core/bootstrap.php';field_display_save(database(),{fid},'before');", env=env, cwd=site)
                    check("Повторите предварительную проверку" in settings_apply(position_preview)[1], "stale field settings plan rejected")
                    status, position_preview, _ = settings_preview("field_position", [fid], "sidebar")
                    check("Изменено полей: 1" in settings_apply(position_preview)[1], "confirmed bulk position saved")
                    check("устарело" in settings_apply(position_preview)[1], "field settings token single use")
                    state = php("-r", f"require 'core/bootstrap.php';echo json_encode([field_display_position(site_settings(),{fid}),field_display_position(site_settings(),{other_fid})]);", env=env, cwd=site)
                    check(json.loads(state) == ["sidebar", "legacy"], "bulk position isolated from other type")
                    # Empty type can be made required and optional. Populated type with missing values cannot.
                    other_type = int(php("-r", f"require 'core/bootstrap.php';echo database()->query('SELECT type_id FROM cms_content_fields WHERE id={other_fid}')->fetchColumn();", env=env, cwd=site))
                    status, required_preview, _ = bulk_settings("field_required", [other_fid], scope=other_type)
                    check("Сохранить настройки" in required_preview and "Изменено полей: 1" in settings_apply(required_preview)[1], "bulk required setting")
                    status, optional_preview, _ = bulk_settings("field_optional", [other_fid], scope=other_type)
                    check("Изменено полей: 1" in settings_apply(optional_preview)[1], "bulk optional setting")
                    # Explicit fixture guarantees a material exists without a value.
                    php("-r", f"require 'core/bootstrap.php';$p=database();$mid=material_save(0,['title'=>'Missing field fixture','body'=>'Test','summary'=>'','material_date'=>'2026-12-19','status'=>'draft'],null,1);$p->prepare('INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)')->execute([$mid,{tid}]);", env=env, cwd=site)
                    status, blocked_preview, _ = bulk_settings("field_required")
                    check("Материалов без значения" in blocked_preview and "Операция заблокирована" in blocked_preview and "Missing field fixture" in blocked_preview and "#additional-fields" in blocked_preview and 'name="token"' not in blocked_preview, "required field with missing values blocked")
                    status, import_page, _ = request("/admin/materials-import.php")
                    check(status == 200 and 'name="materials_json[]" accept=".json,.zip,application/json,application/zip" multiple' in import_page, "batch importer available on updated site")
                    import_csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', import_page)[1]
                    def material_upload(count=2, broken=False):
                        boundary = "arz-" + secrets.token_hex(12)
                        form = dict(csrf=import_csrf, action="preview", file_count=str(count))
                        chunks = [f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in form.items()]
                        for i in (1, 2):
                            raw = json.dumps(dict(format="arzamas-materials", version=1, materials=[dict(key=f"batch_http_{i}", type="page", title=f"Batch HTTP {i}", body="Test", body_format="text")])).encode()
                            if broken and i == 2: raw = b"{"
                            chunks.extend([f'--{boundary}\r\nContent-Disposition: form-data; name="materials_json[]"; filename="batch-{i}.json"\r\nContent-Type: application/json\r\n\r\n'.encode(), raw, b"\r\n"])
                        chunks.append(f'--{boundary}--\r\n'.encode())
                        return request("/admin/materials-import.php", b"".join(chunks), "multipart/form-data; boundary="+boundary)
                    before_preview = php("-r", snapshot, env=env, cwd=site)
                    check("Получены не все выбранные файлы" in material_upload(count=3)[1], "incomplete multipart batch rejected")
                    broken_page = material_upload(broken=True)[1]
                    check("batch-2.json" in broken_page and 'name="token"' not in broken_page, "invalid second file blocks entire preview")
                    status, preview, _ = material_upload()
                    check(status == 200 and "batch-1.json" in preview and "batch-2.json" in preview and "Новые материалы: 2" in preview, "two-file HTTP preview")
                    check(php("-r", snapshot, env=env, cwd=site) == before_preview, "preview writes no database records")
                    confirm = re.search(r'name="token" value="([a-f0-9]+)"', preview)[1]
                    status, result, _ = request("/admin/materials-import.php", urllib.parse.urlencode(dict(csrf=import_csrf, action="apply", token=confirm)), "application/x-www-form-urlencoded")
                    check(status == 200 and "Импорт завершён" in result and "Итог по файлам" in result, "confirmed HTTP batch with per-file report")
                    check(php("-r", """require 'core/bootstrap.php';echo database()->query("SELECT COUNT(*) FROM cms_materials WHERE title IN ('Batch HTTP 1','Batch HTTP 2') AND status='draft'")->fetchColumn();""", env=env, cwd=site) == "2", "both HTTP materials saved as drafts")
                    status, seo_page, _ = request("/admin/seo.php")
                    check(status == 200 and "Поисковая оптимизация" in seo_page, "SEO settings page")
                    token = re.search(r'name="csrf" value="([a-f0-9]+)"', seo_page)[1]
                    def save_seo(**overrides):
                        form = dict(csrf=token, base="http://example.test/", description="Описание & сайта", url_mode="auto")
                        form.update(overrides)
                        return request("/admin/seo.php", urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    check(save_seo(csrf="bad")[0] == 403, "SEO settings CSRF")
                    check("Укажите полный адрес" in save_seo(base="https://evil.test/?q=1")[1], "invalid origin rejected")
                    check(save_seo()[0] == 303, "SEO settings saved")
                    fixture = """require 'core/bootstrap.php';$p=database();$type=(int)$p->query('SELECT id FROM cms_content_types LIMIT 1')->fetchColumn();foreach(['published','draft','review'] as $status){$id=material_save(0,['title'=>'SEO '.$status,'body'=>'Текст материала','summary'=>'SEO & описание','material_date'=>'2026-12-19','status'=>$status],null,1);$p->prepare('INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)')->execute([$id,$type]);if($status==='published'){echo $id;}}"""
                    published_id = php("-r", fixture, env=env, cwd=site)
                    status, page, _ = request("/", extra_headers={"Host":"evil.test","X-Forwarded-Host":"evil.test","X-Forwarded-Proto":"https"})
                    check(status == 200 and 'rel="canonical" href="http://example.test/"' in page and "evil.test" not in page, "canonical uses configured HTTP origin not request Host")
                    check('name="description" content="Описание &amp; сайта"' in page and 'application/ld+json' in page, "home metadata and structured data")
                    status, _, location = request("/material.php?id="+published_id)
                    check(status == 301 and location == "/seo-published", "legacy numeric URL redirects to alias")
                    status, page, _ = request("/seo-published?utm_source=test")
                    check(status == 200 and 'href="http://example.test/seo-published"' in page and 'SEO &amp; описание' in page and 'og:type" content="article"' in page, "article canonical, escaped description and Open Graph")
                    # GEO fixture uses the existing author/reference and public field model.
                    geo_fixture = """require 'core/bootstrap.php';$p=database();
                    $p->exec("INSERT INTO cms_content_types(machine_name,label,description) VALUES('geo_person','GEO Person','')");
                    $personType=(int)$p->lastInsertId();
                    $articleType=(int)$p->query("SELECT mm.type_id FROM cms_material_type_map mm JOIN cms_materials m ON m.id=mm.material_id WHERE m.title='SEO published'")->fetchColumn();
                    $field=$p->prepare("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,public_flag,options_json,help_text) VALUES(?,?,?,?,?,'[]','')");
                    $field->execute([$personType,'geo_orcid','ORCID','text',1]);$orcid=(int)$p->lastInsertId();
                    $field->execute([$articleType,'geo_authors','Authors','entity_reference',1]);$authors=(int)$p->lastInsertId();
                    $p->prepare("INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,1)")->execute([$authors,$personType]);
                    $source=(int)$p->query("SELECT id FROM cms_materials WHERE title='SEO published'")->fetchColumn();
                    foreach([['GEO Author A','published'],['GEO Author B','published'],['GEO Private Author','draft']] as $i=>$v){
                    $id=material_save(0,['title'=>$v[0],'body'=>'Biography','summary'=>'Biography','material_date'=>'2026-12-19','status'=>$v[1]],null,1);
                    $p->prepare("INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)")->execute([$id,$personType]);
                    $p->prepare("INSERT INTO cms_material_references(source_id,field_id,target_id,position) VALUES(?,?,?,?)")->execute([$source,$authors,$id,$i]);
                    if($i===0){$p->prepare("INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)")->execute([$id,$orcid,'0000-0002-1825-0097']);}}
                    echo json_encode([$personType,$articleType,$orcid,$authors]);"""
                    person_type, article_type, orcid_field, author_field = json.loads(php("-r", geo_fixture, env=env, cwd=site))
                    status, geo_page, _ = request(f"/admin/geo.php?type={person_type}&kind=Person")
                    check(status == 200 and "Семантические типы" in geo_page, "GEO admin page")
                    geo_csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', geo_page)[1]
                    def geo_save(t, kind, **mapping):
                        form = {"csrf":geo_csrf, "action":"mapping", "type":kind, **mapping}
                        return request(f"/admin/geo.php?type={t}&kind={kind}", urllib.parse.urlencode(form), "application/x-www-form-urlencoded")
                    check(geo_save(person_type,"Person",csrf="bad")[0]==403,"GEO CSRF rejected")
                    check(geo_save(person_type,"Person",**{"map[identifier]":f"f_{orcid_field}"})[0]==303,"Person mappings saved")
                    check(geo_save(article_type,"Article",**{"map[author]":f"f_{author_field}","map[datePublished]":"s_material_date"})[0]==303,"Article mappings saved")
                    status, html, _ = request("/seo-published")
                    data = json.loads(re.search(r'<script type="application/ld\+json">(.*?)</script>',html,re.S)[1])
                    check(status==200 and len(data["author"])==2 and data["author"][0]["name"]=="GEO Author A" and data["author"][0]["identifier"]["value"]=="0000-0002-1825-0097","public typed coauthors and ORCID")
                    check("GEO Private Author" not in html and 'name="twitter:card"' in html,"draft author omitted and Twitter meta emitted")
                    php("-r",f"require 'core/bootstrap.php';database()->exec('UPDATE cms_content_fields SET public_flag=0 WHERE id={orcid_field}');",env=env,cwd=site)
                    html=request("/seo-published")[1]
                    check("0000-0002-1825-0097" not in html,"private profile field is omitted")
                    check(request("/admin/geo.php?type="+str(article_type))[0]==200,"GEO diagnostics render")
                    # Restore public metadata and clear fixture mappings for subsequent legacy assertions.
                    php("-r",f"require 'core/bootstrap.php';database()->exec(\"DELETE FROM cms_settings WHERE name IN ('geo_type_{person_type}','geo_type_{article_type}')\");",env=env,cwd=site)
                    check(request("/seo-draft")[0] == 404 and request("/seo-review")[0] == 404, "unpublished pages not public")
                    check('noindex' in request("/search.php?q=SEO")[1] and 'rel="canonical"' not in request("/search.php?q=SEO")[1], "search results noindex")
                    check('noindex' in request("/catalog.php?letter=latin")[1], "filtered catalog noindex")
                    check(request("/catalog.php?page=99999")[0] == 404, "empty pagination 404")
                    status, xml, _ = request("/index.php?seo=sitemap")
                    ns = {"s":"http://www.sitemaps.org/schemas/sitemap/0.9"}
                    locs = [x.text for x in ET.fromstring(xml).findall("s:url/s:loc", ns)]
                    check(status == 200 and "http://example.test/seo-published" in locs and "http://example.test/" in locs and len(locs)==len(set(locs)) and all("seo-draft" not in x and "seo-review" not in x and "search.php" not in x for x in locs), "sitemap contains only canonical public entries without duplicate homepage")
                    check("Sitemap: http://example.test/index.php?seo=sitemap" in request("/index.php?seo=robots")[1], "robots sitemap reference")
                    check(save_seo(noindex="1")[0] == 303 and "noindex" in request("/")[1], "site-wide noindex")
                    check(not ET.fromstring(request("/index.php?seo=sitemap")[1]).findall("s:url",ns), "noindex site has empty sitemap")
                    check(save_seo(url_mode="system")[0] == 303, "system URL mode")
                    status, page, _ = request("/material.php?id="+published_id)
                    check(status==200 and 'href="http://example.test/material.php?id='+published_id+'"' in page, "no-rewrite canonical system URL")
                    check(save_seo()[0]==303, "return to pretty URLs")
                    php("-r", "require 'core/bootstrap.php';theme_setting_set(database(),'maintenance','1');", env=env, cwd=site)
                    check(request("/index.php?seo=sitemap")[0]==503 and request("/index.php?seo=robots")[0]==503, "maintenance returns temporary 503")
                    php("-r", "require 'core/bootstrap.php';theme_setting_set(database(),'maintenance','0');", env=env, cwd=site)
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
                    check(request(field_path)[0] == 403, "member cannot manage field presentation")
                    check(request(f"/admin/type-blocks.php?id={tid}")[0] == 403, "member cannot manage contextual blocks")
                    check(request("/admin/field-structure.php", urllib.parse.urlencode(dict(field_settings_stage="preview")), "application/x-www-form-urlencoded")[0] == 403, "member cannot change field settings")
                    check(request("/admin/seo.php")[0] == 403, "member cannot access SEO settings")
                    check(request("/admin/geo.php")[0] == 403, "member cannot access GEO settings")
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

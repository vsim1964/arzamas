#!/usr/bin/env python3
"""Real database recovery tests. Use only a disposable MariaDB/MySQL server."""
import hashlib
import http.client
import re
import socket
import time
import urllib.parse
import io
import os
from pathlib import Path
import secrets
import subprocess
import tarfile
import tempfile

ROOT = Path(__file__).resolve().parents[1]


def run():
    if not os.getenv("ARZ_TEST_DB_PORT") or not os.getenv("ARZ_TEST_DB_USER"):
        raise SystemExit("Set disposable ARZ_TEST_DB_PORT and ARZ_TEST_DB_USER")
    env = os.environ.copy()
    env["ARZ_TEST_DB_NAME"] = "arz_recovery_" + secrets.token_hex(6)
    env["ARZ_TEST_RESTORE_NAME"] = env["ARZ_TEST_DB_NAME"] + "_restore"
    settings = """['host'=>'127.0.0.1','port'=>(int)getenv('ARZ_TEST_DB_PORT'),
    'name'=>getenv('ARZ_TEST_DB_NAME'),'user'=>getenv('ARZ_TEST_DB_USER'),
    'password'=>getenv('ARZ_TEST_DB_PASSWORD')?:'']"""
    with tempfile.TemporaryDirectory(prefix="arz-recovery-") as tmp:
        tmp = Path(tmp)
        site, target, repo = (tmp / p for p in ("site", "restore", "repo"))
        archive = subprocess.check_output(["git", "archive", "HEAD"], cwd=ROOT)
        for folder in (site, target, repo):
            folder.mkdir()
            with tarfile.open(fileobj=io.BytesIO(archive)) as z:
                z.extractall(folder, filter="data")
        def git(*args):
            return subprocess.check_output(["git", "-C", str(repo), *args], text=True).strip()
        def commit():
            git("add", "-A")
            git("-c", "user.name=Test", "-c", "user.email=test@example.invalid", "commit", "-qm", "test fixture")
            return git("rev-parse", "HEAD")
        def php(code, cwd=site, expected=0, args=()):
            p = subprocess.run(["php", "-r", code, *map(str, args)], cwd=cwd, env=env, text=True, capture_output=True)
            assert p.returncode == expected, (p.returncode, p.stdout, p.stderr)
            return p.stdout.strip()
        def check(x, label):
            assert x, label
            print("PASS:", label, flush=True)
        git("init", "-q")
        old = commit()
        boot = repo / "core/bootstrap.php"
        source_version = re.search(r"const CMS_VERSION = '([0-9.]+)';", boot.read_text())[1]
        major, minor, patch = map(int, source_version.split("."))
        next_version = f"{major}.{minor}.{patch+1}"
        boot.write_text(boot.read_text().replace(f"'{source_version}'", f"'{next_version}'").replace("CMS_SCHEMA_VERSION = 22", "CMS_SCHEMA_VERSION = 23"))
        migration = repo / "database/upgrade/023.json"
        migration.parent.mkdir()
        migration.write_text('[{"op":"add_column","table":"cms_materials","column":"fixture_note","type":"TEXT"},{"op":"add_column","table":"cms_settings","column":"fixture_tag","type":"INT"}]')
        new = commit()
        package = tmp / "next.zip"
        subprocess.run(["php", str(ROOT / "tools/build-update.php"), old, new, str(package)], cwd=repo, check=True)
        digest = hashlib.sha256(package.read_bytes()).hexdigest()
        init = "require 'core/bootstrap.php';require 'core/installer.php';install_cms(" + settings + ",'Recovery fixture','testadmin','Test-only-password-2026');"
        setup = "require 'core/bootstrap.php';require 'modules/site/update-package.php';require 'modules/site/core-installer.php';"
        state = """require 'core/bootstrap.php';$p=database();$r=$p->query("SELECT name,value FROM cms_settings ORDER BY name")->fetchAll();echo hash('sha256',json_encode($r)).':'.schema_version($p).':'.(int)$p->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND COLUMN_NAME IN ('fixture_note','fixture_tag')")->fetchColumn();"""
        install = setup + """core_update_install(CMS_ROOT,$argv[1],$argv[2],CMS_VERSION,schema_version(database()),$callback,database(),fn()=>backup_create());"""
        marker = site / "site/config/.core-update-pending"
        args = (package, digest)
        try:
            php(init)
            php("require 'core/bootstrap.php';theme_setting_set(database(),'maintenance','0');")
            image = "a" * 32 + ".png"
            php("""require 'core/bootstrap.php';$name=$argv[1];$im=imagecreatetruecolor(4,4);imagepng($im,CMS_ROOT.'/site/uploads/'.$name);$id=material_save(0,['title'=>'Recovery test','body'=>'Original text','material_date'=>'2026-12-19','status'=>'published'],$name,1);""", args=(image,))
            original_image = (site/"site/uploads"/image).read_bytes()
            original = php(state)
            check(original.endswith(":22:0"), "source schema 22")
            php(setup + """try{core_update_install(CMS_ROOT,$argv[1],$argv[2],CMS_VERSION,22,null,database(),fn()=>throw new RuntimeException('backup unavailable'));exit(9);}catch(RuntimeException $e){if($e->getMessage()!=='backup unavailable')throw $e;}""", args=args)
            check(php(state) == original and not marker.exists(), "backup error leaves database and core intact")
            callback = "$callback=function($p){if(str_starts_with($p,'database/23/'))throw new RuntimeException('test rollback');};"
            php(setup + callback + """try{core_update_install(CMS_ROOT,$argv[1],$argv[2],CMS_VERSION,22,$callback,database(),fn()=>backup_create());exit(9);}catch(RuntimeException $e){if($e->getMessage()!=='test rollback')throw $e;}""", args=args)
            check(php(state) == original and not marker.exists() and f"'{source_version}'" in (site/"core/bootstrap.php").read_text(), "DDL and files reverted after exception")
            php(callback.replace("throw new RuntimeException('test rollback')", "exit(137)") + install, expected=137, args=args)
            check(marker.exists() and php(state).endswith(":22:1"), "abrupt process exit after first DDL leaves recovery marker")
            subprocess.run(["php", "tools/recover-core-update.php"], cwd=site, env=env, check=True)
            check(php(state) == original and not marker.exists() and f"'{source_version}'" in (site/"core/bootstrap.php").read_text(), "CLI restores interrupted DDL and files")
            backups = sorted((site/"site/config").glob("cms-backup-before-*.json"))
            check(len(backups) == 2, "automatic backups retained after both failures")
            php("require 'core/database.php';connect_database("+settings+",false)->exec('CREATE DATABASE `'.getenv('ARZ_TEST_RESTORE_NAME').'` CHARACTER SET utf8mb4');")
            (site/"site/uploads"/image).unlink()
            subprocess.run(["php", "tools/restore.php", str(backups[-1]), env["ARZ_TEST_RESTORE_NAME"], str(target)], cwd=site, env=env, check=True)
            check(php(state, cwd=target) == original, "automatic snapshot restored to independent database")
            check((target/"site/uploads"/image).read_bytes() == original_image and php("require 'core/bootstrap.php';echo database()->query(\"SELECT body FROM cms_materials WHERE title='Recovery test'\")->fetchColumn();", cwd=target) == "Original text", "restore material and image even when original image missing")
            (site/"site/uploads"/image).write_bytes(original_image)
            # Exercise the actual new web installer, not only its CLI functions.
            router = tmp/"router.php"
            router.write_text("""<?php $_SERVER['REMOTE_ADDR']='203.0.113.9';unset($_SERVER['HTTPS']);$p=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);if(!in_array($p,['/admin/login.php','/admin/core-update.php'],true)){http_response_code(404);exit;}$_SERVER['SCRIPT_NAME']=$p;require getcwd().$p;""")
            with socket.socket() as sock:
                sock.bind(("127.0.0.1",0));port=sock.getsockname()[1]
            sessions=tmp/"sessions";sessions.mkdir()
            server=subprocess.Popen(["php","-d",f"session.save_path={sessions}","-S",f"127.0.0.1:{port}",str(router)],cwd=site,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
            cookie=""
            def request(path, body=None, content_type=None):
                nonlocal cookie
                headers={"Cookie":cookie}
                if content_type: headers["Content-Type"]=content_type
                conn=http.client.HTTPConnection("127.0.0.1",port,timeout=20)
                try:
                    conn.request("GET" if body is None else "POST",path,body,headers)
                    response=conn.getresponse()
                    for key,value in response.getheaders():
                        if key.lower()=="set-cookie": cookie=value.split(";",1)[0]
                    return response.status,response.read().decode()
                finally:
                    conn.close()
            try:
                for _ in range(50):
                    try:
                        status, page=request("/admin/login.php")
                        break
                    except OSError: time.sleep(.1)
                assert status==200 and 'name="csrf"' in page,(status,page[:400])
                token=re.search(r'name="csrf" value="([a-f0-9]+)"',page)[1]
                status,_=request("/admin/login.php",urllib.parse.urlencode(dict(csrf=token,username="testadmin",password="Test-only-password-2026")),"application/x-www-form-urlencoded")
                check(status==303,"remote HTTP login for next update")
                status,page=request("/admin/core-update.php")
                token=re.search(r'name="csrf" value="([a-f0-9]+)"',page)[1]
                def upload(action):
                    boundary="arz-"+secrets.token_hex(12)
                    form=dict(csrf=token,action=action,backup="1",current_password="Test-only-password-2026",sha256=digest)
                    body=b"".join(f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in form.items())
                    body+=f'--{boundary}\r\nContent-Disposition: form-data; name="package"; filename="update.zip"\r\nContent-Type: application/zip\r\n\r\n'.encode()+package.read_bytes()+f'\r\n--{boundary}--\r\n'.encode()
                    return request("/admin/core-update.php",body,"multipart/form-data; boundary="+boundary)
                check("План совместим" in upload("inspect")[1],"new web preflight accepts additive plan")
                check(upload("install")[0]==303,"new web installer migrates over HTTP")
                check(f"cms-backup-before-{source_version}" in request("/admin/core-update.php")[1],"web updater reports automatic backup")
            finally:
                server.terminate();server.wait(timeout=5)
            check(php(state).endswith(":23:2") and not marker.exists() and f"'{next_version}'" in (site/"core/bootstrap.php").read_text(), "successful additive schema upgrade")
        finally:
            php("require 'core/database.php';$p=connect_database("+settings+",false);foreach(['ARZ_TEST_DB_NAME','ARZ_TEST_RESTORE_NAME'] as $k)$p->exec('DROP DATABASE IF EXISTS `'.getenv($k).'`');")


if __name__ == "__main__":
    run()

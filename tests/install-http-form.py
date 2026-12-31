#!/usr/bin/env python3
"""Execute the actual installer entry point in isolated CLI requests.

No web socket, real credentials, or database required; verify the form and
server-side guard paths up to (but not including) database connection.
"""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile

ROOT=Path(__file__).resolve().parents[1]
def check(ok, label):
    if not ok: raise AssertionError(label)
    print("PASS:",label)

with tempfile.TemporaryDirectory(prefix="arz-install-form-") as tmp:
    root=Path(tmp)/"cms"
    shutil.copytree(ROOT,root,ignore=shutil.ignore_patterns(".git","__pycache__"))
    cfg=root/"site/config"
    assert not (cfg/"local.php").exists()
    sessions=Path(tmp)/"sessions"
    sessions.mkdir()
    cookie=""
    def request(post=None, *, https=False, local=False, spoof=False):
        global cookie
        server={"REMOTE_ADDR":"127.0.0.1" if local else "203.0.113.10",
                "SERVER_ADDR":"127.0.0.1" if local else "192.0.2.1",
                "HTTP_HOST":"localhost" if local else "cms.example",
                "SERVER_NAME":"localhost" if local else "cms.example",
                "SCRIPT_NAME":"/install/index.php","REQUEST_URI":"/install/",
                "REQUEST_METHOD":"POST" if post is not None else "GET"}
        if https: server["HTTPS"]="on"
        if spoof: server["HTTP_X_FORWARDED_PROTO"]="https"
        payload={"server":server,"post":post or {},"sid":cookie}
        code=r'''
$in=json_decode(getenv('ARZ_TEST_REQUEST'),true,512,JSON_THROW_ON_ERROR);
$_SERVER=$in['server'];$_POST=$in['post'];$_GET=[];$_COOKIE=[];
if($in['sid']!==''){$_COOKIE['cms_'.substr(hash('sha256','/'),0,16)]=$in['sid'];}
register_shutdown_function(static function(){fwrite(STDERR,'STATUS='.(http_response_code()?:200).';SID='.session_id().PHP_EOL);});
require 'install/index.php';
'''
        r=subprocess.run(["php","-d",f"session.save_path={sessions}","-r",code],
                         cwd=root,env=dict(os.environ,ARZ_TEST_REQUEST=json.dumps(payload)),
                         text=True,capture_output=True,check=True)
        m=re.search(r"STATUS=(\d+);SID=([^\r\n]*)",r.stderr)
        assert m, r.stderr
        if m[2]: cookie=m[2]
        return int(m[1]),r.stdout

    status,body=request()
    check(status==200 and 'name="http_confirm"' in body and "Соединение HTTP не защищено" in body,
          "remote HTTP actually renders installer and consent")
    csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1]
    form=dict(csrf=csrf,host="127.0.0.1",port="3306",name="fixture",user="root",
              db_password="fixture-password",site="Fixture",admin="fixture",
              admin_password="fixture-password",confirm_password="fixture-password")
    check(request(dict(form,csrf="invalid",http_confirm="1"))[0]==403,"HTTP does not bypass CSRF")
    status,body=request(form)
    check(status==200 and "Подтвердите, что понимаете риск" in body,"server rejects missing consent")
    status,body=request(dict(form,http_confirm="1"))
    check(status==200 and "Для хостинга нужен отдельный пользователь базы с паролем" in body,
          "consent allows progress but remote root still rejected")
    check("Для хостинга нужен отдельный пользователь базы с паролем" in
          request(dict(form,http_confirm="1",user="fixture",db_password=""))[1],"empty DB password still rejected")
    check("Подтвердите, что понимаете риск" in request(form,spoof=True)[1],"spoofed TLS cannot bypass consent")
    check('name="http_confirm"' not in request(https=True)[1],"actual HTTPS does not ask for HTTP consent")
    check('name="http_confirm"' not in request(local=True)[1],"direct XAMPP has no new confirmation")
    key="a"*64
    keypath=cfg/"install.key"
    keypath.write_text("")
    check(request()[0]==403,"malformed provisioned key blocks HTTP")
    keypath.write_text(key)
    status,body=request()
    check(status==200 and 'name="install_key"' in body and 'name="http_confirm"' in body and key not in body,
          "HTTP key and warning both rendered; key not exposed")
    check(request(dict(form,http_confirm="1",install_key="b"*64))[0]==403,"incorrect key rejected")
    check("Подтвердите, что понимаете риск" in request(dict(form,install_key=key))[1],"valid key does not replace HTTP consent")
    check("Для хостинга нужен отдельный пользователь базы с паролем" in
          request(dict(form,http_confirm="1",install_key=key))[1],"valid HTTP consent and key reach hosted validation")
    check(keypath.read_text()==key and not (cfg/"local.php").exists(),"failed attempts preserve key and do not install")
    (cfg/"local.php").write_text("<?php return [];")
    check(request()[0]==303,"installed site does not reopen installer")

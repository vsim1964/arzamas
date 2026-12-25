#!/usr/bin/env python3
"""HTTP installation regression with an isolated disposable MariaDB server."""
import hashlib
import http.client
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import subprocess
import tempfile
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
env = os.environ.copy()
if not env.get('ARZ_TEST_DB_PORT') or not env.get('ARZ_TEST_DB_USER'):
    raise SystemExit('Set disposable ARZ_TEST_DB_PORT, ARZ_TEST_DB_USER and ARZ_TEST_DB_PASSWORD')
use_key = env.get('ARZ_TEST_INSTALL_KEY') == '1'
suffix = secrets.token_hex(6)
env.update(TEST_NAME='arz_install_'+suffix, TEST_USER='arz_'+suffix, TEST_PASS=secrets.token_hex(24))
def sql(code):
    return subprocess.check_output(['php','-r', '''
        $pdo=new PDO('mysql:host=127.0.0.1;port='.getenv('ARZ_TEST_DB_PORT').';charset=utf8mb4',
        getenv('ARZ_TEST_DB_USER'),getenv('ARZ_TEST_DB_PASSWORD')?:'', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        $name=getenv('TEST_NAME');$user=getenv('TEST_USER');$pw=getenv('TEST_PASS');
        '''+code],env=env,text=True)
def check(ok, label):
    if not ok: raise AssertionError(label)
    print('PASS:', label, flush=True)

with tempfile.TemporaryDirectory(prefix='arz-host-install-') as d:
    tmp=Path(d)
    site=tmp/'site'
    shutil.copytree(ROOT,site,ignore=shutil.ignore_patterns('.git','__pycache__'))
    key=secrets.token_hex(32)
    keypath=site/'site/config/install.key'
    config=site/'site/config/local.php'
    router=tmp/'router.php'
    # Test-only transport metadata, never from request headers.
    router.write_text("""<?php
        $_SERVER['REMOTE_ADDR']='203.0.113.10'; $_SERVER['SERVER_ADDR']='192.0.2.1';
        $_SERVER['SERVER_NAME']='cms.example'; $_SERVER['HTTPS']='on';
        $p=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
        $p=match($p){'/'=>'/index.php','/install/'=>'/install/index.php',default=>$p};
        if(!in_array($p,['/index.php','/install/index.php','/admin/login.php'],true)){http_response_code(404);exit;}
        $_SERVER['SCRIPT_NAME']=$p; require getcwd().$p;
    """)
    sessions=tmp/'sessions'; sessions.mkdir()
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0)); port=sock.getsockname()[1]
    sql('''$pdo->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4");
        $pdo->exec("CREATE USER '$user'@'%' IDENTIFIED BY ".$pdo->quote($pw));
        $pdo->exec("GRANT ALL ON `$name`.* TO '$user'@'%'");''')
    try:
        with (tmp/'php.log').open('w+') as log:
            proc=subprocess.Popen(['php','-d',f'session.save_path={sessions}','-S',f'127.0.0.1:{port}',str(router)],cwd=site,env=env,stdout=log,stderr=log)
            try:
                cookie=''
                def request(path, form=None):
                    global cookie
                    headers={'Cookie': cookie} if cookie else {}
                    if form is not None: headers['Content-Type']='application/x-www-form-urlencoded'
                    conn=http.client.HTTPConnection('127.0.0.1',port,timeout=20)
                    try:
                        conn.request('POST' if form is not None else 'GET',path,urllib.parse.urlencode(form) if form is not None else None,headers)
                        res=conn.getresponse()
                        if res.getheader('Set-Cookie'): cookie=res.getheader('Set-Cookie').split(';',1)[0]
                        return res.status,res.read().decode(),res.getheader('Location')
                    finally: conn.close()
                for _ in range(60):
                    try: status,body,location=request('/');break
                    except OSError: time.sleep(.1)
                else: raise AssertionError('PHP did not start')
                check(status==303 and location=='/install/','clean homepage opens installer')
                status,body,_=request('/install/')
                check(status==200 and 'name="install_key"' not in body,'ordinary HTTPS installer opens without key')
                if use_key:
                    keypath.write_text('')
                    check(request('/install/')[0]==403,'malformed optional key blocks installation')
                    keypath.write_text(key+'\n')
                    status,body,_=request('/install/')
                    check(status==200 and 'name="install_key"' in body and key not in body,'key form available without disclosing secret')
                csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1]
                form=dict(csrf=csrf,host='127.0.0.1',port=env['ARZ_TEST_DB_PORT'],name=env['TEST_NAME'],user=env['TEST_USER'],db_password=env['TEST_PASS'],site='Install test',admin='testadmin',admin_password='Test-only-password-2026',confirm_password='Test-only-password-2026')
                check(request('/install/',dict(form,csrf='invalid'))[0]==403,'CSRF rejected')
                if use_key:
                    check(request('/install/',form)[0]==403 and not config.exists(),'missing key rejected')
                    check(request('/install/',dict(form,install_key='0'*64))[0]==403 and not config.exists(),'wrong key rejected')
                    form['install_key']=key
                check(request('/install/',dict(form,user='root'))[0]==200 and not config.exists(),'hosting rejects root database user')
                check(request('/install/',dict(form,db_password=''))[0]==200 and not config.exists(),'hosting rejects blank database password')
                status,body,_=request('/install/',dict(form,db_password='incorrect'))
                check(status==200 and not config.exists() and keypath.exists()==use_key,'failed connection preserves key state and config absent')
                status,body,location=request('/install/',form)
                check(status==303 and location=='/admin/login.php' and config.is_file() and not keypath.exists(),'remote install and consume key if configured')
                check(request('/')[0]==200,'installed homepage')
                digest=hashlib.sha256(config.read_bytes()).hexdigest()
                check(request('/install/',form)[0]==303 and hashlib.sha256(config.read_bytes()).hexdigest()==digest,'repeat installation blocked')
                backup=config.read_bytes()
                config.write_text("<?php return ['database'=>['host'=>'127.0.0.1','port'=>1,'name'=>'invalid','user'=>'fake','password'=>'secret-fixture']];")
                status,body,_=request('/')
                check(status==503 and 'Сайт временно недоступен' in body and 'secret-fixture' not in body,'503 rendered without database or secrets')
                config.write_bytes(backup)
            except BaseException:
                log.seek(0); print(log.read()[-4000:]); raise
            finally:
                proc.terminate(); proc.wait(timeout=10)
    finally:
        sql('''$pdo->exec("DROP DATABASE IF EXISTS `$name`");$pdo->exec("DROP USER IF EXISTS '$user'@'%'");''')

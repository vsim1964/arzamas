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
use_http = env.get('ARZ_TEST_INSTALL_HTTP') == '1'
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
        if(!in_array($p,['/index.php','/install/index.php','/admin/login.php','/admin/analytics.php','/admin/material-edit.php','/admin/material-preview.php','/admin/longread-preview.php','/material.php'],true)){http_response_code(404);exit;}
        $_SERVER['SCRIPT_NAME']=$p; require getcwd().$p;
    """)
    if use_http:
        router.write_text(router.read_text().replace("$_SERVER['HTTPS']='on';", "unset($_SERVER['HTTPS']);"))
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
                last_headers={}
                def request(path, form=None, host="cms.example"):
                    global cookie,last_headers
                    headers={'Cookie': cookie} if cookie else {}
                    headers['Host']=host
                    if form is not None: headers['Content-Type']='application/x-www-form-urlencoded'
                    conn=http.client.HTTPConnection('127.0.0.1',port,timeout=20)
                    try:
                        conn.request('POST' if form is not None else 'GET',path,urllib.parse.urlencode(form) if form is not None else None,headers)
                        res=conn.getresponse()
                        last_headers=dict(res.getheaders())
                        if res.getheader('Set-Cookie'): cookie=res.getheader('Set-Cookie').split(';',1)[0]
                        return res.status,res.read().decode(),res.getheader('Location')
                    finally: conn.close()
                for _ in range(60):
                    try: status,body,location=request('/');break
                    except OSError: time.sleep(.1)
                else: raise AssertionError('PHP did not start')
                check(status==303 and location=='/install/','clean homepage opens installer')
                status,body,_=request('/install/')
                check(status==200 and 'name="install_key"' not in body,'ordinary remote installer opens without key')
                check(('name="http_confirm"' in body)==use_http,'HTTP consent only on HTTP')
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
                if use_http:
                    refused=request('/install/',form)
                    check(refused[0]==200 and 'Подтвердите, что понимаете риск' in refused[1] and not config.exists(),'remote HTTP requires consent server-side')
                    form['http_confirm']='1'
                check(request('/install/',dict(form,user='root'))[0]==200 and not config.exists(),'hosting rejects root database user')
                check(request('/install/',dict(form,db_password=''))[0]==200 and not config.exists(),'hosting rejects blank database password')
                status,body,_=request('/install/',dict(form,db_password='incorrect'))
                check(status==200 and not config.exists() and keypath.exists()==use_key,'failed connection preserves key state and config absent')
                status,body,location=request('/install/',form)
                check(status==303 and location=='/admin/login.php' and config.is_file() and not keypath.exists(),'remote install and consume key if configured')
                status,body,_=request('/')
                check(status==200 and 'data-layout-appearance="unified"' in body and 'cms-composition-surface' in body,'installed homepage unified by default')
                digest=hashlib.sha256(config.read_bytes()).hexdigest()
                check(request('/install/',form)[0]==303 and hashlib.sha256(config.read_bytes()).hexdigest()==digest,'repeat installation blocked')
                if use_http:
                    # Dedicated HTTP-install run ends after real DB installation and repeat guard.
                    raise SystemExit(0)
                # End-to-end: the real admin form, preview, storage and publication routes.
                status,body,_=request('/admin/login.php')
                csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1]
                check(request('/admin/login.php',dict(csrf=csrf,username='testadmin',password='Test-only-password-2026'))[0]==303,'administrator login for longread')
                status,body,_=request('/admin/analytics.php')
                check(status==200 and 'analytics.js' not in body,'analytics settings accessible without tracker')
                csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1]
                analytics=dict(csrf=csrf,analytics_host='cms.example',analytics_ga_id='G-TEST12345',analytics_ga_enabled='1',analytics_ym_id='12345678',analytics_ym_enabled='1')
                check(request('/admin/analytics.php',dict(analytics,csrf='invalid'))[0]==403,'analytics CSRF protected')
                check(request('/admin/analytics.php',dict(analytics,analytics_ga_id='invalid'))[0]==200,'invalid analytics ID rejected')
                check(request('/admin/analytics.php',analytics)[0]==303,'save both analytics counters')
                status,body,_=request('/')
                check(status==200 and body.count('analytics.js')==1 and 'data-ga="G-TEST12345"' in body and 'data-ym="12345678"' in body,'public counters injected once')
                check('https://www.googletagmanager.com' in last_headers['Content-Security-Policy'] and 'https://mc.yandex.ru' in last_headers['Content-Security-Policy'],'public CSP permits enabled counters')
                check('analytics.js' not in request('/',host='localhost')[1],'local host excluded')
                check('analytics.js' not in request('/admin/analytics.php')[1] and 'googletagmanager' not in last_headers['Content-Security-Policy'],'admin excluded, original CSP')
                check(request('/admin/analytics.php',dict(analytics,analytics_ga_enabled='0'))[0]==303,'disable Google independently')
                check('data-ga=' not in request('/')[1],'disabled Google not emitted')
                check(request('/admin/analytics.php',analytics)[0]==303,'re-enable Google')
                type_id=sql("""echo $pdo->query("SELECT id FROM `$name`.cms_content_types WHERE machine_name='page'")->fetchColumn();""").strip()
                status,body,_=request('/admin/material-edit.php?type='+type_id)
                check(status==200 and 'Импорт HTML-лонгрида' in body and '7S Longread' in body,'longread import in real editor')
                csrf=re.search(r'name="csrf" value="([a-f0-9]+)"',body)[1]
                check(re.search(r'<option value="published"\s+selected',body) is not None and 'Создать черновик' in body and 'Отправить на редактуру' in body,'new publisher defaults to publication and has three choices')
                revision=re.search(r'name="field_revision" value="([a-f0-9]+)"',body)[1]
                # Put the newly seeded contextual TOC block in the active layout.
                sql('''$id=$pdo->query("SELECT id FROM `$name`.cms_blocks WHERE kind='material_toc'")->fetchColumn();
                    $layout=json_decode($pdo->query("SELECT value FROM `$name`.cms_settings WHERE name='layout_material_active'")->fetchColumn(),true);
                    $layout['items'][]=['block_id'=>(int)$id,'region'=>'right','weight'=>30,'enabled'=>true,'show_title'=>true];
                    $pdo->prepare("UPDATE `$name`.cms_settings SET value=? WHERE name='layout_material_active'")->execute([json_encode($layout)]);''')
                for publication_status in ['published','review','draft']:
                    test_title='Creation '+publication_status
                    create=dict(csrf=csrf,title=test_title,body='',summary='',status=publication_status,material_date='2026-12-29',rich_mode='1',rich_html='<h2>Первый раздел</h2><h3>Детали</h3><h2>Второй раздел</h2>',field_revision=revision,form_complete='1')
                    check(request('/admin/material-edit.php?type='+type_id,create)[0]==303,'create directly with status '+publication_status)
                    mid=sql('echo $pdo->query("SELECT id FROM `$name`.cms_materials WHERE title=\''+test_title+'\' AND status=\''+publication_status+'\'")->fetchColumn();').strip()
                    check(mid.isdigit(),'new status saved in database: '+publication_status)
                    resp,article,_=request('/material.php?id='+mid+'&related_page=1')
                    check(resp==(200 if publication_status=='published' else 404),'public visibility for '+publication_status)
                    if publication_status=='published':
                        links=re.findall(r'href="#(cms-toc-[^"]+)"',article)
                        check('data-block-kind="material_toc"' in article and len(links)==3 and all(article.count('id="'+a+'"')==1 for a in links),'contextual outline links target public headings')
                version=re.search(r'name="longread_version" value="([a-f0-9]+)"',body)[1]
                source='<!doctype html><html><style>p{color:red}</style><p>LONGREAD-VISIBLE</p><script>let marker="LONGREAD-JS-ONLY";</script></html>'
                preview=dict(csrf=csrf,mode='embedded',source=source)
                check(request('/admin/longread-preview.php',dict(preview,csrf='invalid'))[0]==403,'preview requires valid CSRF')
                status,body,_=request('/admin/longread-preview.php',preview)
                check(status==200 and body==source and last_headers['Content-Security-Policy'].startswith('sandbox allow-scripts;'),'authenticated unsaved source is sandboxed')
                data=dict(csrf=csrf,title='Longread test',body='INTRO',summary='',status='draft',material_date='2026-12-28',rich_mode='1',rich_html='<p>INTRO</p>',field_revision=revision,form_complete='1',longread_form='1',longread_version=version,longread_mode='embedded',longread_source=source)
                check(request('/admin/material-edit.php?type='+type_id,data)[0]==303,'save longread with ordinary article')
                mid=sql("""echo $pdo->query("SELECT id FROM `$name`.cms_materials WHERE title='Longread test'")->fetchColumn();""").strip()
                frame='/material.php?id='+mid+'&longread_frame=1'
                edit='/admin/material-edit.php?id='+mid
                draft='/admin/material-preview.php?id='+mid+'&longread_frame=1'
                check(request(frame)[0]==404,'draft source unavailable at public frame URL even for admin')
                check(request(draft)[1]==source,'authorized draft preview uses exact source')
                status,body,_=request(edit)
                version=re.search(r'name="longread_version" value="([a-f0-9]+)"',body)[1]
                data.update(longread_version=version,status='review')
                check(request(edit,data)[0]==303,'send longread to review')
                check(request(edit,dict(data,status='published'))[0]==303,'publish longread')
                status,body,_=request('/material.php?id='+mid+'&related_page=1')
                check(status==200 and 'sandbox="allow-scripts"' in body and 'INTRO' in body and 'LONGREAD-JS-ONLY' not in body,'embedded parent has intro and isolated frame')
                check('data-layout-appearance="unified"' in body and 'cms-composition-surface' in body,'embedded longread inside unified material layout')
                status,body,_=request(frame)
                check('analytics.js' not in body and 'googletagmanager' not in last_headers['Content-Security-Policy'],'iframe excluded from analytics')
                check(status==200 and body==source and last_headers['X-Frame-Options']=='SAMEORIGIN' and last_headers['X-Robots-Tag']=='noindex, nofollow','public raw frame headers and source')
                status,body,_=request('/material.php?id='+mid+'&longread_full=1')
                check(body.count('analytics.js')==1,'full-screen public longread counted once')
                check(status==200 and 'class="longread-full"' in body and 'cms-composition-surface' not in body and '<p>INTRO</p>' not in body and 'LONGREAD-JS-ONLY' not in body,'full-page wrapper without source in parent')
                data.update(status='published',longread_mode='standalone')
                check(request(edit,data)[0]==303,'change to standalone mode')
                check('class="longread-full"' in request('/material.php?id='+mid+'&related_page=1')[1],'standalone normal public URL')
                check(request(edit,data)[0]==200,'stale longread edit refused')
                status,body,_=request(edit)
                data.update(longread_version=re.search(r'name="longread_version" value="([a-f0-9]+)"',body)[1])
                check(request(edit,dict(data,longread_source=''))[0]==200 and request(frame)[1]==source,'empty source does not silently remove attachment')
                check(request(edit,dict(data,longread_remove='1'))[0]==303 and request(frame)[0]==404,'explicit removal with ordinary material preserved')
                check('INTRO' in request('/material.php?id='+mid+'&related_page=1')[1],'ordinary text remains after removing longread')
                cookie=''
                check(request('/admin/longread-preview.php',preview)[0]==403,'anonymous preview denied')
                check(request(draft)[0]==303,'anonymous draft source denied')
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

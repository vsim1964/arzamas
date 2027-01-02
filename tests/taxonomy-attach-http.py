#!/usr/bin/env python3
"""Regression: real import, row attachment, editor and optional actual ZIP update.
Use only a disposable MariaDB server. Creates and drops a random database."""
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
import tarfile
import tempfile
import time
import urllib.parse

ROOT = Path(__file__).resolve().parents[1]
PASSWORD = 'Test-only-password-2026'
BASE = os.environ.get('ARZ_TEST_BASE')
PACKAGE = os.environ.get('ARZ_TEST_PACKAGE')
TEST_JSON = {'format':'arzamas-taxonomy','version':1,'vocabularies':[
    {'name':'Тематический указатель','slug':'historical_sociology_topics','terms':[
        {'name':'Социальная теория','weight':10,'children':[{'name':'Социальные сети','weight':10}]}]},
    {'name':'Дополнительный словарь','slug':'other_topics','terms':[{'name':'Тестовый термин'}]}]}

def check(ok, label):
    if not ok: raise AssertionError(label)
    print('PASS:', label, flush=True)

def run():
    if not os.environ.get('ARZ_TEST_DB_PORT') or not os.environ.get('ARZ_TEST_DB_USER'):
        raise SystemExit('Set disposable ARZ_TEST_DB_PORT and ARZ_TEST_DB_USER')
    env = dict(os.environ, DB_NAME='arz_tax_attach_'+secrets.token_hex(8))
    db = """['host'=>'127.0.0.1','port'=>(int)getenv('ARZ_TEST_DB_PORT'),
    'name'=>getenv('DB_NAME'),'user'=>getenv('ARZ_TEST_DB_USER'),'password'=>getenv('ARZ_TEST_DB_PASSWORD')?:'']"""
    with tempfile.TemporaryDirectory(prefix='arz-taxonomy-attach-') as folder:
        temp=Path(folder); site=temp/'site';site.mkdir()
        archive=subprocess.check_output(['git','archive',BASE or 'HEAD'],cwd=ROOT)
        with tarfile.open(fileobj=io.BytesIO(archive)) as f:f.extractall(site,filter='data')
        def php(code, cwd=site):
            return subprocess.check_output(['php','-r',code],env=env,cwd=cwd,text=True).strip()
        def query(code):
            return php("require 'core/bootstrap.php';$p=database();"+code)
        router=temp/'router.php'
        router.write_text("""<?php
        $_SERVER['REMOTE_ADDR']='203.0.113.10'; $_SERVER['SERVER_ADDR']='192.0.2.1';
        $_SERVER['SERVER_NAME']='cms.example'; $_SERVER['HTTPS']='on';
        $p=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
        if(!preg_match('~^/admin/[a-z-]+\\.php$~D',$p)&&$p!=='/material.php'){http_response_code(404);exit;}
        $_SERVER['SCRIPT_NAME']=$p; require getcwd().$p;
        """)
        sessions=temp/'sessions';sessions.mkdir()
        try:
            php("require 'core/bootstrap.php';require 'core/installer.php';install_cms("+db+",'Test site','testadmin','"+PASSWORD+"');")
            check((site/'site/config/local.php').exists(), 'empty database installation succeeds')
            # Only a fresh material type: starts with no attached dictionaries.
            tid=query("""$p->exec("INSERT INTO cms_content_types(machine_name,label,description) VALUES('concept','Понятие','')");echo $p->lastInsertId();""")
            config=(site/'site/config/local.php').read_bytes()
            with socket.socket() as s:s.bind(('127.0.0.1',0));port=s.getsockname()[1]
            with (temp/'php.log').open('w+') as log:
                server=subprocess.Popen(['php','-d',f'session.save_path={sessions}','-S',f'127.0.0.1:{port}',str(router)],cwd=site,env=env,stdout=log,stderr=log)
                cookie=''
                def request(path, fields=None, file=None):
                    nonlocal cookie
                    headers={'Host':'cms.example','Cookie':cookie}
                    data=None
                    if file:
                        key,name,mime,raw=file;boundary='arz-'+secrets.token_hex(12)
                        parts=[f'--{boundary}\r\nContent-Disposition: form-data; name="{k}"\r\n\r\n{v}\r\n'.encode() for k,v in fields.items()]
                        parts += [f'--{boundary}\r\nContent-Disposition: form-data; name="{key}"; filename="{name}"\r\nContent-Type: {mime}\r\n\r\n'.encode(),raw,f'\r\n--{boundary}--\r\n'.encode()]
                        data=b''.join(parts);headers['Content-Type']='multipart/form-data; boundary='+boundary
                    elif fields is not None:
                        data=urllib.parse.urlencode(fields,doseq=True);headers['Content-Type']='application/x-www-form-urlencoded'
                    conn=http.client.HTTPConnection('127.0.0.1',port,timeout=30)
                    try:
                        conn.request('POST' if data is not None else 'GET',path,data,headers)
                        res=conn.getresponse()
                        if res.getheader('Set-Cookie'):cookie=res.getheader('Set-Cookie').split(';',1)[0]
                        return res.status,res.read().decode(),res.getheader('Location')
                    finally:conn.close()
                def hidden(page,key):
                    return re.search(r'name="'+re.escape(key)+r'" value="([^"]+)"',page)[1]
                try:
                    for _ in range(60):
                        try: status,page,_=request('/admin/login.php');break
                        except OSError:time.sleep(.1)
                    else:raise AssertionError('PHP server not ready')
                    check(status==200 and request('/admin/login.php',dict(csrf=hidden(page,'csrf'),username='testadmin',password=PASSWORD))[0]==303,'admin login')
                    path='/admin/type-taxonomy.php?id='+tid
                    status,page,_=request('/admin/taxonomy-import.php')
                    csrf=hidden(page,'csrf')
                    status,page,_=request('/admin/taxonomy-import.php',dict(csrf=csrf,action='preview'),('taxonomy_json','topics.json','application/json',json.dumps(TEST_JSON,ensure_ascii=False).encode()))
                    check(status==200 and 'Будет создано словарей: 2; терминов: 3' in page,'real imported JSON preview')
                    status,page,_=request('/admin/taxonomy-import.php',dict(csrf=csrf,action='apply',token=hidden(page,'token')))
                    check(status==200 and 'Создано словарей: 2; терминов: 3' in page,'real imported dictionaries and nested terms')
                    vid=query("""echo $p->query("SELECT id FROM cms_vocabularies WHERE machine_name='historical_sociology_topics'")->fetchColumn();""")
                    other=query("""echo $p->query("SELECT id FROM cms_vocabularies WHERE machine_name='other_topics'")->fetchColumn();""")
                    term=query("""echo $p->query("SELECT id FROM cms_terms WHERE label='Социальные сети'")->fetchColumn();""")
                    count=lambda: int(query('echo $p->query("SELECT COUNT(*) FROM cms_type_vocabularies WHERE type_id='+tid+' AND vocabulary_id='+vid+'")->fetchColumn();'))
                    check(count()==0,'import does not attach to a type')
                    status,page,_=request(path);csrf=hidden(page,'csrf')
                    form=dict(csrf=csrf,action='preview',operation='attach',vocab=vid)
                    if BASE:
                        source_version=re.search(r"const CMS_VERSION = '([^']+)';",(site/'core/bootstrap.php').read_text())[1]
                        if source_version in ('3.5.20','3.5.21'):
                            status,page,_=request(path,form)
                            check(status==200 and count()==0 and 'id="binding-preview"' in page,'reproduce old row button: preview only, no DB connection')
                            check('data-taxonomy-vocab="'+vid+'"' not in request('/admin/material-edit.php?type='+tid)[1],'old editor lacks dictionary')
                        if not PACKAGE:raise AssertionError('Set ARZ_TEST_PACKAGE for update test')
                        package=Path(PACKAGE).read_bytes()
                        snapshot="echo hash('sha256',json_encode([$p->query('SELECT * FROM cms_vocabularies ORDER BY id')->fetchAll(),$p->query('SELECT * FROM cms_terms ORDER BY id')->fetchAll(),$p->query('SELECT * FROM cms_type_vocabularies')->fetchAll()]));"
                        before=query(snapshot)
                        status,page,_=request('/admin/core-update.php')
                        status,page,loc=request('/admin/core-update.php',dict(csrf=hidden(page,'csrf'),action='install',backup='1',current_password=PASSWORD,sha256=hashlib.sha256(package).hexdigest()),('package','update.zip','application/zip',package))
                        check(status==303,'install actual update ZIP: '+str(status)+' '+page[:300])
                        target_version=re.search(r"const CMS_VERSION = '([^']+)';",(ROOT/'core/bootstrap.php').read_text())[1]
                        check('Ядро успешно обновлено до версии '+target_version in request(loc)[1],'updated to '+target_version)
                        check(query(snapshot)==before and (site/'site/config/local.php').read_bytes()==config,'imported dictionaries, terms, links and config preserved by update')
                        status,page,_=request(path);csrf=hidden(page,'csrf');form['csrf']=csrf
                    check(request(path,dict(form,csrf='wrong'))[0]==403 and count()==0,'invalid CSRF cannot attach')
                    status,page,loc=request(path,form)
                    check(status==303 and count()==1,'one click creates exactly one binding')
                    status,page,_=request(loc)
                    check(status==200 and 'Словарь «Тематический указатель» подключён.' in page and 'value="detach_keep"' in page,'clear success and Disconnect button')
                    check(request(path,form)[0]==303 and count()==1,'repeat attachment is idempotent')
                    edit='/admin/material-edit.php?type='+tid
                    status,page,_=request(edit)
                    check(status==200 and 'data-taxonomy-vocab="'+vid+'"' in page and 'Социальные сети' in page,'editor contains imported dictionary and child term')
                    check('<details class="taxonomy-editor-vocabulary">' in page and 'class="taxonomy-editor-branch"' in page,'hierarchy collapsed in actual editor')
                    create=dict(csrf=hidden(page,'csrf'),title='Проверка рубрики',body='Текст теста',summary='',status='draft',material_date='2026-12-31',form_complete='1',taxonomy_editor='1',taxonomy_revision=hidden(page,'taxonomy_revision'),field_revision=hidden(page,'field_revision'),**{'terms[]':term})
                    status,page,loc=request(edit,create)
                    check(status==303,'save real material with selected taxonomy')
                    mid=query("""echo $p->query("SELECT id FROM cms_materials WHERE title='Проверка рубрики'")->fetchColumn();""")
                    check(query('echo $p->query("SELECT term_id FROM cms_material_terms WHERE material_id='+mid+'")->fetchColumn();')==term,'classification persisted to DB')
                    status,page,_=request('/admin/material-edit.php?id='+mid)
                    check(re.search(r'name="terms\[\]" value="'+term+r'"\s+checked',page) is not None,'existing material shows saved term selected')
                    create.update(csrf=hidden(page,'csrf'),taxonomy_revision=hidden(page,'taxonomy_revision'),field_revision=hidden(page,'field_revision'),body='Изменённый текст')
                    check(request('/admin/material-edit.php?id='+mid,create)[0]==303,'edit text while taxonomy branch stays closed')
                    check(query('echo $p->query("SELECT term_id FROM cms_material_terms WHERE material_id='+mid+'")->fetchColumn();')==term,'saved term survives ordinary text edit')

                    # Keep bulk confirmation and destructive safeguards.
                    status,page,_=request(path,dict(csrf=csrf,action='preview',operation='attach',form_complete='1',**{'vocabs[]':other}))
                    check(status==200 and 'Операция ещё не выполнена' in page and query('echo $p->query("SELECT COUNT(*) FROM cms_type_vocabularies WHERE type_id='+tid+' AND vocabulary_id='+other+'")->fetchColumn();')=='0','bulk attach previews without mutation')
                    check(request(path,dict(csrf=csrf,action='apply',operation='attach',form_complete='1',token=hidden(page,'token'),**{'vocabs[]':other}))[0]==200,'bulk confirmation succeeds')
                    status,page,_=request(path,dict(csrf=csrf,action='preview',operation='detach_clear',vocab=vid))
                    check('confirm_delete' in page and count()==1,'destructive operation still previews')
                    check(request(path,dict(csrf=csrf,action='apply',operation='detach_clear',form_complete='1',token=hidden(page,'token'),**{'vocabs[]':vid}))[0]==200 and count()==1,'destructive operation without confirmation rejected')
                    check(query('echo $p->query("SELECT term_id FROM cms_material_terms WHERE material_id='+mid+'")->fetchColumn();')==term,'existing classification preserved')
                    check(request(path,dict(csrf=csrf,action='editor_visibility',taxonomy_editor='0'))[0]==303,'hide taxonomy independently')
                    check('data-taxonomy-vocab="'+vid+'"' not in request(edit)[1] and count()==1,'hidden editor keeps binding')
                    check(request(path,dict(csrf=csrf,action='editor_visibility',taxonomy_editor='1'))[0]==303 and 'data-taxonomy-vocab="'+vid+'"' in request(edit)[1],'show taxonomy restores editor')
                    # Exercise free tagging through the actual administrative form after update.
                    vocabpath='/admin/vocabulary-edit.php?id='+other
                    status,page,_=request(vocabpath)
                    if 'name="free_enabled"' in page:
                        status,page,_=request(vocabpath,dict(csrf=hidden(page,'csrf'),label='Дополнительный словарь',machine_name='other_topics',description='',free_enabled='1',free_autocomplete='1',free_multiple='1'))
                        check(status==303,'enable free tagging for an existing flat vocabulary')
                        status,page,_=request(edit)
                        field='free_tags['+other+']'
                        check(status==200 and 'name="'+field+'"' in page and 'data-free-entry' in page,'actual material editor contains free-tag controls')
                        def tagform(page,title,names):
                            return dict(csrf=hidden(page,'csrf'),title=title,body='Текст теста',summary='',status='draft',material_date='2026-12-31',form_complete='1',taxonomy_editor='1',taxonomy_revision=hidden(page,'taxonomy_revision'),field_revision=hidden(page,'field_revision'),free_revision=hidden(page,'free_revision'),**{field:names})
                        check(request(edit,tagform(page,'','Не сохранять'))[0]==200,'invalid material does not save tags')
                        check(query("echo $p->query(\"SELECT COUNT(*) FROM cms_terms WHERE label='Не сохранять'\")->fetchColumn();")=='0','invalid material leaves vocabulary unchanged')
                        status,page,_=request(edit)
                        check(request(edit,tagform(page,'Свободные теги','Новый тег, НОВЫЙ ТЕГ, Тестовый термин'))[0]==303,'save new article with free names')
                        check(query("echo $p->query(\"SELECT COUNT(*) FROM cms_terms WHERE label='Новый тег'\")->fetchColumn();")=='1','new tag saved exactly once')
                        mid2=query("echo $p->query(\"SELECT id FROM cms_materials WHERE title='Свободные теги'\")->fetchColumn();")
                        check(query('echo $p->query("SELECT COUNT(*) FROM cms_material_terms WHERE material_id='+mid2+'")->fetchColumn();')=='2','both existing and new tags assigned to the article')
                        status,page,_=request('/admin/material-edit.php?id='+mid2)
                        check('Новый тег' in page and 'data-free-existing' in page,'saved tag available on reopen')
                        status,page,_=request(edit)
                        check(request(edit,tagform(page,'Следующая статья','новый тег'))[0]==303,'reuse tag in next article')
                        check(query("echo $p->query(\"SELECT COUNT(*) FROM cms_terms WHERE label='Новый тег'\")->fetchColumn();")=='1','next article does not duplicate tag')

                except BaseException:
                    log.seek(0);print(log.read()[-5000:]);raise
                finally:
                    server.terminate();server.wait(timeout=10)
        finally:
            php('$db='+db+';$p=new PDO("mysql:host=".$db["host"].";port=".$db["port"],$db["user"],$db["password"]);$p->exec("DROP DATABASE IF EXISTS `".$db["name"]."`");')
if __name__=='__main__':run()

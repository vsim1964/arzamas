#!/usr/bin/env python3
"""Exercise real admin controllers over HTTP with a disposable SQLite
fixture. Authentication/theme are stubbed; controllers, forms, helpers and JS
are production files; authentication/theme are test stubs. No live site or credentials are used."""
import json
import os
from pathlib import Path
import shutil
import socket
import sqlite3
import subprocess
import tempfile
import time

from urllib.request import build_opener, HTTPCookieProcessor
from urllib.parse import urlencode
from http.cookiejar import CookieJar
from lxml import html

ROOT = Path(__file__).resolve().parents[1]

BOOTSTRAP = r'''<?php
declare(strict_types=1);
define('CMS_ROOT', getenv('ARZ_FIXTURE_ROOT'));
define('CMS_VERSION','3.5.26');
foreach(['core/http.php','core/bulk.php','modules/materials/model.php','modules/types/model.php',
    'modules/types/field-registry.php','modules/types/field-structure.php','modules/types/view.php',
    'modules/taxonomy/model.php','modules/views/model.php','modules/references/model.php',
    'modules/site/pages.php','modules/site/page-presentations.php','modules/blocks/regions.php',
    'modules/blocks/model.php','modules/blocks/layout.php'] as $file){require_once CMS_ROOT.'/'.$file;}
class FixturePDO extends PDO {
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false {
        $sql=preg_replace('/ FOR UPDATE$/','',$sql);
        return $fetchMode===null?parent::query($sql):parent::query($sql,$fetchMode,...$args);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false {
        return parent::prepare(preg_replace('/ FOR UPDATE$/','',$sql),$options);
    }
}
function database():PDO {
    static $p;if(!$p){
        $p=new FixturePDO('sqlite:'.getenv('ARZ_FIXTURE_DB'),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
        $p->sqliteCreateFunction('CONCAT',static fn(...$v)=>implode('',$v));
    }return $p;
}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function theme_setting_set(PDO $p,string $key,string $value):void{$p->prepare('INSERT INTO cms_settings VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value')->execute([$key,$value]);}
function require_installation():void{}
function materials_ready():bool{return true;}
function require_admin():array{start_session();return current_user();}
function require_permission(string $p):array{start_session();return current_user();}
function current_user():array{return ['id'=>1,'role'=>'administrator'];}
function has_permission($u,$p):bool{return true;}
function is_superadmin($u):bool{return true;}
function page_start(string $title,bool $admin=false):void{echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>'.e($title).'</title><body>';}
function page_end():void{echo '</body></html>';}
function unavailable(Throwable $e):never{http_response_code(500);echo '<pre>'.e((string)$e).'</pre>';exit;}
function not_found():never{http_response_code(404);exit('not found');}
'''

SCHEMA = """
CREATE TABLE cms_settings(name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY AUTOINCREMENT,machine_name TEXT UNIQUE,label TEXT,description TEXT);
INSERT INTO cms_content_types VALUES(1,'concept','Понятие','');
CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY AUTOINCREMENT,type_id INTEGER,machine_name TEXT,label TEXT,field_type TEXT,required_flag INTEGER,public_flag INTEGER,weight INTEGER,options_json TEXT,help_text TEXT,UNIQUE(type_id,machine_name));
INSERT INTO cms_content_fields VALUES(10,1,'note','Примечание','text',0,1,10,'[]',''),(11,1,'caption','Подпись','text',0,1,20,'[]',''),(12,1,'private','Личное','text',0,0,30,'[]',''),(13,1,'empty','Пустое поле','text',0,1,40,'[]','');
CREATE TABLE cms_material_type_map(material_id INTEGER,type_id INTEGER);
INSERT INTO cms_material_type_map VALUES(1,1);
CREATE TABLE cms_field_values(material_id INTEGER,field_id INTEGER,field_value TEXT);
INSERT INTO cms_field_values VALUES(1,10,'Сохранённое значение'),(1,11,'Подпись к статье');
CREATE TABLE cms_material_references(source_id INTEGER,field_id INTEGER,target_id INTEGER,position INTEGER);
CREATE TABLE cms_reference_fields(field_id INTEGER,target_type_id INTEGER,multiple_flag INTEGER);
CREATE TABLE cms_vocabularies(id INTEGER,machine_name TEXT,label TEXT);
CREATE TABLE cms_views(id INTEGER PRIMARY KEY,label TEXT,config_json TEXT);
CREATE TABLE cms_blocks(id INTEGER PRIMARY KEY,label TEXT,kind TEXT,body TEXT,view_id INTEGER,vocabulary_id INTEGER,item_limit INTEGER,enabled INTEGER,show_title INTEGER);
CREATE TABLE cms_block_placements(id INTEGER PRIMARY KEY,block_id INTEGER,region TEXT,weight INTEGER,enabled INTEGER,show_title INTEGER,page_scope TEXT,page_key TEXT,material_type_id INTEGER);
"""

def check(ok,label):
    assert ok,label
    print('PASS:',label,flush=True)

with tempfile.TemporaryDirectory(prefix='arz-field-workflow-') as tmp:
    site=Path(tmp)
    (site/'admin').mkdir()
    (site/'core').mkdir()
    for name in ['layout','type-edit','type-fields','field-library','field-edit','field-delete','common-field']:
        shutil.copyfile(ROOT/'admin'/f'{name}.php',site/'admin'/f'{name}.php')
    (site/'core'/'bootstrap.php').write_text(BOOTSTRAP)
    shutil.copytree(ROOT/'assets',site/'assets')
    db=site/'fixture.sqlite'
    conn=sqlite3.connect(db)
    conn.executescript(SCHEMA)
    a='a'*32;b='b'*32
    base={'machine_name':'caption','label':'Подпись','field_type':'text','options':[],'help_text':'','target_type':None,'multiple':False,'required':False,'public':True,'weight':20,'display_position':'after','group_included':True,'auto_attach':True}
    conn.executemany('INSERT INTO cms_settings VALUES(?,?)',[('common_field_'+a,json.dumps(base,ensure_ascii=False)),('field_shared_11',a),('common_field_'+b,json.dumps(dict(base,machine_name='author',label='Автор',auto_attach=False),ensure_ascii=False))])
    conn.commit()
    with socket.socket() as s:
        s.bind(('127.0.0.1',0));port=s.getsockname()[1]
    env=dict(os.environ,ARZ_FIXTURE_ROOT=str(ROOT),ARZ_FIXTURE_DB=str(db))
    with (site/'http.log').open('w+') as log:
        server=subprocess.Popen(['php','-d',f'session.save_path={site}','-S',f'127.0.0.1:{port}','-t',str(site)],env=env,stdout=log,stderr=log)
        try:
            opener=build_opener(HTTPCookieProcessor(CookieJar()))
            url=f'http://127.0.0.1:{port}/admin/'
            path='layout.php?scope=material&level=type&id=1'
            def get(path,data=None):
                with opener.open(url+path,data=urlencode(data,doseq=True).encode() if data is not None else None,timeout=10) as r:
                    return html.fromstring(r.read())
            for _ in range(50):
                try: page=get(path);break
                except OSError: time.sleep(.1)
            else: raise AssertionError('PHP fixture did not start')
            def submit(path,page,changes=None,action=None,form_id=None):
                form=page.xpath(f'//form[@id="{form_id}"]')[0] if form_id else page.forms[0]
                values=form.form_values()
                changes=changes or {}
                data=[(k,v) for k,v in values if k not in changes]
                data.extend((k,v) for k,v in changes.items() if v is not None)
                if action is not None: data.append(('action',action))
                return get(path,data)
            def scalar(sql,args=()):
                return conn.execute(sql,args).fetchone()[0]
            def cards(p):return p.xpath('//div[contains(concat(" ",normalize-space(@class)," ")," layout-field-element ")]')
            def has_option(p,k):return bool(p.xpath('//select[@id="add_field"]//option[@value=$k]',k=k))
            def layout_post(p,changes=None,action='save'):return submit(path,p,changes,action,'layout-editor')
            check(len(cards(page))==0 and has_option(page,'f_10') and not has_option(page,'f_12'),'fresh constructor has no unwanted tiles; public field in selector, private field absent')
            page=layout_post(page,{'add_field':'f_10','add_field_region':'right'},'add_field')
            check(len(cards(page))==1 and scalar('SELECT COUNT(*) FROM cms_blocks')==0 and scalar("SELECT COUNT(*) FROM cms_settings WHERE name LIKE 'field_elements_%'")==0,'add places exactly one field in draft without creating a library block')
            page=layout_post(page)
            check(len(cards(page))==1 and cards(page)[0].get('data-field-element')=='f_10','save/reopen selected field')
            page=layout_post(page,{'field_elements[f_10][remove]':'1'})
            check(len(cards(page))==0 and has_option(page,'f_10') and scalar('SELECT field_value FROM cms_field_values WHERE field_id=10')=='Сохранённое значение','remove placement returns to selector and preserves content')
            page=layout_post(page,{'add_field':'f_10'},'add_field');page=layout_post(page)
            page=layout_post(page,{'field_elements[f_10][remove]':'1','add_field':'f_13'},'add_field');page=layout_post(page)
            check(len(cards(page))==1 and cards(page)[0].get('data-field-element')=='f_13','remove and add followed by save keeps sparse selection')
            page=get('type-edit.php')
            check(bool(page.xpath('//input[@value=$a and @checked]',a=a)),'auto-attach common field preselected on new type form')
            page=submit('type-edit.php',page,{'label':'Персоналия','machine_name':'person','common_fields[]':[a,b]})
            typeid=scalar("SELECT id FROM cms_content_types WHERE machine_name='person'")
            check(scalar('SELECT COUNT(*) FROM cms_content_fields WHERE type_id=?',(typeid,))==2,'new type attaches selected existing common fields')
            page=get('field-library.php?type=1')
            page=submit('field-library.php?type=1',page,{'common_fields[]':[b]})
            check(scalar("SELECT COUNT(*) FROM cms_content_fields WHERE type_id=1 AND machine_name='author'")==1,'library mass attach on existing type')
            page=get('field-edit.php?type=1&id=10')
            page=submit('field-edit.php?type=1&id=10',page,{'field_type':'textarea'})
            check(scalar('SELECT field_type FROM cms_content_fields WHERE id=10')=='textarea' and scalar('SELECT field_value FROM cms_field_values WHERE field_id=10')=='Сохранённое значение','real field form changes short to long without losing data')
            conn.execute("UPDATE cms_field_values SET field_value=? WHERE field_id=10",('line 1\nline 2',));conn.commit()
            page=get('field-edit.php?type=1&id=10')
            page=submit('field-edit.php?type=1&id=10',page,{'field_type':'text'})
            check('несовместим' in page.text_content() and scalar('SELECT field_type FROM cms_content_fields WHERE id=10')=='textarea','real form rejects incompatible reverse conversion')
            page=get('common-field.php?key='+a)
            page=submit('common-field.php?key='+a,page,{'field_type':'textarea'},'save')
            check(scalar("SELECT COUNT(*) FROM cms_content_fields WHERE machine_name='caption' AND field_type='textarea'")==2,'real common-field form converts both attachments')
            page=get('field-edit.php?type=1&id=13')
            check(bool(page.xpath('//a[contains(@href,"field-delete.php") and contains(@href,"id=13")]')),'delete link visible directly on edit form')
            page=get('field-delete.php?type=1&id=13')
            page=submit('field-delete.php?type=1&id=13',page)
            check(scalar('SELECT COUNT(*) FROM cms_content_fields WHERE id=13')==0 and 'f_13' not in scalar("SELECT COALESCE((SELECT value FROM cms_settings WHERE name='field_elements_layout_material_type_1_active'),'{}')"),'delete field from edit form cleans individual layout settings')
        except Exception:
            log.flush();log.seek(0);print(log.read()[-6000:])
            raise
        finally:
            server.terminate();server.wait(timeout=10)
            conn.close()

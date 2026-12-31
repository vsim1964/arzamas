#!/usr/bin/env python3
"""Exercise real admin controllers over HTTP with a disposable SQLite
fixture. Authentication/theme are stubbed; controllers, forms, helpers and JS
are production files; authentication/theme are test stubs. No live site or credentials are used."""
import json
import os
from pathlib import Path
import shutil
import socket
import sys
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
define('CMS_VERSION','3.5.28');
foreach(['core/http.php','core/bulk.php','modules/materials/model.php','modules/types/model.php',
    'modules/types/field-registry.php','modules/types/field-structure.php','modules/types/view.php',
    'modules/taxonomy/model.php','modules/taxonomy/view.php','modules/views/model.php','modules/references/model.php',
    'modules/site/pages.php','modules/site/page-presentations.php','modules/blocks/regions.php',
    'modules/blocks/model.php','modules/blocks/layout.php','modules/blocks/context.php','modules/blocks/view.php'] as $file){require_once CMS_ROOT.'/'.$file;}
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
function installed():bool{return true;}
function theme_template(string $slot):string{return CMS_ROOT.'/themes/base/templates/'.$slot.'.php';}
function theme_render_option(string $name,bool $default=false):bool{return $default;}
function render_article_body(array $row):void{echo '<p>'.e($row['body']).'</p>';}
function material_sidebar_image(int $id):?string{return null;}
function render_reverse_references(array $rows,int $id,int $page):void{}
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
CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title TEXT,body TEXT,summary TEXT,status TEXT,material_date TEXT,image_name TEXT);
INSERT INTO cms_materials VALUES(1,'Элита','Текст статьи','','published','2026-12-31','');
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
    for name in ['field-sets','layout','type-edit','type-fields','field-library','field-edit','field-delete','common-field','type-presentation']:
        shutil.copyfile(ROOT/'admin'/f'{name}.php',site/'admin'/f'{name}.php')
    (site/'core'/'bootstrap.php').write_text(BOOTSTRAP)
    (site/'admin'/'fixture-public.php').write_text(r'''<?php
require __DIR__.'/../core/bootstrap.php';
$row=database()->query('SELECT * FROM cms_materials WHERE id=1')->fetch();
$type=content_type(1);$fields=public_field_values(1);$terms=[['id'=>1,'vocabulary_id'=>1,'vocabulary_label'=>'Тематический указатель','label'=>'Власть']];$related=[];$relatedPage=1;
$source=compact('row','type','fields','terms','related')+['kind'=>'material'];
$context=['scope'=>'material','key'=>'1','page_id'=>1,'type_id'=>1,'source'=>$source,'layout_mode'=>'native'];
$settings=site_settings();$library=block_library_list();
$candidate=layout_candidates('material',layout_chain('material',1,1),$settings,$library)[0]??null;
$blocks=$candidate?layout_candidate_rows($candidate,$library)['rows']:[];
$context['layout_mode']=$candidate['layout']['mode']??'native';
$context['layout_direct_fields']=$candidate['layout']['direct_fields']??false;
$context['material_field_overrides']=layout_field_context_config($settings,$context);
$rendered=[];$claimed=[];$parts=[];
$regions=prepare_public_regions($context,$blocks,$rendered,$parts,$claimed);
$GLOBALS['cms_page_layout']=['layout_mode'=>$context['layout_mode'],'regions'=>$regions,'rendered_kinds'=>$rendered,'region_parts'=>$parts,'material_explicit_field_ids'=>$claimed,'context'=>$context];
echo '<html><meta charset="utf-8"><body>';
foreach($regions as $code=>$value){if(region_registry()[$code]['placement']==='outer'){echo '<section data-test-region="'.e($code).'">'.$value.'</section>';}}
if($context['layout_mode']==='native'){require CMS_ROOT.'/themes/base/templates/material.php';}
echo '</body></html>';
''')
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
            # Reproduce the reported case through the actual edit form, then inspect
            # the actual public native template and constructor against the same DB.
            edit=get('field-edit.php?type=1&id=10')
            submit('field-edit.php?type=1&id=10',edit,{'display_position':'sidebar'})
            edit=get('field-edit.php?type=1&id=11')
            submit('field-edit.php?type=1&id=11',edit,{'display_position':'sidebar'})
            page=get(path)
            public=get('fixture-public.php')
            def in_region(p,k,region):
                return bool(p.xpath('//section[contains(@class,$region)]//div[@data-field-element=$k]',region='layout-editor-'+region,k=k))
            def occurrences(p,value):return p.text_content().count(value)
            def sidebar(p,value):return any(value in x.text_content() for x in p.xpath('//aside[contains(@class,"material-region-sidebar")]'))
            if '--sets' in sys.argv:
                conn.execute("INSERT INTO cms_content_types VALUES(2,'person','Персоналия','')")
                conn.commit()
                create='field-sets.php?new=1'
                form=get(create)
                changes={'label':'Справка','attach[1]':'on','attach[2]':'on','promote[10]':'on',f'member[{a}]':'on',f'member[{b}]':'on'}
                result=submit(create,form,changes,'save')
                check('Изменения сохранены' in result.text_content(),'create set and promote typed field')
                key=scalar("SELECT name FROM cms_settings WHERE name GLOB 'field_set_*'")[10:]
                group='g_'+key
                edit='field-sets.php?key='+key
                check(scalar("SELECT count(*) FROM cms_content_fields WHERE type_id=2")==3,'attach three fields to second type')
                check(in_region(get(path),group,'material_sidebar'),'automatic set tile')
                public=get('fixture-public.php')
                check(sidebar(public,'Справка') and sidebar(public,'Сохранённое значение') and occurrences(public,'Подпись к статье')==1,'native group and deduplication')
                check('Автор' not in public.text_content(),'empty field absent')
                layout_post(get(path),{f'field_elements[{group}][mode]':'custom',f'field_elements[{group}][region]':'material_body'})
                public=get('fixture-public.php')
                check(not sidebar(public,'Справка') and occurrences(public,'Справка')==1,'move set to body')
                submit(edit,get(edit),{f'omit[2][{b}]':'on',f'order[1][{a}]':'-10'},'save')
                check(scalar("SELECT count(*) FROM cms_settings WHERE name GLOB 'field_disabled_*'")==1,'type exception')
                public=get('fixture-public.php').text_content()
                check(public.index('Подпись к статье')<public.index('Сохранённое значение'),'type order')
                submit(edit,get(edit),{'reset[2]':'on'},'save')
                check(scalar("SELECT count(*) FROM cms_settings WHERE name GLOB 'field_disabled_*'")==0,'restore inheritance')
                layout_post(layout_post(get(path),{'add_field':'c_'+a,'add_field_region':'material_sidebar'},'add_field'))
                public=get('fixture-public.php')
                check(sidebar(public,'Подпись к статье') and occurrences(public,'Подпись к статье')==1,'independent placement wins')
                submit(edit,get(edit),{'confirm':'1'},'delete')
                check(scalar('SELECT count(*) FROM cms_field_values')==2 and scalar("SELECT count(*) FROM cms_settings WHERE name GLOB 'field_set_*'")==0,'delete preserves values')
                sys.exit(0)
            check(sidebar(public,'Сохранённое значение') and sidebar(public,'Подпись к статье') and occurrences(public,'Сохранённое значение')==1,'public material shows both assigned fields in right sidebar once')
            if '--baseline' in sys.argv:
                check(not cards(page),'BASELINE BUG: right sidebar populated on public page but absent in layout')
                sys.exit(0)
            check(len(cards(page))==2 and in_region(page,'f_10','material_sidebar') and in_region(page,'c_'+a,'material_sidebar') and has_option(page,'f_13'),'both actual sidebar placements appear automatically; unassigned field stays in palette')
            # Real heading form and native / explicit classification output.
            def classification(p):return p.xpath('//section[contains(@class,"material-classification")]')
            def headings(p):return [h.text_content() for h in p.xpath('//section[contains(@class,"material-classification")]/h2')]
            check(headings(public)==['Классификация'] and len(classification(public))==1,'legacy native classification heading unchanged')
            check(len(public.xpath('//aside[contains(@class,"material-region-sidebar")]/div[@class="material-sidebar-item"]'))==2,'actual automatic sidebar rows wrapped separately')
            page=layout_post(page,{'classification_heading[mode]':'custom','classification_heading[show_title]':'0','classification_heading[title]':'Рубрики'})
            public=get('fixture-public.php')
            check(not headings(public) and len(classification(public))==1 and 'Власть' in classification(public)[0].text_content(),'hide heading via real form; taxonomy remains')
            check(scalar("SELECT COUNT(*) FROM cms_settings WHERE name LIKE 'layout_material_%_active'")==0,'heading-only save does not pin block layout')
            page=layout_post(page,{'classification_heading[show_title]':'1','classification_heading[title]':'Рубрики <тест>'})
            check(headings(get('fixture-public.php'))==['Рубрики <тест>'],'renamed title saved and safely escaped')
            page_path=path.replace('level=type','level=page')
            ppage=get(page_path)
            check(ppage.xpath('//input[@name="classification_heading[title]"]/@value')==['Рубрики <тест>'],'page editor inherits type heading')
            submit(page_path,ppage,{'classification_heading[mode]':'custom','classification_heading[show_title]':'0'},'save','layout-editor')
            check(not headings(get('fixture-public.php')),'page override hides inherited heading')
            submit(page_path,get(page_path),{'classification_heading[mode]':'inherit'},'save','layout-editor')
            check(headings(get('fixture-public.php'))==['Рубрики <тест>'],'page inherit restores type heading')
            conn.execute("INSERT INTO cms_blocks VALUES(99,'Старый заголовок','material_terms','',NULL,NULL,10,1,1)")
            item={'block_id':99,'region':'material_related','weight':10,'enabled':True,'show_title':True,'options':{}}
            conn.execute("INSERT INTO cms_settings VALUES('layout_material_type_1_active',?)",(json.dumps({'mode':'native','items':[item]}),))
            conn.commit()
            public=get('fixture-public.php')
            check(headings(public)==['Рубрики <тест>'] and len(classification(public))==1 and 'Старый заголовок' not in public.text_content(),'explicit block uses heading settings without repeating taxonomy or heading')
            page=layout_post(get(path),{'classification_heading[show_title]':'0'})
            public=get('fixture-public.php')
            check(not headings(public) and len(classification(public))==1 and 'Власть' in public.text_content(),'explicit classification block also hides heading')
            conn.execute("DELETE FROM cms_settings WHERE name='layout_material_type_1_active'")
            conn.execute("DELETE FROM cms_blocks WHERE id=99")
            conn.commit()
            page=layout_post(get(path),{'classification_heading[mode]':'inherit'})
            check(headings(get('fixture-public.php'))==['Классификация'],'inherit returns legacy default')
            page=layout_post(page)
            check(sidebar(get('fixture-public.php'),'Сохранённое значение') and scalar("SELECT COUNT(*) FROM cms_settings WHERE name LIKE 'field_elements_%'")==0,'unchanged save preserves original automatic display without creating override')
            page=layout_post(page,{'field_elements[f_10][mode]':'custom','field_elements[f_10][region]':'left'})
            public=get('fixture-public.php')
            check(in_region(page,'f_10','left') and occurrences(public,'Сохранённое значение')==1 and 'Сохранённое значение' in public.xpath('//section[@data-test-region="left"]')[0].text_content(),'move field in grid moves actual output once')
            edit=get('field-edit.php?type=1&id=10')
            check(edit.xpath('//select[@name="display_position"]/option[@selected]/@value')==['region:left'],'field editor reflects layout move')
            submit('field-edit.php?type=1&id=10',edit,{'display_position':'sidebar'})
            page=get(path);public=get('fixture-public.php')
            check(in_region(page,'f_10','material_sidebar') and sidebar(public,'Сохранённое значение') and occurrences(public,'Сохранённое значение')==1,'changing field editor position moves layout and public output')
            page=layout_post(page,{'field_elements[f_10][mode]':'custom','field_elements[f_10][weight]':'30'})
            public=get('fixture-public.php')
            check(public.text_content().index('Подпись к статье')<public.text_content().index('Сохранённое значение'),'automatic and individual fields obey the same sidebar weight')
            page=layout_post(page,{'field_elements[f_10][mode]':'custom','field_elements[f_10][weight]':'0'})
            public=get('fixture-public.php')
            check(public.text_content().index('Сохранённое значение')<public.text_content().index('Подпись к статье'),'individual weight moves field above automatic neighbor')
            page=layout_post(page,{'field_elements[f_10][remove]':'1','field_elements[c_'+a+'][remove]':'1'})
            public=get('fixture-public.php')
            check(not cards(page) and has_option(page,'f_10') and occurrences(public,'Сохранённое значение')==0 and occurrences(public,'Подпись к статье')==0 and scalar('SELECT COUNT(*) FROM cms_field_values')==2,'remove both placements hides public output but preserves stored values')
            edit=get('field-edit.php?type=1&id=10')
            check(edit.xpath('//select[@name="display_position"]/option[@selected]/@value')==['hidden'],'field editor reflects removal')
            page=layout_post(page,{'add_field':'f_10','add_field_region':'material_sidebar'},'add_field')
            page=layout_post(page,{'field_elements[f_10][options]':json.dumps({'style':{'color':'#123456'}})})
            public=get('fixture-public.php')
            check(sidebar(public,'Сохранённое значение') and occurrences(public,'Сохранённое значение')==1 and bool(public.xpath('//*[@data-field-element="f_10" and @data-block-style]')),'re-add restores value and individual styling with no duplicate')
            ppage=get(path.replace('level=type','level=page'))
            ppage=submit(path.replace('level=type','level=page'),ppage,{'field_elements[f_10][remove]':'1'},'save','layout-editor')
            check(occurrences(get('fixture-public.php'),'Сохранённое значение')==0 and in_region(get(path),'f_10','material_sidebar'),'page-level removal leaves type placement intact')
            conn.execute("DELETE FROM cms_settings WHERE name LIKE 'field_elements_layout_material_page_%'")
            conn.commit()
            group=get('type-presentation.php?id=1')
            submit('type-presentation.php?id=1',group,{'display_position':'region:right','weight':'10','public_flag':'1'},'field','field-display-10')
            check(in_region(get(path),'f_10','right') and occurrences(get('fixture-public.php'),'Сохранённое значение')==1,'group presentation changes the same placement')
            conn.execute("DELETE FROM cms_settings WHERE name LIKE 'field_elements_%'")
            conn.execute("INSERT OR REPLACE INTO cms_settings VALUES('layout_material_type_1_active',?)",(json.dumps({'mode':'blocks','items':[],'direct_fields':True}),))
            conn.commit()
            page=get(path);public=get('fixture-public.php')
            check(in_region(page,'f_10','right') and in_region(page,'c_'+a,'right') and 'Сохранённое значение' in public.xpath('//section[@data-test-region="right"]')[0].text_content() and occurrences(public,'Сохранённое значение')==1,'full-block mode projects automatic right sidebar into the actual outer region')
            conn.execute("DELETE FROM cms_settings WHERE name='layout_material_type_1_active'");conn.commit()
            # Reset the fixture to independently exercise the existing sparse workflow.
            conn.execute("DELETE FROM cms_settings WHERE name LIKE 'field_elements_%' OR name LIKE 'field_display_%'")
            conn.commit()
            page=get(path)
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
            new_layout=get(path.replace('id=1','id='+str(typeid)))
            check(len(cards(new_layout))==2 and in_region(new_layout,'c_'+a,'material_body') and in_region(new_layout,'c_'+b,'material_body'),'common fields attached on type creation appear in assigned regions automatically')
            newfield=get('field-edit.php?type='+str(typeid))
            submit('field-edit.php?type='+str(typeid),newfield,{'machine_name':'birthplace','label':'Место рождения','display_position':'sidebar'})
            fid=scalar("SELECT id FROM cms_content_fields WHERE type_id=? AND machine_name='birthplace'",(typeid,))
            check(in_region(get(path.replace('id=1','id='+str(typeid))),'f_'+str(fid),'material_sidebar'),'new typed field is automatically placed on creation without a block')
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

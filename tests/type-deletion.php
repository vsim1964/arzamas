<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../modules/types/model.php';
require_once __DIR__.'/../modules/types/field-registry.php';
require_once __DIR__.'/../modules/types/deletion.php';
require_once __DIR__.'/../modules/blocks/layout.php';
require_once __DIR__.'/../modules/blocks/regions.php';
require_once __DIR__.'/../modules/blocks/options.php';
require_once __DIR__.'/../modules/site/pages.php';
require_once __DIR__.'/../modules/views/model.php';
require_once __DIR__.'/../modules/users/permissions.php';
require_once __DIR__.'/../core/bulk.php';
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){throw new RuntimeException('SQLite driver required');}
class DeletionPDO extends PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $query=preg_replace('/ FOR UPDATE$/','',$query);
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
$pdo=new DeletionPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function theme_setting_set(PDO $pdo,string $name,string $value):void{$pdo->prepare('INSERT INTO cms_settings VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value')->execute([$name,$value]);}
function material_id(mixed $v):int{return is_scalar($v)&&ctype_digit((string)$v)?(int)$v:0;}
$pdo->exec("PRAGMA foreign_keys=ON;
CREATE TABLE cms_settings(name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,machine_name TEXT,label TEXT,description TEXT);
CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY,type_id INTEGER REFERENCES cms_content_types(id),machine_name TEXT,label TEXT,field_type TEXT,required_flag INTEGER,public_flag INTEGER,weight INTEGER,options_json TEXT,help_text TEXT);
CREATE TABLE cms_reference_fields(field_id INTEGER PRIMARY KEY REFERENCES cms_content_fields(id) ON DELETE CASCADE,target_type_id INTEGER REFERENCES cms_content_types(id),multiple_flag INTEGER);
CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title TEXT,status TEXT);
CREATE TABLE cms_material_type_map(material_id INTEGER PRIMARY KEY REFERENCES cms_materials(id) ON DELETE CASCADE,type_id INTEGER REFERENCES cms_content_types(id));
CREATE TABLE cms_field_values(material_id INTEGER REFERENCES cms_materials(id) ON DELETE CASCADE,field_id INTEGER REFERENCES cms_content_fields(id),field_value TEXT);
CREATE TABLE cms_material_references(source_id INTEGER REFERENCES cms_materials(id) ON DELETE CASCADE,field_id INTEGER REFERENCES cms_reference_fields(field_id),target_id INTEGER REFERENCES cms_materials(id));
CREATE TABLE cms_blocks(id INTEGER PRIMARY KEY,label TEXT,kind TEXT,body TEXT,material_type_id INTEGER REFERENCES cms_content_types(id));
CREATE TABLE cms_block_placements(id INTEGER PRIMARY KEY,block_id INTEGER REFERENCES cms_blocks(id) ON DELETE CASCADE,material_type_id INTEGER REFERENCES cms_content_types(id),page_scope TEXT,page_key TEXT);
CREATE TABLE cms_views(id INTEGER PRIMARY KEY,label TEXT,config_json TEXT);
CREATE TABLE cms_menu_items(id INTEGER PRIMARY KEY,menu_id INTEGER,parent_id INTEGER REFERENCES cms_menu_items(id),label TEXT,target_kind TEXT,target_id INTEGER);
CREATE TABLE cms_aliases(id INTEGER PRIMARY KEY,slug TEXT,target_kind TEXT,target_id INTEGER);
CREATE TABLE cms_vocabularies(id INTEGER PRIMARY KEY,label TEXT);
CREATE TABLE cms_type_vocabularies(type_id INTEGER REFERENCES cms_content_types(id) ON DELETE CASCADE,vocabulary_id INTEGER REFERENCES cms_vocabularies(id));
CREATE TABLE cms_role_type_permissions(type_id INTEGER REFERENCES cms_content_types(id) ON DELETE CASCADE,role_id INTEGER,permission TEXT);
INSERT INTO cms_content_types VALUES(1,'page','Страница',''),(2,'person','Персона',''),(3,'book','Книга',''),(4,'empty','Пустой','');
INSERT INTO cms_content_fields VALUES(20,2,'author','Автор','text',0,1,1,'[]',''),(21,2,'extra','Доп','text',0,1,1,'[]',''),(30,3,'author','Автор','text',0,1,1,'[]',''),(31,3,'person','Персона','entity_reference',0,1,1,'[]','');
INSERT INTO cms_reference_fields VALUES(31,2,0);
INSERT INTO cms_materials VALUES(99,'Книга','published'),(90,'Черновик','draft');
INSERT INTO cms_material_type_map VALUES(99,3),(90,2);
INSERT INTO cms_field_values VALUES(99,30,'Сохранить');
INSERT INTO cms_blocks VALUES(1,'Поле','material_field','21',NULL),(2,'Общий','text','content',NULL),(3,'Старый','text','legacy',2);
INSERT INTO cms_block_placements VALUES(1,1,2,'material',''),(2,2,2,'material',''),(3,2,NULL,'section','2'),(4,2,3,'material','');
INSERT INTO cms_menu_items VALUES(1,1,NULL,'Раздел','section',2),(2,1,NULL,'Книги','section',3);
INSERT INTO cms_aliases VALUES(1,'person','section',2),(2,'book','section',3);
INSERT INTO cms_vocabularies VALUES(1,'Словарь');
INSERT INTO cms_type_vocabularies VALUES(2,1),(3,1);
INSERT INTO cms_role_type_permissions VALUES(2,1,'view_any'),(3,1,'view_any');");
$key=str_repeat('a',32);
theme_setting_set($pdo,'field_shared_20',$key);
theme_setting_set($pdo,'field_shared_30',$key);
theme_setting_set($pdo,'field_disabled_20','1');
theme_setting_set($pdo,'field_display_20','after');
theme_setting_set($pdo,'geo_type_2','{}');
theme_setting_set($pdo,'type_taxonomy_hidden_2_1','1');
theme_setting_set($pdo,'type_taxonomy_hidden_3_1','1');
theme_setting_set($pdo,'type_taxonomy_editor_hidden_2','1');
theme_setting_set($pdo,'type_taxonomy_editor_hidden_3','1');
theme_setting_set($pdo,'geo_type_3','{}');
theme_setting_set($pdo,'layout_material_type_2_active','{"mode":"native","items":[]}');
theme_setting_set($pdo,'layout_material_type_3_active','{"mode":"native","items":[]}');
theme_setting_set($pdo,'catalog_config','{"types":["person","book"],"scope":"selected","labels":{"person":"Персоналии","book":"Книги"}}');
$admin=['id'=>1,'role'=>'administrator'];
$p=type_deletion_plan($pdo,2);
check(in_array('Материалы',array_column($p['blockers'],'group'),true),'draft counts as blocker');
check(in_array('Поля-ссылки',array_column($p['blockers'],'group'),true),'external reference definition blocks');
check(in_array('Общие поля',array_column($p['changes'],'group'),true),'disabled common attachment included');
rejected(fn()=>type_deletion_apply(2,$p['token'],$admin),'blocked deletion rolls back');
check(content_type(2)!==null,'blocked type remains');
$p=type_deletion_plan($pdo,1);
rejected(fn()=>type_deletion_apply(1,$p['token'],$admin),'page protected on server');
check(!bulk_allowed('types','delete',content_type(1),$admin),'page protected in bulk');
rejected(fn()=>type_deletion_apply(4,type_deletion_plan($pdo,4)['token'],['role'=>'member']),'non-admin cannot delete');
$pdo->exec('DELETE FROM cms_materials WHERE id=90; DELETE FROM cms_content_fields WHERE id=31');
$pdo->prepare('INSERT INTO cms_views VALUES(1,?,?)')->execute(['Массив','{"types":[2],"columns":["title"]}']);
$p=type_deletion_plan($pdo,2);
check(in_array('Массивы данных',array_column($p['blockers'],'group'),true),'array source blocks; no broadening');
$pdo->exec('DELETE FROM cms_views');
$def=common_field_catalog()[$key]['definition'];
$def['field_type']='entity_reference';$def['target_type']='person';$def['machine_name']='link';
common_field_store($pdo,str_repeat('b',32),$def);
check(in_array('Общие поля-ссылки',array_column(type_deletion_plan($pdo,2)['blockers'],'group'),true),'unattached master target blocks');
$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['common_field_'.str_repeat('b',32)]);
$group=['group'=>['mode'=>'include','fields'=>[21=>['checked'=>true,'label'=>true,'weight'=>null],30=>['checked'=>true,'label'=>true,'weight'=>null]]]];
theme_setting_set($pdo,'placement_options_4',json_encode($group,JSON_THROW_ON_ERROR));
$layout=['mode'=>'native','items'=>[['block_id'=>1,'region'=>'content','weight'=>1,'enabled'=>true,'show_title'=>true]]];
theme_setting_set($pdo,'layout_material_active',json_encode($layout,JSON_THROW_ON_ERROR));
check(in_array('Другие компоновки',array_column(type_deletion_plan($pdo,2)['blockers'],'group'),true),'shared layout referencing dedicated block blocks');
$pdo->exec("DELETE FROM cms_settings WHERE name='layout_material_active'");
$pdo->exec("INSERT INTO cms_menu_items VALUES(3,1,1,'Child','external',0)");
check(in_array('Меню',array_column(type_deletion_plan($pdo,2)['blockers'],'group'),true),'nested menu protected');
$pdo->exec('DELETE FROM cms_menu_items WHERE id=3');
$oldCatalog=site_settings()['catalog_config'];
theme_setting_set($pdo,'catalog_config','{"types":["person"],"scope":"selected","labels":{}}');
check(in_array('Каталог',array_column(type_deletion_plan($pdo,2)['blockers'],'group'),true),'last catalog selection protected');
theme_setting_set($pdo,'catalog_config',$oldCatalog);
$p=type_deletion_plan($pdo,2);
check(!$p['blockers'],'empty type with disabled common attachment can be removed');
theme_setting_set($pdo,'geo_type_2','{"changed":true}');
rejected(fn()=>type_deletion_apply(2,$p['token'],$admin),'stale preview rejected');
$p=type_deletion_plan($pdo,2);
$pdo->exec("CREATE TRIGGER refuse_type BEFORE DELETE ON cms_content_types WHEN OLD.id=2 BEGIN SELECT RAISE(ABORT,'test failure'); END");
try{type_deletion_apply(2,$p['token'],$admin);throw new RuntimeException('Expected SQL failure');}
catch(PDOException $e){check(true,'database exception rolls back');}
check(content_type(2)!==null&&(int)$pdo->query('SELECT COUNT(*) FROM cms_block_placements')->fetchColumn()===4,'rollback restored placements and type');
$pdo->exec('DROP TRIGGER refuse_type');
$report=type_deletion_apply(2,$p['token'],$admin);
check(!content_type(2)&&content_type(3)!==null,'only selected type removed');
check((int)$pdo->query('SELECT COUNT(*) FROM cms_content_fields WHERE type_id=3')->fetchColumn()===1,'other field retained');
check($pdo->query('SELECT field_value FROM cms_field_values WHERE field_id=30')->fetchColumn()==='Сохранить','other data retained');
check(isset(common_field_stored(site_settings())[$key]),'derived common master persisted');
check(!isset(site_settings()['field_disabled_20'])&&!isset(site_settings()['type_taxonomy_editor_hidden_2'])&&isset(site_settings()['type_taxonomy_editor_hidden_3'])&&!isset(site_settings()['type_taxonomy_hidden_2_1'])&&isset(site_settings()['type_taxonomy_hidden_3_1'])&&!isset(site_settings()['geo_type_2'])&&isset(site_settings()['geo_type_3']),'only type settings cleaned');
check(array_keys(json_decode(site_settings()['placement_options_4'],true)['group']['fields'])===[30],'other group retains its field and mode');
check((int)$pdo->query('SELECT COUNT(*) FROM cms_block_placements')->fetchColumn()===1,'scoped placements removed; other placement retained');
check((int)$pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn()===2,'dedicated block deleted, shared blocks preserved');
check($pdo->query('SELECT material_type_id FROM cms_blocks WHERE id=3')->fetchColumn()===null,'legacy scope cleaned');
check((int)$pdo->query('SELECT COUNT(*) FROM cms_vocabularies')->fetchColumn()===1,'dictionary retained');
check((int)$pdo->query('SELECT COUNT(*) FROM cms_menu_items')->fetchColumn()===1,'other menu retained');
check(json_decode(site_settings()['catalog_config'],true)['types']===['book'],'catalog stays restricted');
$preview=bulk_preview('types',bulk_config('types'),0,'delete',[4],$admin);
check($preview[0]['allowed'],'bulk preview uses plan');
$result=bulk_execute('types',bulk_config('types'),0,'delete',[4],$admin,[4=>$preview[0]['plan']['token']]);
check($result['done']===[4]&&!content_type(4),'bulk executes same cleanup');

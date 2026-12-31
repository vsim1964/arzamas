<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/field-structure.php';
require __DIR__.'/../modules/types/exchange.php';
require __DIR__.'/../modules/references/model.php';
require __DIR__.'/../modules/views/model.php';
function check(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: SQLite unavailable\n";exit;}
class TestPDO extends PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $query=preg_replace('/ FOR UPDATE$/','',$query);
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
$pdo=new TestPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function theme_setting_set(PDO $pdo,string $name,string $value):void{$pdo->prepare('INSERT INTO cms_settings VALUES(?,?) ON CONFLICT(name) DO UPDATE SET value=excluded.value')->execute([$name,$value]);}
$pdo->exec("CREATE TABLE cms_settings(name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,machine_name TEXT,label TEXT,description TEXT);
INSERT INTO cms_content_types VALUES(1,'book','Книга',''),(2,'film','Фильм',''),(3,'page','Страница','');
CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY AUTOINCREMENT,type_id INTEGER,machine_name TEXT,label TEXT,field_type TEXT,required_flag INTEGER,public_flag INTEGER,weight INTEGER,options_json TEXT,help_text TEXT,UNIQUE(type_id,machine_name));
CREATE TABLE cms_views(id INTEGER PRIMARY KEY,label TEXT,config_json TEXT);
CREATE TABLE cms_reference_fields(field_id INTEGER PRIMARY KEY,target_type_id INTEGER,multiple_flag INTEGER);
CREATE TABLE cms_material_type_map(material_id INTEGER PRIMARY KEY,type_id INTEGER);
INSERT INTO cms_material_type_map VALUES(10,1),(11,1),(20,2);
CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title TEXT,status TEXT);
INSERT INTO cms_materials VALUES(10,'A','published'),(11,'B','published'),(20,'C','published');
CREATE TABLE cms_field_values(material_id INTEGER,field_id INTEGER,field_value TEXT);
CREATE TABLE cms_material_references(source_id INTEGER,field_id INTEGER,target_id INTEGER,position INTEGER);
CREATE TABLE cms_vocabularies(id INTEGER,machine_name TEXT);
CREATE TABLE cms_type_vocabularies(type_id INTEGER,vocabulary_id INTEGER);
INSERT INTO cms_content_fields VALUES(100,1,'subtitle','Подзаголовок','text',1,1,10,'[]','');
INSERT INTO cms_field_values VALUES(10,100,'Сохранённый текст');");
$key=common_field_promote($pdo,100);
check(field_shared_key(site_settings(),100)===$key&&common_field_catalog()[$key]['attachments'][1]['id']===100,'promotion preserves stable ID');
$d=common_field_catalog()[$key]['definition'];
common_field_save($pdo,$key,$d,[1,2],[1,2,3]);
$f=common_field_catalog()[$key]['attachments'][2];$id2=(int)$f['id'];
check(!$f['required_flag']&&$id2!==100,'attachment in populated type optional');
$pdo->exec("INSERT INTO cms_field_values VALUES(20,$id2,'Другой текст')");
check(common_field_public_value(public_field_values(20),$key,site_settings())['field_value']==='Другой текст','shared block selects correct field');
common_field_save($pdo,$key,$d,[2],[1,2,3]);
check(!content_fields(1)&&!public_field_values(10)&&count(common_field_exchange_definitions(1))===1,'disabled absent from editor/public; transferable');
save_active_scalar_fields($pdo,10,content_fields(1),[]);
check($pdo->query('SELECT field_value FROM cms_field_values WHERE field_id=100')->fetchColumn()==='Сохранённый текст','ordinary save retains disabled data');
$export=type_json_decode(type_json_export($pdo));
check(isset($export['@common'][$key])&&!$export['book']['fields']['subtitle']['attached'],'JSON exports master and disabled attachment');
$plan=type_json_plan($export,['types'=>[],'fields'=>[],'refs'=>[],'settings'=>[],'vocabs'=>[],'bindings'=>[]]);
check($plan['common'][$key]&&$plan['counts']['fields_new']===2,'JSON plans full portable structure');
$d['label']='Новый подзаголовок';common_field_save($pdo,$key,$d,[1,2],[1,2,3]);
check(content_fields(1)[0]['id']===100&&!content_fields(1)[0]['required_flag']&&public_field_values(10)[0]['field_value']==='Сохранённый текст','reattach restores value and relaxes impossible required flag');
$pdo->exec("UPDATE cms_content_fields SET public_flag=0 WHERE id=$id2");
check(!public_field_values(20)&&public_field_values(10)[0]['label']==='Новый подзаголовок','public flags independent; label common');
$d['machine_name']='caption';$d['label']='Подпись';$d['auto_attach']=true;
$new=common_field_save($pdo,'',$d,[],[1,2,3]);
check(!common_field_catalog()[$new]['attachments'],'create without attachments');
$pdo->exec("INSERT INTO cms_content_types VALUES(4,'essay','Эссе','')");
$pdo->beginTransaction();common_fields_attach_new_type($pdo,4);$pdo->commit();
check(isset(common_field_catalog()[$new]['attachments'][4]),'manual new type auto-attach');
$pdo->exec("INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,public_flag,weight,options_json,help_text) VALUES(3,'subtitle','Independent','text',0,1,1,'[]','')");
$before=site_settings();$d=common_field_catalog()[$key]['definition'];$d['label']='Fail';
try{common_field_save($pdo,$key,$d,[3],[1,2,3,4]);check(false,'conflict');}catch(InvalidArgumentException $e){check($before===site_settings()&&content_fields(1)[0]['label']==='Новый подзаголовок','collision rollback');}
$d=common_field_catalog()[$new]['definition'];$d['machine_name']='related_book';$d['label']='Связанная книга';$d['field_type']='entity_reference';$d['target_type']='book';$d['multiple']=true;$d['auto_attach']=false;$d['public']=true;
$rkey=common_field_save($pdo,'',$d,[2],[1,2,3,4]);$rid=(int)common_field_catalog()[$rkey]['attachments'][2]['id'];
$pdo->exec("INSERT INTO cms_material_references VALUES(20,$rid,10,0)");
check(count(public_reference_rows([20]))===1,'public reference visible');
common_field_save($pdo,$rkey,$d,[],[1,2,3,4]);
save_material_references($pdo,20,content_fields(2),[]);
check(!public_reference_rows([20])&&(int)$pdo->query("SELECT COUNT(*) FROM cms_material_references WHERE field_id=$rid")->fetchColumn()===1,'disabled reference hidden and retained during save');
common_field_save($pdo,$rkey,$d,[2],[1,2,3,4]);
check(count(public_reference_rows([20]))===1,'reference returns after reattach');

$pdo->exec("INSERT INTO cms_content_types VALUES(5,'period','Период','')");
$pdo->beginTransaction();$n=common_fields_attach_selected_locked($pdo,5,[$new,$key]);$pdo->commit();
check($n===2&&count(content_fields(5))===2,'multiple existing common fields attach in one transaction');
$pdo->beginTransaction();$n=common_fields_attach_selected_locked($pdo,5,[]);$pdo->commit();
check($n===0&&count(content_fields(5))===2,'empty selection never detaches existing fields');
$before=site_settings();
try{$pdo->beginTransaction();common_fields_attach_selected_locked($pdo,3,[$new,$key]);$pdo->commit();check(false,'attach collision rejected');}catch(InvalidArgumentException $e){$pdo->rollBack();check($before===site_settings()&&count(content_fields(3))===1,'batch collision rolls back earlier attachment');}
$d=common_field_catalog()[$key]['definition'];$d['field_type']='textarea';
$attachmentIds=array_column(common_field_catalog()[$key]['attachments'],'id');
common_field_save($pdo,$key,$d,[1,2,5],[1,2,3,4,5],'text');
check(common_field_catalog()[$key]['definition']['field_type']==='textarea'&&array_column(common_field_catalog()[$key]['attachments'],'id')===$attachmentIds,'common short to long preserves all field IDs');
check($pdo->query('SELECT field_value FROM cms_field_values WHERE field_id=100')->fetchColumn()==='Сохранённый текст','conversion preserves original values');
common_field_save($pdo,$key,$d,[2,5],[1,2,3,4,5]);
$pdo->prepare('UPDATE cms_field_values SET field_value=? WHERE field_id=100')->execute([str_repeat('x',256)]);
$d['field_type']='text';
try{common_field_save($pdo,$key,$d,[2,5],[1,2,3,4,5]);check(false,'invalid conversion');}catch(InvalidArgumentException $e){check(common_field_catalog()[$key]['definition']['field_type']==='textarea'&&strlen($pdo->query('SELECT field_value FROM cms_field_values WHERE field_id=100')->fetchColumn())===256,'disabled attachment values prevent lossy conversion');}
$pdo->prepare('UPDATE cms_field_values SET field_value=? WHERE field_id=100')->execute(['Short again']);
common_field_save($pdo,$key,$d,[2,5],[1,2,3,4,5]);
check(common_field_catalog()[$key]['attachments'][1]['field_type']==='text','compatible long to short converts even disconnected attachment');
$pdo->prepare('INSERT INTO cms_views VALUES(1,?,?)')->execute(['Sorted array',json_encode(['sort'=>'f_100'])]);
$d['field_type']='textarea';
try{common_field_save($pdo,$key,$d,[2,5],[1,2,3,4,5]);check(false,'sort dependency rejected');}catch(InvalidArgumentException $e){check(str_contains($e->getMessage(),'сортировк')&&common_field_catalog()[$key]['definition']['field_type']==='text','incompatible Arrays sort protected');}
$pdo->exec('DELETE FROM cms_views');
try{common_field_save($pdo,$key,$d,[2,5],[1,2,3,4,5],'textarea');check(false,'stale kind');}catch(InvalidArgumentException $e){check(true,'stale change form rejected');}
try{field_structure_validate_kind_change($pdo,'entity_reference','text',[$rid]);check(false,'reference format');}catch(InvalidArgumentException $e){check(true,'structural conversion rejected');}

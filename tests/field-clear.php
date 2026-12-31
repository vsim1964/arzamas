<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/field-clear.php';
require __DIR__.'/../modules/types/field-registry.php';
require __DIR__.'/../modules/users/permissions.php';
class ClearTestPDO extends PDO {
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        $sql=preg_replace('/ FOR UPDATE$/','',$sql);
        return $fetchMode===null?parent::query($sql):parent::query($sql,$fetchMode,...$args);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(preg_replace('/ FOR UPDATE$/','',$sql),$options);}
}
$mysql=(bool)getenv('ARZ_TEST_DB_PORT');$dbName=null;
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
if($mysql){
    $pdo=new PDO('mysql:host=127.0.0.1;port='.(int)getenv('ARZ_TEST_DB_PORT').';charset=utf8mb4',getenv('ARZ_TEST_DB_USER'),getenv('ARZ_TEST_DB_PASSWORD')?:'',$options);
    $dbName='arz_clear_test_'.bin2hex(random_bytes(8));$pdo->exec('CREATE DATABASE `'.$dbName.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$dbName.'`');
}else{$pdo=new ClearTestPDO('sqlite::memory:',null,null,$options);$pdo->exec('PRAGMA foreign_keys=ON');}
function database():PDO{return $GLOBALS['pdo'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function current_user():?array{return $GLOBALS['actor'];}
function views_list():array{return [];}
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
function clear_count(string $table,int $fid):int{
    $q=database()->prepare('SELECT COUNT(*) FROM '.$table.' WHERE field_id=?');$q->execute([$fid]);return (int)$q->fetchColumn();
}
$key=str_repeat('a',32);$actor=['role'=>'administrator','id'=>1];
try{
    foreach([
        'CREATE TABLE cms_settings(name VARCHAR(100) PRIMARY KEY,value TEXT)',
        'CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,machine_name VARCHAR(64),label VARCHAR(160),description TEXT)',
        'CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY,type_id INTEGER,machine_name VARCHAR(64),label VARCHAR(160),field_type VARCHAR(24),required_flag INTEGER,public_flag INTEGER,weight INTEGER,options_json TEXT,help_text TEXT)',
        'CREATE TABLE cms_reference_fields(field_id INTEGER PRIMARY KEY REFERENCES cms_content_fields(id) ON DELETE CASCADE,target_type_id INTEGER,multiple_flag INTEGER)',
        'CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title VARCHAR(255),body TEXT,status VARCHAR(20),updated_at VARCHAR(30))',
        'CREATE TABLE cms_field_values(material_id INTEGER REFERENCES cms_materials(id),field_id INTEGER REFERENCES cms_content_fields(id),field_value TEXT,PRIMARY KEY(material_id,field_id))',
        'CREATE TABLE cms_material_references(source_id INTEGER REFERENCES cms_materials(id),field_id INTEGER REFERENCES cms_reference_fields(field_id),target_id INTEGER REFERENCES cms_materials(id),position INTEGER,PRIMARY KEY(source_id,field_id,target_id))',
        'CREATE TABLE cms_blocks(id INTEGER PRIMARY KEY,label VARCHAR(160),kind VARCHAR(64),body TEXT)',
        "INSERT INTO cms_content_types VALUES(1,'concept','Concept',''),(2,'person','Person','')",
        "INSERT INTO cms_content_fields VALUES(10,1,'related','Related','entity_reference',1,1,10,'[]',''),(20,2,'related','Related','entity_reference',0,1,10,'[]',''),(30,1,'other','Other','entity_reference',0,1,10,'[]',''),(40,1,'note','Note','text',0,1,10,'[]',''),(50,2,'note','Independent note','text',0,1,10,'[]','')",
        'INSERT INTO cms_reference_fields VALUES(10,1,1),(20,1,1),(30,1,1)',
        "INSERT INTO cms_materials VALUES(1,'A','Preserve A','published','2000-01-01'),(2,'B','Preserve B','draft','2000-01-01'),(3,'C','Preserve C','published','2000-01-01'),(4,'D','Preserve D','published','2000-01-01')",
        'INSERT INTO cms_material_references VALUES(1,10,2,0),(1,10,3,1),(4,20,1,0),(1,30,2,0)',
        "INSERT INTO cms_field_values VALUES(1,40,'Text'),(2,40,'0'),(4,50,'Other')"
    ] as $sql){$pdo->exec($sql);}
    $setting=$pdo->prepare('INSERT INTO cms_settings VALUES(?,?)');
    $setting->execute(['field_shared_10',$key]);$setting->execute(['field_shared_20',$key]);
    $setting->execute(['field_disabled_10','1']);
    $plan=field_clear_plan($pdo,$key,0,0);
    check(count($plan['materials'])===2&&$plan['totalReferences']===3&&$plan['totalValues']===0,'preview includes active and disabled attachments, distinct materials');
    check(!$plan['blocked']&&clear_count('cms_material_references',10)===2,'disabled required flag does not block and preview is read-only');
    rejected(fn()=>field_clear_scope($key,1,10),'reject mixed scope');
    rejected(fn()=>field_clear_scope('',2,10),'reject field from wrong type');
    rejected(fn()=>field_clear_scope(str_repeat('b',32),0,0),'reject nonexistent common field');
    rejected(fn()=>field_clear_apply($pdo,$key,0,0,str_repeat('0',64)),'reject invalid preview token');
    $actor=['role'=>'member','id'=>2];
    rejected(fn()=>field_clear_apply($pdo,$key,0,0,$plan['token']),'administrator permission required');
    $actor=['role'=>'administrator','id'=>1];
    $pdo->exec('UPDATE cms_material_references SET position=2 WHERE source_id=1 AND field_id=10 AND target_id=3');
    rejected(fn()=>field_clear_apply($pdo,$key,0,0,$plan['token']),'same count but changed data rejects stale confirmation');
    $pdo->exec("DELETE FROM cms_settings WHERE name='field_disabled_10'");
    $plan=field_clear_plan($pdo,$key,0,0);
    check($plan['blocked']===['Concept'],'active required field is detected');
    rejected(fn()=>field_clear_apply($pdo,$key,0,0,$plan['token']),'active required field cannot be cleared');
    $setting->execute(['field_disabled_10','1']);
    $plan=field_clear_plan($pdo,$key,0,0);
    $pdo->exec($mysql?"CREATE TRIGGER clear_failure BEFORE DELETE ON cms_material_references FOR EACH ROW BEGIN IF OLD.field_id=20 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test failure'; END IF; END":"CREATE TRIGGER clear_failure BEFORE DELETE ON cms_material_references WHEN OLD.field_id=20 BEGIN SELECT RAISE(ABORT,'test failure'); END");
    try{field_clear_apply($pdo,$key,0,0,$plan['token']);throw new RuntimeException('Expected write failure');}catch(PDOException $e){}
    check(clear_count('cms_material_references',10)===2&&clear_count('cms_material_references',20)===1&&!$pdo->inTransaction(),'late failure rolls back all attachments');
    $pdo->exec('DROP TRIGGER clear_failure');
    $one=field_clear_plan($pdo,'',1,10);field_clear_apply($pdo,'',1,10,$one['token']);
    check(clear_count('cms_material_references',10)===0&&clear_count('cms_material_references',20)===1,'per-type scope leaves other common attachment untouched');
    $plan=field_clear_plan($pdo,$key,0,0);field_clear_apply($pdo,$key,0,0,$plan['token']);
    check(clear_count('cms_material_references',20)===0&&clear_count('cms_material_references',30)===1,'common scope preserves links in other fields');
    check((int)$pdo->query('SELECT COUNT(*) FROM cms_materials')->fetchColumn()===4&&$pdo->query('SELECT body FROM cms_materials WHERE id=1')->fetchColumn()==='Preserve A','source and target materials and text intact');
    check($pdo->query('SELECT updated_at FROM cms_materials WHERE id=2')->fetchColumn()==='2000-01-01'&&$pdo->query('SELECT updated_at FROM cms_materials WHERE id=1')->fetchColumn()!=='2000-01-01','only affected source timestamps changed');
    check((int)$pdo->query('SELECT COUNT(*) FROM cms_content_fields')->fetchColumn()===5,'clearing does not delete field definitions');
    $text=field_clear_plan($pdo,'',1,40);check($text['totalValues']===2&&count($text['materials'])===2,'scalar and zero values counted');
    field_clear_apply($pdo,'',1,40,$text['token']);
    check(clear_count('cms_field_values',40)===0&&clear_count('cms_field_values',50)===1,'scalar clearing leaves unrelated values untouched');
    $setting->execute(['field_disabled_20','1']);
    common_field_delete($pdo,$key);
    check((int)$pdo->query('SELECT COUNT(*) FROM cms_content_fields WHERE id IN (10,20)')->fetchColumn()===0,'cleared and detached common field can be deleted');
    check((int)$pdo->query('SELECT COUNT(*) FROM cms_materials')->fetchColumn()===4,'deleting cleared common field keeps all articles');
}finally{if($dbName!==null){$pdo->exec('DROP DATABASE `'.$dbName.'`');}}

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/field-structure.php';
require __DIR__.'/../core/bulk.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/layout.php';
function verify_settings(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";}
verify_settings(bulk_sections()['fields'][5]===['show','hide','field_required','field_optional','field_position','delete'],'approved operations only');
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: SQLite driver unavailable; HTTP integration suite uses MariaDB.\n";exit;}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
$pdo->exec("CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY);INSERT INTO cms_content_types VALUES(1),(2);
CREATE TABLE cms_content_fields(id INTEGER PRIMARY KEY,type_id INTEGER,label TEXT,field_type TEXT,required_flag INTEGER,public_flag INTEGER,weight INTEGER);
INSERT INTO cms_content_fields VALUES(1,1,'A','text',0,1,10),(2,1,'B','boolean',0,1,20),(3,2,'A','text',0,1,10),(4,1,'R','entity_reference',0,1,30);
CREATE TABLE cms_material_type_map(material_id INTEGER,type_id INTEGER);INSERT INTO cms_material_type_map VALUES(1,1),(2,1),(3,2);
CREATE TABLE cms_field_values(material_id INTEGER,field_id INTEGER,field_value TEXT);INSERT INTO cms_field_values VALUES(1,1,'A'),(1,2,'0'),(2,2,'1');
CREATE TABLE cms_material_references(source_id INTEGER,field_id INTEGER,target_id INTEGER);INSERT INTO cms_material_references VALUES(1,4,3);
CREATE TABLE cms_settings(name TEXT PRIMARY KEY,value TEXT);INSERT INTO cms_settings VALUES('field_display_1','header'),('field_display_3','before'),('field_shared_1','fd50c3bd9ec54d72aa411d8876c33323'),('field_shared_3','fd50c3bd9ec54d72aa411d8876c33323');");
$a=field_structure_plan($pdo,1,[1,2],'field_required');
verify_settings($a['blocked']===1&&$a['changed']===1&&str_contains($a['rows'][0]['error'],'1'),'missing value blocks batch including eligible field');
verify_settings(field_structure_missing($pdo,content_field(1,2))===0,'boolean zero is filled');
verify_settings(field_structure_missing($pdo,content_field(1,4))===1,'missing entity reference');
$b=field_structure_plan($pdo,1,[1,2],'field_position','sidebar');
verify_settings($b['changed']===2&&$b['blocked']===0&&count($b['rows'])===2,'position preview ignores other shared copy');
verify_settings(site_settings()['field_display_3']==='before'&&site_settings()['field_display_1']==='header','no writes during preview');
$pdo->exec("UPDATE cms_settings SET value='after' WHERE name='field_display_1'");
verify_settings(field_structure_plan($pdo,1,[1,2],'field_position','sidebar')['digest']!==$b['digest'],'stale position digest changes');
$pdo->exec("INSERT INTO cms_field_values VALUES(2,1,'B')");
verify_settings(field_structure_plan($pdo,1,[1,2],'field_required')['blocked']===0,'filled fields become eligible');
foreach([[1,[3],'field_required',''],[1,[1],'field_position','bad'],[1,[1],'field_kind',''],[1,[],'field_optional','']] as [$scope,$ids,$action,$position]){
    try{field_structure_plan($pdo,$scope,$ids,$action,$position);verify_settings(false,'invalid plan');}catch(InvalidArgumentException $e){verify_settings(true,'invalid plan rejected');}
}

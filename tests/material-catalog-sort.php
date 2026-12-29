<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/users/permissions.php';
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: PDO SQLite unavailable\n";exit;}
function database(): PDO {return $GLOBALS['test_db'];}
$db=$GLOBALS['test_db']=new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE cms_materials (id INTEGER PRIMARY KEY,title TEXT,status TEXT,author_id INTEGER,created_at TEXT);
CREATE TABLE cms_content_types (id INTEGER PRIMARY KEY,label TEXT);
CREATE TABLE cms_material_type_map (material_id INTEGER,type_id INTEGER);
CREATE TABLE cms_material_terms (material_id INTEGER,term_id INTEGER);
CREATE TABLE cms_terms (id INTEGER,label TEXT,vocabulary_id INTEGER,weight INTEGER);
CREATE TABLE cms_vocabularies (id INTEGER,label TEXT);
INSERT INTO cms_content_types VALUES (1,"Type");');
$insert=$db->prepare('INSERT INTO cms_materials VALUES(?,?,?,?,?)');
$map=$db->prepare('INSERT INTO cms_material_type_map VALUES(?,1)');
for($i=1;$i<=103;$i++){
    $insert->execute([$i,sprintf('Title %03d',104-$i),$i%2?'draft':'published',$i%2+1,sprintf('2026-01-%02d 10:00:00',(int)ceil($i/4))]);
    $map->execute([$i]);
}
function check(bool $ok,string $label): void {if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
$admin=['role'=>'administrator'];
$new=managed_catalog($admin,[],[],[],1,'100','created_desc');
$old=managed_catalog($admin,[],[],[],2,'100','created_asc');
check(count($new['rows'])===100&&(int)$new['rows'][0]['id']===103&&(int)$new['rows'][99]['id']===4,'newest creation globally sorted before pagination');
check(array_map('intval',array_column($old['rows'],'id'))===[101,102,103],'oldest creation and stable ID tie break on last page');
$alpha=managed_catalog($admin,[],[],[],1,'all','title');
check((int)$alpha['rows'][0]['id']===103,'alphabetical order unchanged');
$filtered=managed_catalog($admin,[1],[],['published'],1,'100','created_desc');
check($filtered['total']===51&&(int)$filtered['rows'][0]['id']===102,'date sort retains filters');
$user=['role'=>'publisher','id'=>1,'grants'=>['global'=>['view_own']]];
$authorized=managed_catalog($user,[],[],[],1,'100','created_asc');
check($authorized['total']===51&&(int)$authorized['rows'][0]['id']===2,'date sort retains per-author access restrictions');

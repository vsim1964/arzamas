<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/export-selection.php';
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: SQLite driver unavailable\n";exit(77);}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE cms_materials (id INTEGER PRIMARY KEY,title TEXT,status TEXT);
CREATE TABLE cms_content_types (id INTEGER PRIMARY KEY,label TEXT);
CREATE TABLE cms_material_type_map (material_id INTEGER PRIMARY KEY,type_id INTEGER);
CREATE TABLE cms_terms (id INTEGER PRIMARY KEY,vocabulary_id INTEGER,parent_id INTEGER);
CREATE TABLE cms_material_terms (material_id INTEGER,term_id INTEGER,PRIMARY KEY(material_id,term_id));
INSERT INTO cms_content_types VALUES(1,'Понятие'),(2,'Персоналия');
INSERT INTO cms_materials VALUES(1,'Alpha','published'),(2,'Beta','draft'),(3,'Gamma','review'),(4,'Delta','published'),(5,'100%_test','draft'),(6,'Detached','published'),(7,'Other','draft');
INSERT INTO cms_material_type_map VALUES(1,1),(2,1),(3,2),(4,1),(5,2),(6,1),(7,2);
INSERT INTO cms_terms VALUES(10,1,NULL),(11,1,10),(12,1,11),(20,2,NULL),(30,3,NULL),(40,4,41),(41,4,40);
INSERT INTO cms_material_terms VALUES(1,10),(1,11),(2,11),(3,12),(4,20),(6,30),(6,40),(7,41);");
function checkExport(bool $ok,string $label):void{if(!$ok){throw new RuntimeException('FAIL '.$label);}echo "PASS: $label\n";}
function resultIds(PDO $pdo,?array $ids,?int $type,?array $terms=null,bool $children=false):array{
    [$sql,$params]=material_export_query($pdo,$ids,$type,$terms,$children);$q=$pdo->prepare('SELECT m.id'.$sql.' ORDER BY m.id');$q->execute($params);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){checkExport(true,$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
checkExport(resultIds($pdo,null,null)===[1,2,3,4,5,6,7],'all materials');
checkExport(resultIds($pdo,null,1)===[1,2,4,6],'type selection');
checkExport(resultIds($pdo,[2],null)===[2],'single draft material');
checkExport(resultIds($pdo,[3,1,3],null)===[1,3],'selected IDs deduplicated');
checkExport(resultIds($pdo,null,null,[10])===[1],'exact parent only');
checkExport(resultIds($pdo,null,null,[10],true)===[1,2,3],'all descendant levels');
checkExport(resultIds($pdo,null,null,[10,11,20],true)===[1,2,3,4],'multi-term OR with no duplicates');
checkExport(resultIds($pdo,null,1,[10],true)===[1,2],'type AND expanded terms');
checkExport(resultIds($pdo,null,null,[30])===[6],'saved detached assignment still selected');
checkExport(resultIds($pdo,null,null,[40],true)===[6,7],'cycle-safe traversal');
$before=$pdo->query('SELECT COUNT(*) FROM cms_material_terms')->fetchColumn();
$preview=material_export_preview($pdo,null,null,[10,11],true);
checkExport($preview['count']===3&&count($preview['rows'])===3,'preview uses identical selection');
checkExport($pdo->query('SELECT COUNT(*) FROM cms_material_terms')->fetchColumn()===$before,'preview read-only');
checkExport(material_export_preview($pdo,null,2,[20])['count']===0,'empty result count');
rejected(fn()=>material_export_preview($pdo,[1,999],null),'stale material ID rejected');
rejected(fn()=>material_export_preview($pdo,null,null,[10,999]),'stale term ID rejected');
rejected(fn()=>material_export_preview($pdo,null,999),'stale type ID rejected');
rejected(fn()=>material_export_preview($pdo,null,null,[]),'empty terms cannot become whole site');
rejected(fn()=>material_export_preview($pdo,[],null),'empty materials cannot become whole site');
rejected(fn()=>material_export_json_ids('{"1":1}'),'malformed JSON selection rejected');
rejected(fn()=>material_export_id_list([1,'invalid']),'invalid ID rejected');
rejected(fn()=>material_export_id_list(range(1,5001)),'max 5000 selections enforced');
checkExport(material_export_json_ids('["2",2,3]')===[2,3],'JSON selection typed and deduplicated');
$found=material_export_search($pdo,'Beta',[1]);checkExport(array_map('intval',array_column($found['rows'],'id'))===[1,2],'search retains earlier selected material');
checkExport(array_map('intval',array_column(material_export_search($pdo,'3')['rows'],'id'))===[3],'search ID');
checkExport(array_map('intval',array_column(material_export_search($pdo,'%_')['rows'],'id'))===[5],'literal LIKE wildcards');
$ins=$pdo->prepare("INSERT INTO cms_materials VALUES(?,?,'draft')");$map=$pdo->prepare('INSERT INTO cms_material_type_map VALUES(?,1)');
for($i=100;$i<220;$i++){$ins->execute([$i,'Search '.$i]);$map->execute([$i]);}
$found=material_export_search($pdo,'Search',[1]);checkExport($found['more']&&count($found['rows'])===101&&(int)$found['rows'][0]['id']===1,'bounded search plus selections');
echo "PASS: material export selection\n";

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){echo "SKIP: SQLite unavailable\n";exit(77);}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/materials/images.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/references/model.php';
require __DIR__.'/../modules/taxonomy/model.php';
require __DIR__.'/../modules/materials/exchange.php';
// SQLite fixture runs the actual exporter, omitting only MySQL row-lock syntax
// unsupported by SQLite. Production code and MariaDB integration remain unchanged.
final class ExportFixturePdo extends PDO{
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        return parent::prepare(preg_replace('/ FOR UPDATE$/','',$query),$options);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false{
        $query=preg_replace('/ FOR UPDATE$/','',$query);
        return $fetchMode===null?parent::query($query):parent::query($query,$fetchMode,...$fetchModeArgs);
    }
}
$pdo=$GLOBALS['exportFixture']=new ExportFixturePdo('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database(): PDO{return $GLOBALS['exportFixture'];}
function site_settings():array{return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}
function checkRoundtrip(bool $v,string $label):void{if(!$v){throw new RuntimeException('FAIL '.$label);}echo "PASS: $label\n";}
$pdo->exec("CREATE TABLE cms_content_types (id INTEGER PRIMARY KEY,machine_name TEXT,label TEXT);
CREATE TABLE cms_materials (id INTEGER PRIMARY KEY,title TEXT,status TEXT,material_date TEXT,body TEXT,summary TEXT,image_name TEXT);
CREATE TABLE cms_material_type_map (material_id INTEGER PRIMARY KEY,type_id INTEGER);
CREATE TABLE cms_material_keys (material_id INTEGER PRIMARY KEY,machine_name TEXT UNIQUE);
CREATE TABLE cms_content_fields (id INTEGER PRIMARY KEY,type_id INTEGER,weight INTEGER);
CREATE TABLE cms_field_values (material_id INTEGER,field_id INTEGER,field_value TEXT);
CREATE TABLE cms_material_references (source_id INTEGER,field_id INTEGER,target_id INTEGER,position INTEGER);
CREATE TABLE cms_rich_materials (material_id INTEGER PRIMARY KEY,html TEXT);
CREATE TABLE cms_material_sidebar (material_id INTEGER PRIMARY KEY,image_name TEXT);
CREATE TABLE cms_settings (name TEXT PRIMARY KEY,value TEXT);
CREATE TABLE cms_vocabularies (id INTEGER PRIMARY KEY,machine_name TEXT,label TEXT);
CREATE TABLE cms_type_vocabularies (type_id INTEGER,vocabulary_id INTEGER);
CREATE TABLE cms_terms (id INTEGER PRIMARY KEY,vocabulary_id INTEGER,parent_id INTEGER,label TEXT,weight INTEGER);
CREATE TABLE cms_material_terms (material_id INTEGER,term_id INTEGER);
INSERT INTO cms_content_types VALUES(1,'concept','Concept'),(2,'person','Person');
INSERT INTO cms_materials VALUES(1,'One','published','2026-12-31','Text 1','',NULL),(2,'Two','draft','2026-12-31','Text 2','',NULL),(3,'Three','review','2026-12-31','Text 3','',NULL),(4,'Four','published','2026-12-31','Text 4','',NULL);
INSERT INTO cms_material_type_map VALUES(1,1),(2,1),(3,2),(4,1);
INSERT INTO cms_material_keys VALUES(1,'one'),(2,'two'),(3,'three');
INSERT INTO cms_vocabularies VALUES(1,'topics','Topics');
INSERT INTO cms_type_vocabularies VALUES(1,1);
INSERT INTO cms_terms VALUES(10,1,NULL,'Parent',0),(11,1,10,'Child',0),(12,1,11,'Grandchild',0);
INSERT INTO cms_material_terms VALUES(1,10),(1,11),(2,11),(3,12);");
$png='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6kAAAAASUVORK5CYII=';
$pdo->prepare('INSERT INTO cms_rich_materials VALUES(1,?)')->execute(['<p>Text 1</p><img src="'.$png.'" alt="Image">']);
$preview=material_export_preview($pdo,null,null,[10],true);
checkRoundtrip($preview['count']===3&&(int)$pdo->query('SELECT COUNT(*) FROM cms_material_keys')->fetchColumn()===3,'exact preview, no key creation');
$one=material_export($pdo,null,null,'none','',[10]);
$decoded=material_json_decode($one['json'],'2026-12-31');
checkRoundtrip(array_keys($decoded)===['one']&&count($decoded['one']['taxonomy']['topics'])===2&&!str_contains($one['json'],'data:image'),'exact term JSON, keeps both assigned terms');
$tree=material_export($pdo,null,null,'links','https://example.org/',[10,11],true);
$decoded=material_json_decode($tree['json'],'2026-12-31');
checkRoundtrip(array_keys($decoded)===['one','two','three']&&str_contains($tree['json'],'slot=inline'),'descendant JSON with links, deduplicated');
checkRoundtrip($decoded['three']['retained_taxonomy']['topics']===[['Parent','Child','Grandchild']],'detached taxonomy remains in exported document');
$archive=material_export($pdo,null,1,'zip','',[10],true);
try{
    $import=material_archive_read($archive['zip'],'2026-12-31');
    checkRoundtrip(array_keys($import['input'])===['one','two']&&str_contains($import['input']['one']['html'],$png),'type filter ZIP accepted by existing importer with inline image');
}finally{unlink($archive['zip']);}
checkRoundtrip(material_export($pdo,[2],null,'none')['count']===1,'single-material export unchanged');
checkRoundtrip(material_export($pdo,[2,3],null,'none')['count']===2,'selected export unchanged');
checkRoundtrip(material_export($pdo,null,1,'none')['count']===3,'type export unchanged');
checkRoundtrip(material_export($pdo,null,null,'none')['count']===4,'all export unchanged');
checkRoundtrip((int)$pdo->query('SELECT COUNT(*) FROM cms_material_keys')->fetchColumn()===4,'new key created only for exported material');
try{material_export($pdo,[999],null,'none');throw new RuntimeException('Expected stale ID failure');}
catch(InvalidArgumentException $e){checkRoundtrip(!$pdo->inTransaction(),'stale export rolls back');}

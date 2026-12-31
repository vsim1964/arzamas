<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../core/bulk.php';
require_once __DIR__.'/../modules/taxonomy/model.php';
require_once __DIR__.'/../modules/types/model.php';
require_once __DIR__.'/../modules/users/permissions.php';

function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
// SQLite verifies the actual SQL and transaction logic, omitting only
// InnoDB-specific lock syntax. CI additionally runs the same fixture on MariaDB.
class BulkTermTestPDO extends PDO {
    public function query(string $sql,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        return $fetchMode===null?parent::query(preg_replace('/ FOR UPDATE$/','',$sql)):parent::query(preg_replace('/ FOR UPDATE$/','',$sql),$fetchMode,...$args);
    }
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(preg_replace('/ FOR UPDATE$/','',$sql),$options);}
}
$mysql=(bool)getenv('ARZ_TEST_DB_PORT');$dbName=null;
$options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
if($mysql){
    $server=new PDO('mysql:host=127.0.0.1;port='.(int)getenv('ARZ_TEST_DB_PORT').';charset=utf8mb4',getenv('ARZ_TEST_DB_USER'),getenv('ARZ_TEST_DB_PASSWORD')?:'',$options);
    $dbName='arz_terms_test_'.bin2hex(random_bytes(8));
    $server->exec('CREATE DATABASE `'.$dbName.'` CHARACTER SET utf8mb4');
    $pdo=$server;$pdo->exec('USE `'.$dbName.'`');
}else{$pdo=new BulkTermTestPDO('sqlite::memory:',null,null,$options);$pdo->exec('PRAGMA foreign_keys=ON');}
function database():PDO{return $GLOBALS['pdo'];}
$actor=['id'=>1,'role'=>'administrator'];function current_user():?array{return $GLOBALS['actor'];}
function material_id(mixed $v):int{return is_scalar($v)&&ctype_digit((string)$v)?(int)$v:0;}
function execute_plan(array $ids,string $action,int $vid,int $tid,int $replacement=0):array{
    $plan=bulk_term_plan($ids,$action,$vid,$tid,$replacement,current_user());
    return bulk_term_apply($ids,$action,$vid,$tid,$replacement,$plan['token'],(int)current_user()['id']);
}
try{
    foreach([
        'CREATE TABLE cms_settings(name VARCHAR(100) PRIMARY KEY,value TEXT)',
        'CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,label VARCHAR(160))',
        'CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title VARCHAR(160),status VARCHAR(20),author_id INTEGER,updated_at VARCHAR(30),body TEXT)',
        'CREATE TABLE cms_material_type_map(material_id INTEGER PRIMARY KEY REFERENCES cms_materials(id),type_id INTEGER REFERENCES cms_content_types(id))',
        'CREATE TABLE cms_vocabularies(id INTEGER PRIMARY KEY,label VARCHAR(160))',
        'CREATE TABLE cms_terms(id INTEGER PRIMARY KEY,vocabulary_id INTEGER REFERENCES cms_vocabularies(id),parent_id INTEGER,label VARCHAR(160),weight INTEGER)',
        'CREATE TABLE cms_type_vocabularies(type_id INTEGER REFERENCES cms_content_types(id),vocabulary_id INTEGER REFERENCES cms_vocabularies(id),PRIMARY KEY(type_id,vocabulary_id))',
        'CREATE TABLE cms_material_terms(material_id INTEGER REFERENCES cms_materials(id),term_id INTEGER REFERENCES cms_terms(id),PRIMARY KEY(material_id,term_id))',
        "INSERT INTO cms_content_types VALUES(1,'Concept'),(2,'Person'),(3,'Other')",
        "INSERT INTO cms_vocabularies VALUES(10,'Encyclopedia'),(20,'Topic')",
        "INSERT INTO cms_terms VALUES(1,10,NULL,'Postmodern',0),(2,10,NULL,'Sociology',1),(3,10,1,'Child',0),(4,20,NULL,'Topic',0)",
        'INSERT INTO cms_type_vocabularies VALUES(1,10),(1,20),(2,10),(3,20)',
    ] as $sql){$pdo->exec($sql);}
    $insert=$pdo->prepare("INSERT INTO cms_materials VALUES(?,?,'published',1,'2000-01-01','Preserve text')");
    $map=$pdo->prepare('INSERT INTO cms_material_type_map VALUES(?,?)');
    for($id=1;$id<=190;$id++){$insert->execute([$id,'Material '.$id]);$map->execute([$id,$id===190?3:($id===189?2:1)]);}
    $pdo->exec('INSERT INTO cms_material_terms VALUES(1,1),(1,3),(2,4),(3,2),(190,4)');
    $all=range(1,188);$admin=current_user();
    $before=material_term_ids(1);
    $plan=bulk_term_plan($all,'term_add',10,1,0,$admin);
    check($plan['changed']===187&&$plan['unchanged']===1&&material_term_ids(1)===$before&&material_term_ids(2)===[4],'188 selected materials, read-only preview');
    $result=bulk_term_apply($all,'term_add',10,1,0,$plan['token'],1);
    check($result['changed']===187&&(int)$pdo->query('SELECT COUNT(*) FROM cms_material_terms WHERE term_id=1')->fetchColumn()===188,'apply to all 188');
    check(material_term_ids(1)===[1,3]&&material_term_ids(2)===[1,4]&&material_term_ids(3)===[1,2]&&material_term_ids(189)===[]&&material_term_ids(190)===[4],'other terms and unselected materials preserved');
    check($pdo->query('SELECT updated_at FROM cms_materials WHERE id=1')->fetchColumn()==='2000-01-01'&&$pdo->query('SELECT updated_at FROM cms_materials WHERE id=2')->fetchColumn()!=='2000-01-01','touch changed materials only');
    check($pdo->query("SELECT COUNT(*) FROM cms_materials WHERE status='published' AND body='Preserve text'")->fetchColumn()==190,'text and publication status preserved');
    check(execute_plan($all,'term_add',10,1)['changed']===0,'repeat add is idempotent');
    check(execute_plan([1,2,3,189],'term_replace',10,1,2)['changed']===3&&material_term_ids(1)===[2,3]&&material_term_ids(2)===[2,4]&&material_term_ids(3)===[2]&&material_term_ids(189)===[],'mixed compatible types, replace only assigned term, no duplicates');
    check(execute_plan([1,2,189],'term_remove',10,2)['changed']===2&&material_term_ids(1)===[3]&&material_term_ids(2)===[4],'remove only selected term');
    rejected(fn()=>bulk_term_plan([1,190],'term_add',10,1,0,$admin),'incompatible selected type rejected');
    rejected(fn()=>bulk_term_plan([1],'term_add',10,4,0,$admin),'foreign vocabulary term rejected');
    rejected(fn()=>bulk_term_plan([1],'term_replace',10,1,4,$admin),'cross-vocabulary replace rejected');
    rejected(fn()=>bulk_term_plan([1],'term_replace',10,1,1,$admin),'same term replace rejected');
    rejected(fn()=>bulk_term_plan([1,999],'term_add',10,1,0,$admin),'missing material rejected');
    rejected(fn()=>bulk_term_plan(range(1,251),'term_add',10,1,0,$admin),'selection limit enforced');
    $member=['id'=>1,'role'=>'member','grants'=>['global'=>['edit_own']]];
    rejected(fn()=>bulk_term_plan([1],'term_add',10,1,0,$member),'published material requires publication permission');
    $plan=bulk_term_plan([1,2],'term_add',10,1,0,$admin);
    $pdo->exec('INSERT INTO cms_material_terms VALUES(1,2)');
    rejected(fn()=>bulk_term_apply([1,2],'term_add',10,1,0,$plan['token'],1),'stale plan rejected');
    check(material_term_ids(1)===[2,3]&&material_term_ids(2)===[4]&&!$pdo->inTransaction(),'stale preview changes nothing');
    $plan=bulk_term_plan([1,2],'term_add',10,1,0,$admin);
    $actor=$member;
    rejected(fn()=>bulk_term_apply([1,2],'term_add',10,1,0,$plan['token'],1),'permission rechecked during apply');
    $actor=$admin;
    // Force a write failure on the second material after the first was updated.
    $pdo->exec($mysql?"CREATE TRIGGER term_failure BEFORE INSERT ON cms_material_terms FOR EACH ROW BEGIN IF NEW.material_id=2 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='test failure'; END IF; END":"CREATE TRIGGER term_failure BEFORE INSERT ON cms_material_terms WHEN NEW.material_id=2 BEGIN SELECT RAISE(ABORT,'test failure'); END");
    try{bulk_term_apply([1,2],'term_add',10,1,0,$plan['token'],1);throw new RuntimeException('Expected write failure');}catch(PDOException $e){}
    check(material_term_ids(1)===[2,3]&&material_term_ids(2)===[4]&&!$pdo->inTransaction(),'late failure rolls back all writes');
    $pdo->exec('DROP TRIGGER term_failure');
    check(isset(bulk_actions()['term_add'],bulk_actions()['term_remove'],bulk_actions()['term_replace'])&&in_array('term_replace',bulk_config('materials')[5],true),'material action registration');
}finally{if($dbName!==null){$server->exec('DROP DATABASE `'.$dbName.'`');}}

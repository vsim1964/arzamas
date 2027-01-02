<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
const CMS_VERSION="test";
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/taxonomy/model.php';
require __DIR__.'/../modules/taxonomy/view.php';
require __DIR__.'/../modules/taxonomy/bulk-terms.php';
require __DIR__.'/../modules/users/permissions.php';

class DependencyTestPDO extends PDO {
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
    $dbName='arz_dep_test_'.bin2hex(random_bytes(8));
    $pdo->exec('CREATE DATABASE `'.$dbName.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$dbName.'`');
}else{$pdo=new DependencyTestPDO('sqlite::memory:',null,null,$options);$pdo->exec('PRAGMA foreign_keys=ON');}
function database():PDO{return $GLOBALS['pdo'];}
function current_user():array{return ['id'=>1,'role'=>'administrator'];}
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
function write_terms(int $id,int $type,array $terms):void{
    $pdo=database();$pdo->beginTransaction();
    try{save_material_terms($pdo,$id,$type,$terms);$pdo->commit();}
    catch(Throwable $e){$pdo->rollBack();throw $e;}
}
try{
    foreach([
        'CREATE TABLE cms_settings(name VARCHAR(100) PRIMARY KEY,value TEXT NOT NULL)',
        'CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,label VARCHAR(160))',
        'CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title VARCHAR(160),status VARCHAR(20),author_id INTEGER,updated_at VARCHAR(30),body TEXT)',
        'CREATE TABLE cms_material_type_map(material_id INTEGER PRIMARY KEY REFERENCES cms_materials(id),type_id INTEGER REFERENCES cms_content_types(id))',
        'CREATE TABLE cms_vocabularies(id INTEGER PRIMARY KEY,label VARCHAR(160))',
        'CREATE TABLE cms_terms(id INTEGER PRIMARY KEY,vocabulary_id INTEGER REFERENCES cms_vocabularies(id),parent_id INTEGER,label VARCHAR(160),weight INTEGER)',
        'CREATE TABLE cms_type_vocabularies(type_id INTEGER REFERENCES cms_content_types(id),vocabulary_id INTEGER REFERENCES cms_vocabularies(id),PRIMARY KEY(type_id,vocabulary_id))',
        'CREATE TABLE cms_material_terms(material_id INTEGER REFERENCES cms_materials(id),term_id INTEGER REFERENCES cms_terms(id),PRIMARY KEY(material_id,term_id))',
        "INSERT INTO cms_content_types VALUES(1,'Concept'),(2,'Person'),(3,'Other')",
        "INSERT INTO cms_vocabularies VALUES(10,'Encyclopedias'),(20,'Postmodern topics'),(30,'Sociology topics'),(40,'Ordinary')",
        "INSERT INTO cms_terms VALUES(1,10,NULL,'Postmodern',10),(2,10,NULL,'Sociology',20),(3,10,1,'Child',10),(4,20,NULL,'Postmodern topic',10),(5,30,NULL,'Sociology topic',10),(6,40,NULL,'Ordinary term',10)",
        'INSERT INTO cms_type_vocabularies VALUES(1,10),(1,20),(1,30),(1,40),(2,10),(2,20),(2,30),(3,20)',
        "INSERT INTO cms_materials VALUES(1,'Postmodern article','published',1,'2000-01-01','Preserve text'),(2,'Sociology article','draft',1,'2000-01-01','Preserve text'),(3,'Legacy','draft',1,'2000-01-01','Preserve text')",
        'INSERT INTO cms_material_type_map VALUES(1,1),(2,2),(3,1)',
        'INSERT INTO cms_material_terms VALUES(1,1),(1,4),(1,6),(2,2),(2,5),(3,4)'
    ] as $sql){$pdo->exec($sql);}
    $settings=fn()=>$pdo->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    $setMode=function(int $type,bool $visible)use($pdo):void{
        $pdo->beginTransaction();
        $lock=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$lock->execute([$type]);$lock->fetchColumn();
        type_taxonomy_editor_save($pdo,$type,$visible);$pdo->commit();
    };
    $editorSave=function(int $id,int $type,array $terms,string $marker)use($pdo):void{
        $pdo->beginTransaction();
        try{
            $lock=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$lock->execute([$type]);$lock->fetchColumn();
            type_taxonomy_editor_apply_terms($pdo,$id,$type,$terms,$marker);$pdo->commit();
        }catch(Throwable $error){$pdo->rollBack();throw $error;}
    };
    check(type_taxonomy_editor_visible($settings(),1),'legacy types show taxonomy by default');
    $setMode(1,false);
    check(!type_taxonomy_editor_visible($settings(),1)&&type_taxonomy_editor_visible($settings(),2),'visibility independent per type');
    $editorSave(1,1,[],'0');
    check(material_term_ids(1)===[1,4,6],'hidden editor preserves existing assignments');
    $editorSave(1,1,[999,2],'0');
    check(material_term_ids(1)===[1,4,6],'hidden editor ignores forged term selection');
    rejected(fn()=>$editorSave(1,1,[],'1'),'previously visible form rejected after hiding');
    $pdo->exec("INSERT INTO cms_materials VALUES(4,'New hidden','draft',1,'2000-01-01','New')");$pdo->exec('INSERT INTO cms_material_type_map VALUES(4,1)');
    $editorSave(4,1,[1],'0');
    check(material_term_ids(4)===[],'new hidden editor cannot assign automatic taxonomy');
    $editorSave(2,2,[2],'1');check(material_term_ids(2)===[2],'visible other type can change assignments');
    $editorSave(2,2,[2,5],'1');
    $setMode(1,true);
    rejected(fn()=>$editorSave(1,1,[],'0'),'previously hidden form rejected after enabling');
    rejected(fn()=>$editorSave(1,1,[],''),'missing marker rejected');
    check(material_term_ids(1)===[1,4,6],'stale and incomplete forms preserve assignments');
    $editorSave(1,1,[],'1');check(material_term_ids(1)===[],'visible editor can explicitly clear assignments');
    $editorSave(1,1,[1,4,6],'1');
    check(count(type_vocabularies(1))===4,'bindings preserved after visibility changes');
    $before=material_term_ids(3);
    check(validated_term_ids(taxonomy_groups(1),[4,5,6])===[4,5,6],'no rules: legacy behavior');
    taxonomy_dependency_save(20,10,[1]);taxonomy_dependency_save(30,10,[2]);
    $groups=taxonomy_groups(1);
    check(material_term_ids(3)===$before,'rule configuration never alters existing assignments');
    check(array_column($groups,'id')===[10,40,20,30]||array_map('intval',array_column($groups,'id'))===[10,40,20,30],'controllers and ordinary vocabularies first');
    check(validated_term_ids($groups,[1,4,6])===[1,4,6],'postmodern + ordinary allowed');
    check(validated_term_ids($groups,[2,5])===[2,5],'sociology allowed');
    check(validated_term_ids($groups,[1,2,4,5])===[1,2,4,5],'both encyclopedias allowed');
    check(validated_term_ids($groups,[6])===[6],'no encyclopedia: ordinary term allowed');
    rejected(fn()=>validated_term_ids($groups,[4]),'no controller rejected');
    rejected(fn()=>validated_term_ids($groups,[1,5]),'wrong encyclopedia rejected');
    rejected(fn()=>validated_term_ids($groups,[3,4]),'child does not imply parent');
    rejected(fn()=>validated_term_ids(taxonomy_groups(3),[4]),'controller missing from type');
    rejected(fn()=>validated_term_ids(taxonomy_groups(2),[1,6]),'unbound ordinary vocabulary rejected');
    rejected(fn()=>taxonomy_dependency_save(20,20,[4]),'self dependency rejected');
    rejected(fn()=>taxonomy_dependency_save(20,10,[5]),'wrong controller term rejected');
    rejected(fn()=>taxonomy_dependency_save(20,10,[]),'empty rule rejected');
    rejected(fn()=>taxonomy_dependency_save(10,40,[6]),'controller cannot become dependent');
    rejected(fn()=>taxonomy_dependency_save(40,20,[4]),'chain rejected');
    rejected(fn()=>taxonomy_dependency_require_deletable($pdo,10,1),'controller term deletion prohibited');
    rejected(fn()=>taxonomy_dependency_require_deletable($pdo,10),'controller vocabulary deletion prohibited');
    rejected(fn()=>taxonomy_set_binding(1,10,false),'controller detachment prohibited');
    rejected(fn()=>write_terms(1,1,[2,4]),'server save rejects forged selection');
    check(material_term_ids(1)===[1,4,6],'failed save preserves all old assignments');
    write_terms(1,1,[1,2,4,5,6]);
    check(material_term_ids(1)===[1,2,4,5,6],'server saves both encyclopedias');
    rejected(fn()=>bulk_term_plan([2],'term_add',20,4,0,current_user()),'bulk add rejects unavailable rubric');
    rejected(fn()=>bulk_term_plan([1],'term_remove',10,1,0,current_user()),'bulk removal rejects orphaned rubric');
    $plan=bulk_term_plan([1],'term_remove',20,4,0,current_user());
    bulk_term_apply([1],'term_remove',20,4,0,$plan['token'],1);
    check(material_term_ids(1)===[1,2,5,6],'bulk removal preserves other vocabularies');
    $plan=bulk_term_plan([1],'term_remove',10,1,0,current_user());
    bulk_term_apply([1],'term_remove',10,1,0,$plan['token'],1);
    check(material_term_ids(1)===[2,5,6],'controller removable after dependent rubric cleared');
    write_terms(3,1,[1,4]);check(material_term_ids(3)===[1,4],'existing conflict can be repaired without deleting rubric');
    taxonomy_dependency_save(20,10,[2,1,2]);
    check(validated_term_ids(taxonomy_groups(1),[2,4])===[2,4],'multiple controlling terms OR');
    taxonomy_dependency_save(20,0,[]);
    check(validated_term_ids(taxonomy_groups(1),[4])===[4],'removing condition restores unrestricted selection');
    check($pdo->query("SELECT COUNT(*) FROM cms_materials WHERE body='Preserve text'")->fetchColumn()==3,'material text untouched');
    // 3.5.16: retained links and individually hidden vocabularies.
    $editorGroups=fn($type)=>taxonomy_editor_groups(taxonomy_groups($type),taxonomy_binding_settings($pdo),$type);
    $apply=function($type,$vocabs,$op,$confirm=false)use($pdo){
        $p=taxonomy_binding_plan($pdo,$type,$vocabs,$op);
        return taxonomy_binding_apply($type,$vocabs,$op,$p['token'],$confirm);
    };
    write_terms(1,1,[1,4,6]);write_terms(2,2,[2,5]);
    $revision=taxonomy_editor_revision($editorGroups(1));
    $apply(1,[40],'hide');
    check(!in_array(40,array_map('intval',array_column($editorGroups(1),'id')),true)&&count(type_vocabularies(1))===4,'individual hide keeps binding');
    rejected(fn()=>type_taxonomy_editor_apply_terms($pdo,1,1,[],'1',$revision),'stale vocabulary form rejected');
    $editorSave(1,1,[1,4],'1');check(material_term_ids(1)===[1,4,6],'ordinary edit preserves hidden term');
    rejected(fn()=>$editorSave(1,1,[1,4,6],'1'),'forged hidden term rejected');
    $apply(1,[40],'show');check(in_array(40,array_map('intval',array_column($editorGroups(1),'id')),true),'show restores vocabulary');
    $apply(1,[40],'detach_keep');check(count(type_vocabularies(1))===3&&material_term_ids(1)===[1,4,6],'detach retains actual links');
    $editorSave(1,1,[1,4],'1');check(material_term_ids(1)===[1,4,6],'ordinary edit preserves detached term');
    $plan=bulk_term_plan([1],'term_remove',20,4,0,current_user());bulk_term_apply([1],'term_remove',20,4,0,$plan['token'],1);
    check(material_term_ids(1)===[1,6],'bulk edit preserves detached terms');
    $editorSave(1,1,[1,4],'1');
    $apply(1,[40],'attach');check(material_term_ids(1)===[1,4,6]&&count(type_vocabularies(1))===4,'reattach restores old selection');
    taxonomy_dependency_save(20,10,[1]);
    $apply(1,[10],'hide');check(array_map('intval',array_column($editorGroups(1),'id'))===[40],'hide controller also hides dependent vocabularies');
    $editorSave(1,1,[6],'1');check(material_term_ids(1)===[1,4,6],'hidden controller and children preserved');
    $apply(1,[10],'show');$apply(1,[20],'hide');
    rejected(fn()=>$editorSave(1,1,[2,6],'1'),'cannot invalidate hidden dependent by changing controller');
    $apply(1,[20],'show');
    rejected(fn()=>$apply(1,[10],'detach_keep'),'controller cannot detach alone');
    $apply(1,[10,20,30],'detach_keep');
    check(count(type_vocabularies(1))===1&&material_term_ids(1)===[1,4,6],'mass detach controller and dependents succeeds atomically');
    check(material_term_ids(2)===[2,5]&&count(type_vocabularies(2))===3,'other type untouched');
    $preview=taxonomy_binding_plan($pdo,1,[10,20],'detach_clear');
    check($preview['items'][10]['links']===2&&$preview['items'][20]['links']===2,'preview counts retained assignments');
    rejected(fn()=>taxonomy_binding_apply(1,[10,20],'detach_clear',$preview['token'],false),'destructive operation requires confirmation');
    $pdo->exec('INSERT INTO cms_material_terms VALUES(4,1)');
    rejected(fn()=>taxonomy_binding_apply(1,[10,20],'detach_clear',$preview['token'],true),'changed assignments reject destructive preview');
    check(material_term_ids(1)===[1,4,6]&&material_term_ids(4)===[1],'stale confirmation changes nothing');
    $apply(1,[10,20],'detach_clear',true);
    check(material_term_ids(1)===[6]&&material_term_ids(3)===[]&&material_term_ids(4)===[]&&material_term_ids(2)===[2,5],'explicit cleanup affects only selected type and vocabularies');
    check(count(vocabularies())===4&&count(vocabulary_terms(10))===3,'vocabularies and terms not deleted');
    $apply(1,[10,20,30],'attach');
    if(in_array('--html',$argv,true)){
        taxonomy_dependency_save(20,10,[1]);
        // The real renderer, with actual dependency metadata, for the browser test.
        echo "\n<!--HTML-->\n<!doctype html><html><head><meta charset=\"utf-8\"></head><body><form>";
        render_taxonomy_fields(taxonomy_groups(1),[]);
        echo '</form></body></html>';
    }
}finally{if($dbName!==null){$pdo->exec('DROP DATABASE `'.$dbName.'`');}}

// Keep the free-taxonomy regression suite on the same CI paths, without
// contaminating the special HTML fixture consumed by the browser test.
if(!in_array('--html',$argv,true)){
    passthru(escapeshellarg(PHP_BINARY).(php_ini_loaded_file()?' -c '.escapeshellarg(php_ini_loaded_file()):'').' '.escapeshellarg(__DIR__.'/free-tags.php'),$freeStatus);
    if($freeStatus!==0){exit($freeStatus);}
}

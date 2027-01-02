<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/taxonomy/model.php';
require __DIR__.'/../modules/views/model.php';
require __DIR__.'/../modules/users/model.php';
require __DIR__.'/../modules/users/permissions.php';
require __DIR__.'/../modules/themes/model.php';

function check_free(bool $ok,string $label): void {if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function reject_free(callable $fn,string $label): void {try{$fn();}catch(InvalidArgumentException $e){check_free(true,$label);return;}throw new RuntimeException($label);}
function database(): PDO {return $GLOBALS['pdo'];}
function site_settings(): array {return database()->query('SELECT name,value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);}

check_free(free_tag_parse("  Капитализм , капитализм\nМакс  Вебер\nМАКС ВЕБЕР",true)===['Капитализм','Макс Вебер'],'Unicode case and whitespace deduplication');
check_free(free_tag_parse("one\ntwo",false)===['one','two'],'Enter when comma input disabled');
reject_free(fn()=>free_tag_parse('one,two',false),'comma disabled on server');
reject_free(fn()=>free_tag_parse(str_repeat('а',161),true),'length validated');
reject_free(fn()=>free_tag_parse(['not a string'],true),'forged input rejected');
check_free(!free_tag_eligible(1,[['parent_id'=>3]],[]),'hierarchical vocabulary refused');
check_free(!free_tag_eligible(1,[],[2=>['controller'=>1]]),'controller vocabulary refused');
if(!getenv('ARZ_TEST_DB_PORT')){echo "SKIP: MariaDB integration (set ARZ_TEST_DB_PORT)\n";exit;}
$pdo=new PDO('mysql:host=127.0.0.1;port='.(int)getenv('ARZ_TEST_DB_PORT').';charset=utf8mb4',getenv('ARZ_TEST_DB_USER')?:'root',getenv('ARZ_TEST_DB_PASSWORD')?:'',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$db='arz_free_test_'.bin2hex(random_bytes(8));$pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4');$pdo->exec('USE `'.$db.'`');
try{
    foreach([
        'CREATE TABLE cms_settings(name VARCHAR(100) PRIMARY KEY,value TEXT NOT NULL)',
        'CREATE TABLE cms_content_types(id INT PRIMARY KEY,label VARCHAR(160))',
        'CREATE TABLE cms_materials(id INT PRIMARY KEY)',
        'CREATE TABLE cms_material_type_map(material_id INT PRIMARY KEY,type_id INT)',
        'CREATE TABLE cms_vocabularies(id INT PRIMARY KEY,label VARCHAR(160),machine_name VARCHAR(64))',
        'CREATE TABLE cms_terms(id INT AUTO_INCREMENT PRIMARY KEY,vocabulary_id INT,parent_id INT NULL,label VARCHAR(160),description TEXT,weight INT)',
        'CREATE TABLE cms_type_vocabularies(type_id INT,vocabulary_id INT,PRIMARY KEY(type_id,vocabulary_id))',
        'CREATE TABLE cms_material_terms(material_id INT,term_id INT,PRIMARY KEY(material_id,term_id),FOREIGN KEY(term_id) REFERENCES cms_terms(id))',
        'CREATE TABLE cms_user_roles(user_id INT,role_id INT)',
        'CREATE TABLE cms_content_fields(id INT PRIMARY KEY,field_type VARCHAR(32),options_json TEXT)',
        'CREATE TABLE cms_field_values(field_id INT,material_id INT,field_value TEXT,PRIMARY KEY(field_id,material_id))',
        'CREATE TABLE cms_views(id INT PRIMARY KEY,config_json TEXT)',
        "INSERT INTO cms_content_types VALUES(1,'Article'),(2,'Other')",
        'INSERT INTO cms_materials VALUES(1),(2),(3)',
        'INSERT INTO cms_material_type_map VALUES(1,1),(2,1),(3,2)',
        "INSERT INTO cms_vocabularies VALUES(10,'Теги','tags'),(20,'Указатель','index')",
        "INSERT INTO cms_terms(id,vocabulary_id,parent_id,label,description,weight) VALUES(1,10,NULL,'Капитализм','',0),(2,20,NULL,'Рубрика','',0)",
        'INSERT INTO cms_type_vocabularies VALUES(1,10),(1,20)',
        'INSERT INTO cms_user_roles VALUES(4,7)',
        'INSERT INTO cms_material_terms VALUES(1,2)',
    ] as $sql){$pdo->exec($sql);}
    $author=['id'=>4,'role'=>'member'];$other=['id'=>5,'role'=>'member'];$admin=['id'=>1,'role'=>'administrator'];
    $config=['enabled'=>true,'moderate'=>false,'autocomplete'=>true,'multiple'=>true,'roles'=>[7]];
    theme_setting_set($pdo,'free_tags_10',json_encode($config,JSON_THROW_ON_ERROR));
    $groups=fn()=>taxonomy_editor_groups(taxonomy_groups(1),taxonomy_binding_settings($pdo),1,site_settings(),taxonomy_dependency_rules($pdo));
    $save=function(int $id,array $terms,array $names,array $actor,?string $revision=null)use($pdo,$groups):void{
        $rev=$revision??taxonomy_editor_revision($groups());
        $pdo->beginTransaction();try{
            field_structure_lock($pdo);
            type_taxonomy_editor_apply_terms($pdo,$id,1,$terms,'1',$rev,$names,$actor);
            $pdo->commit();
        }catch(Throwable $e){$pdo->rollBack();throw $e;}
    };
    $rev=taxonomy_editor_revision($groups());
    $save(1,[2],[10=>'капитализм, Макс Вебер'], $author);
    $new=free_tag_match(vocabulary_terms(10),'Макс Вебер');
    check_free($new>2&&material_term_ids(1)===[1,2,$new]&&count(vocabulary_terms(10))===2,'existing and new tags stored as normal taxonomy links');
    $save(2,[],[10=>'МАКС ВЕБЕР'], $author,$rev);
    check_free(material_term_ids(2)===[$new]&&count(vocabulary_terms(10))===2,'stale dictionary snapshot reuses newly saved tag');
    reject_free(fn()=>$save(2,[],[10=>'Forbidden'],$other),'role restriction');
    reject_free(fn()=>$save(2,[],[20=>'Forbidden'],$author),'strict vocabulary cannot receive free text');
    $save(2,[],[10=>''],$author);
    check_free(material_term_ids(2)===[]&&count(vocabulary_terms(10))===2,'unlink preserves dictionary');
    $config['moderate']=true;theme_setting_set($pdo,'free_tags_10',json_encode($config,JSON_THROW_ON_ERROR));
    $save(1,[1,2,$new],[10=>'Социальная история'],$author);
    $save(2,[],[10=>'социальная история'],$author);
    check_free(count(vocabulary_terms(10))===2&&count(free_tag_requests(10))===1,'pending terms are not public, requests grouped');
    check_free(free_tag_decide(10,'Социальная история',true)===2,'approve requests for multiple materials');
    $approved=free_tag_match(vocabulary_terms(10),'Социальная история');
    check_free(in_array($approved,material_term_ids(1),true)&&material_term_ids(2)===[$approved]&&free_tag_requests(10)===[],'approval creates shared term and links both materials');
    $save(2,[$approved],[10=>'Отклонить'],$author);
    check_free(free_tag_decide(10,'Отклонить',false)===1&&!free_tag_match(vocabulary_terms(10),'Отклонить'),'rejection creates no term');
    $pdo->prepare("INSERT INTO cms_content_fields VALUES(1,'term_reference',?)")->execute(['["tags"]']);
    $pdo->prepare('INSERT INTO cms_field_values VALUES(1,1,?)')->execute([(string)$new]);
    $pdo->prepare('INSERT INTO cms_views VALUES(1,?)')->execute([json_encode(['conditions'=>[['field'=>'v_10','op'=>'eq','value'=>(string)$new],['field'=>'f_1','op'=>'eq','value'=>(string)$new],['field'=>'type','op'=>'eq','value'=>(string)$new]]])]);
    check_free(free_tag_merge(10,$new,1)===1,'merge transfers ordinary assignments');
    check_free(!taxonomy_term($new)&&material_term_ids(1)===[1,2,$approved]&&site_settings()['free_tag_redirect_'.$new]==='1','merge removes source, deduplicates and saves redirect');
    check_free($pdo->query('SELECT field_value FROM cms_field_values')->fetchColumn()==='1','typed reference transferred');
    $conditions=json_decode($pdo->query('SELECT config_json FROM cms_views')->fetchColumn(),true)['conditions'];
    check_free($conditions[0]['value']==='1'&&$conditions[1]['value']==='1'&&$conditions[2]['value']===(string)$new,'array conditions rewritten only for relevant taxonomy fields');
    reject_free(fn()=>free_tag_merge(10,1,2),'cross-vocabulary merge rejected');
}finally{$pdo->exec('DROP DATABASE `'.$db.'`');}

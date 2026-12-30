<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../core/http.php';
require_once __DIR__.'/../modules/views/model.php';
require_once __DIR__.'/../modules/views/view.php';
function theme_template(string $slot):string{return __DIR__.'/../themes/base/templates/'.$slot.'.php';}
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function rejected(callable $fn,string $label):void{try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}throw new RuntimeException($label);}
class ViewTestPDO extends PDO {
    // SQLite has substr rather than MySQL's LEFT function.
    public function prepare(string $sql,array $options=[]):PDOStatement|false{return parent::prepare(str_replace('LEFT(m.body,360)','substr(m.body,1,360)',$sql),$options);}
}
$pdo=new ViewTestPDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
$pdo->exec("CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,title TEXT,material_date TEXT,created_at TEXT,updated_at TEXT,image_name TEXT,summary TEXT,status TEXT,author_id INTEGER,body TEXT);
CREATE TABLE cms_users(id INTEGER PRIMARY KEY,username TEXT);
CREATE TABLE cms_material_type_map(material_id INTEGER,type_id INTEGER);
CREATE TABLE cms_content_types(id INTEGER PRIMARY KEY,label TEXT);
CREATE TABLE cms_material_views(material_id INTEGER,view_count INTEGER);
CREATE TABLE cms_terms(id INTEGER PRIMARY KEY,label TEXT,vocabulary_id INTEGER,weight INTEGER);
CREATE TABLE cms_material_terms(material_id INTEGER,term_id INTEGER);
INSERT INTO cms_users VALUES(1,'Admin');
INSERT INTO cms_content_types VALUES(1,'Понятие'),(2,'Персоналия');
INSERT INTO cms_terms VALUES(1,'Постмодерн',1,0),(2,'Социология',1,1);
");
$add=$pdo->prepare("INSERT INTO cms_materials VALUES(?,?,'2026-12-30','2026-12-30','2026-12-30','','',?,1,'text')");
$type=$pdo->prepare('INSERT INTO cms_material_type_map VALUES(?,?)');
$term=$pdo->prepare('INSERT INTO cms_material_terms VALUES(?,?)');
for($i=1;$i<=505;$i++){
    $add->execute([$i,sprintf('Понятие %04d',$i),$i===502?'draft':'published']);
    $type->execute([$i,$i===503?2:1]);$term->execute([$i,$i===504?2:1]);
}
$catalog=['title'=>['label'=>'Заголовок','kind'=>'text','expr'=>'m.title'],'v_1'=>['label'=>'Энциклопедии','kind'=>'term','vocab'=>1,'options'=>[['value'=>'1','label'=>'Постмодерн'],['value'=>'2','label'=>'Социология']]]];
$types=[['id'=>1],['id'=>2]];
$raw=array_replace(view_default_config(),['types'=>[1],'columns'=>['title','v_1'],'conditions'=>[['field'=>'v_1','op'=>'eq','value'=>'1']],'filters'=>['v_1'],'sort'=>'title','direction'=>'asc']);
$config=view_normalize_config($raw,$catalog,$types);
check($config['page_size']==='all','new default: all');
[$sql,$params]=view_query_plan($config,$catalog,[],1);
check(!str_contains($sql,' LIMIT ')&&!str_contains($sql,' OFFSET ')&&$params===[1,1],'bounded conditions, no row limit');
[$rows,$more]=view_results($config,$catalog,[],1);
check(count($rows)===502&&!$more&&$rows[0]['id']===1&&$rows[501]['id']===505,'502 published matching materials at once in alphabetic order');
check($rows[0]['terms']['v_1'][0]['label']==='Постмодерн'&&$rows[501]['terms']['v_1'][0]['label']==='Постмодерн','taxonomy attached in batches spanning 500 rows');
check(view_page_number($config,5)===1&&count(view_results($config,$catalog,[],5)[0])===502,'old page links resolve to full list');
[$none,$more]=view_results($config,$catalog,['v_1'=>'2'],1);
check(!$none&&!$more,'visitor filter still applies');
ob_start();render_view_page(['id'=>1,'machine_name'=>'concepts','label'=>'Понятия','description'=>''],$config,$catalog,[],$rows,false,1,true);$html=ob_get_clean();
check(substr_count($html,'class="view-item"')===502&&!str_contains($html,'class="pagination"'),'all rows rendered, no pagination');
$config['page_size']=100;
[$rows,$more]=view_results($config,$catalog,[],2);
check(count($rows)===100&&$more&&$rows[0]['id']===101,'100 per page and page 2');
[$rows,$more]=view_results($config,$catalog,[],6);
check(count($rows)===2&&!$more,'last numeric page');
ob_start();render_view_page(['id'=>1,'machine_name'=>'concepts','label'=>'Понятия','description'=>''],$config,$catalog,[],$rows,false,6,true);$html=ob_get_clean();
check(str_contains($html,'class="pagination"')&&str_contains($html,'Страница 6'),'numeric pagination preserved');
$config['page_size']=5;
check(count(view_results($config,$catalog,[],1)[0])===5,'view block override still limited');
foreach([1,20,100,'20','100'] as $size){check(view_normalize_config(array_replace($raw,['page_size'=>$size]),$catalog,$types)['page_size']===(int)$size,'legacy size '.$size);}
foreach([0,101,-1,true,['all'],'bogus'] as $bad){rejected(fn()=>view_page_size($bad),'reject invalid size '.json_encode($bad));}

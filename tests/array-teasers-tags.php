<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/views/model.php';
require __DIR__.'/../modules/blocks/model.php';
require __DIR__.'/../modules/taxonomy/view.php';
function check(bool $ok,string $msg):void{if(!$ok){throw new RuntimeException($msg);}echo "PASS: $msg\n";}
$short='Короткий текст.';
check(view_excerpt_text($short,20)===$short,'complete short teaser no ellipsis');
$long='Исторический контекст означает совокупность обстоятельств. Следующее предложение значительно длиннее.';
check(view_excerpt_text($long,20)==='Исторический…','word boundary and Unicode');
check(view_excerpt_text($long,70,'sentences')==='Исторический контекст означает совокупность обстоятельств…','sentence boundary');
check(view_excerpt_text($long,20,'words',false)==='Исторический','ellipsis disabled');
check(view_excerpt_text($long,0)===$long,'unlimited text');
check(mb_strlen(view_excerpt_text(str_repeat('я',50),20))===20,'long unbroken word bounded');
$options=['excerpt_length'=>20,'excerpt_mode'=>'words','excerpt_ellipsis'=>true];
check(rich_excerpt('<p><img src="x" alt="not text">Исторический контекст означает явление</p>',$options)==='Исторический…','rich HTML omits images');
$catalog=['title'=>['kind'=>'text','expr'=>'m.title']];
$raw=['types'=>[],'columns'=>['title'],'sort'=>'title','direction'=>'desc','format'=>'list'];
$config=view_normalize_config($raw,$catalog,[]);
check($config['excerpt_length']===360&&$config['excerpt_ellipsis'],'legacy arrays use defaults');
$config=view_normalize_config($raw+['excerpt_length'=>'200','excerpt_mode'=>'sentences','excerpt_ellipsis'=>'0'],$catalog,[]);
check($config['excerpt_length']===200&&$config['excerpt_mode']==='sentences'&&!$config['excerpt_ellipsis'],'new array options persist');
foreach([19,10001,-1,'bad',[]] as $bad){try{view_normalize_config($raw+['excerpt_length'=>$bad],$catalog,[]);throw new RuntimeException('invalid accepted');}catch(InvalidArgumentException $e){}}
check(true,'invalid lengths rejected');
check(taxonomy_block_format('')==='list'&&taxonomy_block_format('comma')==='comma'&&taxonomy_block_format('cloud')==='cloud','dictionary defaults and formats');
$terms=[['id'=>1,'label'=>'А & Б','depth'=>0],['id'=>2,'label'=>'<Тег>','depth'=>1]];
foreach(['list','comma','cloud'] as $format){
    ob_start();render_taxonomy_block_terms($terms,$format,[1=>10,2=>0]);$html=ob_get_clean();
    check(substr_count($html,'term.php?id=')===2&&str_contains($html,'&lt;Тег&gt;')&&str_contains($html,'А &amp; Б'),"$format retains links and escaping");
    if($format==='comma'){check(str_contains($html,'</a>, <a')&&!str_contains($html,'</a>, </div>'),'real commas without trailing comma');}
    if($format==='cloud'){check(str_contains($html,'tag-weight-5')&&str_contains($html,'(10)')&&str_contains($html,'(0)'),'cloud counts and weight');}
}
// Independent disposable SQL fixture: only published associations count.
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
function database():PDO{return $GLOBALS['pdo'];}
$pdo->exec("CREATE TABLE cms_terms(id INTEGER PRIMARY KEY,vocabulary_id INT);CREATE TABLE cms_material_terms(material_id INT,term_id INT);CREATE TABLE cms_materials(id INTEGER PRIMARY KEY,status TEXT);CREATE TABLE cms_rich_materials(material_id INT,html TEXT);INSERT INTO cms_terms VALUES(1,1),(2,1),(3,2);INSERT INTO cms_materials VALUES(1,'published'),(2,'draft'),(3,'review');INSERT INTO cms_material_terms VALUES(1,1),(2,1),(3,1),(1,3);");
check(taxonomy_block_counts(1)===[1=>1,2=>0],'cloud excludes unpublished associations and other vocabularies');
$rows=[['id'=>1,'summary'=>$long,'excerpt'=>'ignored'],['id'=>2,'summary'=>'','excerpt'=>$long],['id'=>3,'summary'=>'','excerpt'=>'fallback']];
$pdo->prepare('INSERT INTO cms_rich_materials VALUES(?,?)')->execute([3,'<p>Исторический контекст означает явление</p>']);
$result=material_excerpts($rows,$options);
check(array_column($result,'excerpt')===array_fill(0,3,'Исторический…'),'manual summary, plain body and rich body use configured length');

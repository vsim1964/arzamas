<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('CMS_ROOT',dirname(__DIR__,2));
require CMS_ROOT.'/core/http.php';
require CMS_ROOT.'/modules/materials/rich.php';
require __DIR__.'/engine.php';
function verify(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$rows=[['id'=>1,'title'=>'Барт, Ролан','machine_name'=>'person'],['id'=>2,'title'=>'Мистификация','machine_name'=>'concept'],['id'=>3,'title'=>'Смерть автора','machine_name'=>'concept'],['id'=>4,'title'=>'Симулякр','machine_name'=>'concept']];
$config=['morph'=>true,'aliases'=>true,'manual'=>'4 | Симулякре','exclude'=>''];
$index=autolink_index($rows,[],$config);
$href=static fn(int $id):string=>'/cms/'.$id;
$run=static fn(string $s,int $id=99,bool $first=true)=>autolink_filter(e($s),false,$index,$id,$href,$first);
$html=$run('Ролана Барта и Барте. Мистификации, мистификацией. Смертью автора.');
verify(str_contains($html,'>Ролана Барта</a>')&&substr_count($html,'href="/cms/1"')===1,'person first mention');
verify(str_contains($html,'>Мистификации</a>')&&substr_count($html,'href="/cms/2"')===1,'noun first mention');
verify(str_contains($html,'>Смертью автора</a>'),'multiword term');
foreach(['Барт','Барта','Барту','Бартом','Барте'] as $form){verify(str_contains($run($form),'>'.$form.'</a>'),'surname '.$form);}
verify(!str_contains($run('бартер, мистификационный, https://example.org/Барт, user@Барт.ru'),'<a '),'whole words and URLs');
verify(!str_contains($run('Барт',1),'<a '),'no self link');
verify(substr_count($run('Барт и Барта',99,false),'<a ')===2,'repeat option');
verify(str_contains($run('Симулякре'),'>Симулякре</a>'),'manual variant');
$ambiguous=autolink_index(array_merge($rows,[['id'=>5,'title'=>'Джон Барт','machine_name'=>'person']]),[],$config);
verify(!str_contains(autolink_filter('Барт',false,$ambiguous,99,$href),'<a '),'ambiguous surname');
$excluded=autolink_index($rows,[],array_replace($config,['exclude'=>'Барта']));
verify(!str_contains(autolink_filter('Барта',false,$excluded,99,$href),'<a '),'excluded form');
if(class_exists('DOMDocument')){
    $h=autolink_filter('<h2>Барт</h2><p><em>Ролана Барта</em> и Бартом. <a href="/cms/2">Источник</a> Мистификация.</p>',true,$index,99,$href);
    verify(str_contains($h,'<h2>Барт</h2>')&&str_contains($h,'<em><a')&&substr_count($h,'href="/cms/1"')===1&&substr_count($h,'href="/cms/2"')===1,'rich markup and existing links');
}else{echo "SKIP: DOM extension unavailable\n";}

$preview=[1=>['title'=>'Ролан <Барт>','summary'=>'Аннотация "цитата"']];
$h=autolink_filter('Барт',false,$index,99,$href,true,$preview);
verify(str_contains($h,'data-autolink-title="Ролан &lt;Барт&gt;"')&&str_contains($h,'data-autolink-summary="Аннотация &quot;цитата&quot;"'),'escaped preview data');
verify(!str_contains($run('Барт'),'data-autolink-title'),'preview optional');
verify(autolink_preview_text("  Первая\n строка  ")==='Первая строка','preview whitespace');
if(class_exists('DOMDocument')){
    $h=autolink_filter('<p>Барт</p>',true,$index,99,$href,true,$preview);
    $doc=rich_document($h);$a=$doc->getElementsByTagName('a')->item(0);
    verify($a&&$a->getAttribute('data-autolink-title')==='Ролан <Барт>','rich preview data');
}

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/rich.php';
function verify_toc(bool $ok,string $name):void{
    if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "PASS: $name\n";
}
$raw='<h1>Книга</h1><h2>Введение</h2><h4>Подраздел &amp; <em>детали</em></h4><h2>Введение</h2><h3>Пункт</h3><h6>Глубина</h6><h1>Часть II</h1><h2>Конец</h2><h3> &nbsp; </h3><script><h1>Не заголовок</h1></script><p>&lt;script&gt;</p>';
$clean=rich_clean($raw,true);
$t=material_toc_document($clean,12);$e=$t['entries'];
verify_toc(count($e)===8&&$t['roots']===[0,6],'H1 roots, no empty or unsafe headings');
verify_toc($e[0]['children']===[1,3]&&$e[1]['children']===[2]&&$e[3]['children']===[4]&&$e[4]['children']===[5]&&$e[6]['children']===[7],'nested levels including jumps');
verify_toc($e[2]['label']==='Подраздел & детали','text labels without markup');
$ids=array_column($e,'id');
verify_toc(count(array_unique($ids))===count($ids)&&$ids[1]!==$ids[3],'repeated heading labels have unique anchors');
foreach($ids as $id){verify_toc(substr_count($t['html'],'id="'.$id.'"')===1,'matching unique HTML target');}
verify_toc(str_contains($t['html'],'<em>детали</em>')&&str_contains($t['html'],'&lt;script&gt;')&&!str_contains($t['html'],'<script>'),'format and safety preserved');
verify_toc(material_toc_document('<p>Обычный текст</p>',1)===['html'=>'<p>Обычный текст</p>','entries'=>[],'roots'=>[]],'empty outline does not alter ordinary text');
$h2=material_toc_document('<h2>Один</h2><h3>Два</h3><h2>Три</h2>',12);
verify_toc($h2['roots']===[0,2]&&$h2['entries'][0]['children']===[1],'H2-only article hierarchy');
$added=material_toc_document('<h1>Новое начало</h1>'.$clean,12);
verify_toc($added['entries'][2]['id']===$ids[1],'inserting unrelated heading does not change stable anchor');
verify_toc(material_toc_document($clean,13)['entries'][0]['id']!==$ids[0],'different article IDs cannot collide');
ob_start();material_toc_list($e,$t['roots']);$markup=ob_get_clean();
verify_toc(substr_count($markup,'<details>')===5&&substr_count($markup,'<summary>')===5&&!str_contains($markup,' open'),'only branches are collapsed by default');
foreach($ids as $id){verify_toc(str_contains($markup,'href="#'.$id.'"'),'outline link points to proper anchor');}
verify_toc(str_contains($markup,'Подраздел &amp; детали')&&!str_contains($markup,'<em>'),'outline labels escaped');

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
const CMS_VERSION='test';
require __DIR__.'/../modules/taxonomy/view.php';
function check_tree(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}echo "PASS: ".$message.PHP_EOL;}
$hier=['id'=>101,'label'=>'Тематический указатель','terms'=>[
 ['id'=>1,'parent_id'=>null,'label'=>'Социальная теория'],
 ['id'=>2,'parent_id'=>1,'label'=>'Социальные отношения'],
 ['id'=>3,'parent_id'=>2,'label'=>'Социальные сети'],
 ['id'=>4,'parent_id'=>null,'label'=>'История'],
 ['id'=>5,'parent_id'=>4,'label'=>'Исторические периоды']]];
$flat=['id'=>102,'label'=>'Авторы','terms'=>[['id'=>6,'parent_id'=>null,'label'=>'Автор']]];
ob_start();render_taxonomy_fields([$hier,$flat],[3]);$html=ob_get_clean();
$doc=new DOMDocument();
$doc->loadHTML('<?xml encoding="utf-8"?><html><body><form>'.$html.'</form></body></html>',LIBXML_NOERROR|LIBXML_NOWARNING);
$x=new DOMXPath($doc);
$count=fn(string $path)=>(int)$x->evaluate('count('.$path.')');
$group='//*[@data-taxonomy-vocab="101"]';
$branch=$group.'/details//details';
check_tree($count($group.'/details[not(@open)]')===1,'hierarchical dictionary closed by default');
check_tree($count('//*[@data-taxonomy-vocab="102"]/details[@open]')===1,'flat dictionary open');
check_tree($count($branch.'[not(@open)]')===3,'all three branches closed by default');
check_tree($count($branch.'/summary//input[@value="1"]')===1,'parent independently selectable');
check_tree($count($group.'/details//details[summary//input[@value="1"]]//details[summary//input[@value="2"]]//input[@value="3"]')===1,'three levels nested in real hierarchy');
check_tree($count('//input[@name="terms[]" and not(@disabled)]')===6,'all checkboxes remain enabled and in the form');
check_tree($count('//input[@name="terms[]" and @checked and @value="3"]')===1&&$count('//input[@checked]')===1,'saved child selected even in closed branches');
check_tree(trim($x->evaluate('string('.$group.'//*[@data-taxonomy-count])'))==='Выбрано: 1','initial selected counter');

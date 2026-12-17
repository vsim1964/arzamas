<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/materials/exchange.php';
function check(bool $ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
check(material_json_key('test_author_one')==='test_author_one','valid key');
$f=['machine_name'=>'year','field_type'=>'integer','required_flag'=>0];
check(material_json_scalar($f,1957)==='1957','integer JSON');
check(material_json_reference_keys($f,'test_author_one',false)===['test_author_one'],'single ref');
try{material_json_reference_keys($f,['a','b'],false);check(false,'multiple');}catch(InvalidArgumentException $e){check(true,'single rejects multiple');}
$terms=[['id'=>1,'parent_id'=>null,'label'=>'A'],['id'=>2,'parent_id'=>1,'label'=>'B'],['id'=>3,'parent_id'=>null,'label'=>'B']];
check(material_json_term_path($terms,['A','B'])===2&&material_json_term_path($terms,['B'])===3,'hierarchical path');
check(material_json_term_names($terms,2)===['A','B'],'export path');
$raw='{"format":"arzamas-materials","version":1,"materials":[{"key":"example","type":"test_book","title":"Example","body":"Text","body_format":"text","status":"published"}]}';
$parsed=material_json_decode($raw,'2026-12-16');
check($parsed['example']['data']['status']==='draft'&&$parsed['example']['data']['material_date']==='2026-12-16','draft and date defaults');
$review=material_json_decode(str_replace('"status":"published"','"status":"review"',$raw),'2026-12-16');
check($review['example']['data']['status']==='draft'&&$review['example']['requested_status']==='review','review export imports safely as draft');
try{material_json_decode(str_replace('"version":1','"version":2',$raw),'2026-12-16');check(false,'version');}catch(InvalidArgumentException $e){check(true,'version rejected');}
if(isset($argv[1])){
    if(!class_exists('DOMDocument')){fwrite(STDERR,"SKIP: PHP DOM is required for HTML package.\n");exit(2);}
    $p=material_json_decode(file_get_contents($argv[1]),date('Y-m-d'));check(count($p)>0,'package decoded');
}

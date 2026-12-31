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
function rejects(callable $fn,string $message,string $label): void {
    try{$fn();check(false,$label);}catch(InvalidArgumentException $e){check(str_contains($e->getMessage(),$message),$label);}
}
$first=['name'=>'first.json','raw'=>$raw];
$second=['name'=>'second.json','raw'=>str_replace(['"example"','"Example"'],['"other"','"Other"'],$raw)];
$batch=material_json_batch([$first,$second],'2026-12-16');
check(array_keys($batch['input'])===['example','other']&&str_contains($batch['sources']['other'],'second.json'),'two files merged with source labels');
check(material_json_batch([$first],'2026-12-16')['input']===$parsed,'single file compatibility');
rejects(fn()=>material_json_batch([$first,$first],'2026-12-16'),'Повтор ключа example','cross-file duplicate key');
rejects(fn()=>material_json_batch([$first,['name'=>'broken.json','raw'=>'{']],'2026-12-16'),'broken.json','malformed second file identified');
rejects(fn()=>material_json_batch(array_fill(0,11,$first),'2026-12-16'),'10 JSON','file count limit');
rejects(fn()=>material_json_batch([$first,['name'=>'large.json','raw'=>str_repeat(' ',MATERIAL_JSON_BYTES+1)]],'2026-12-16'),'16 МиБ','per-file size limit');
$upload=['name'=>['first.json','second.json'],'error'=>[UPLOAD_ERR_OK,UPLOAD_ERR_OK],'tmp_name'=>['/tmp/a','/tmp/b'],'size'=>[100,200]];
check(count(material_json_upload_list($upload,2))===2,'upload list accepted');
check(count(material_json_upload_list(['name'=>'first.json','error'=>UPLOAD_ERR_OK,'tmp_name'=>'/tmp/a','size'=>100],1))===1,'legacy scalar upload accepted');
rejects(fn()=>material_json_upload_list($upload,3),'не все','truncated upload rejected');
$failed=$upload;$failed['error'][1]=UPLOAD_ERR_PARTIAL;
rejects(fn()=>material_json_upload_list($failed,2),'Файл №2','partial upload rejected');
$oversize=['name'=>['1','2','3'],'error'=>[0,0,0],'tmp_name'=>['a','b','c'],'size'=>[MATERIAL_JSON_BYTES,MATERIAL_JSON_BYTES,1]];
rejects(fn()=>material_json_upload_list($oversize,3),'32 МиБ','aggregate size limit');
$reports=material_json_batch_report($batch['files'],['rows'=>[
    'example'=>['existing'=>null,'values'=>[1=>'v'],'refs'=>[2=>['other']],'terms'=>[3]],
    'other'=>['existing'=>5,'values'=>[],'refs'=>[],'terms'=>[]]
]]);
check($reports[0]['new']===1&&$reports[0]['fields']===2&&$reports[0]['terms']===1&&$reports[0]['references']===1&&$reports[1]['skipped']===1,'per-file report totals');

$archiveRow=['key'=>'retained_demo','type'=>'page','title'=>'Retained','body'=>'Example','body_format'=>'text','retained_taxonomy'=>['archived'=>[['Old']]]];
$archiveDoc=json_encode(['format'=>'arzamas-materials','version'=>1,'materials'=>[$archiveRow]],JSON_THROW_ON_ERROR);
$decodedArchive=material_json_decode($archiveDoc,'2026-12-31');
check($decodedArchive['retained_demo']['retained_taxonomy']===['archived'=>[['Old']]],'retained taxonomy decoded without data loss');

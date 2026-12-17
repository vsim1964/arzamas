<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/taxonomy/exchange.php';
function check(bool $ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$input=taxonomy_json_decode(file_get_contents(__DIR__.'/../docs/example-taxonomy.json'));
check(count($input)===2,'two vocabularies');
$key=static fn(string $s):string=>strtolower($s);
$p=taxonomy_json_plan_terms($input[0]['terms'],[],$key);
check(count($p)===4&&$p[2]['parent']===1&&$p[2]['depth']===2,'three levels');
$existing=[['id'=>11,'parent_id'=>null,'label'=>'Техника','description'=>'old','weight'=>5],
 ['id'=>12,'parent_id'=>11,'label'=>'Механика','description'=>'','weight'=>10]];
$p=taxonomy_json_plan_terms($input[0]['terms'],$existing,$key);
check($p[0]['id']===11&&$p[0]['different']&&$p[1]['id']===12&&$p[2]['id']===null,'keep existing and add child');
$export=taxonomy_json_export_terms($existing,$key);
check($export[0]['children'][0]['name']==='Механика'&&$export[0]['weight']===5,'export tree');
$bad=$input[0]['terms'];$bad[]=$bad[0];
try{taxonomy_json_plan_terms($bad,[],$key);check(false,'duplicate');}catch(InvalidArgumentException $e){check(true,'duplicate rejected');}
foreach(['{','{"format":"arzamas-taxonomy","version":2,"vocabularies":[]}','{"format":"arzamas-taxonomy","version":1,"vocabularies":{}}'] as $raw){
 try{taxonomy_json_decode($raw);check(false,'invalid document');}catch(InvalidArgumentException $e){check(true,'invalid document rejected');}
}
$dup=$existing;$dup[]=['id'=>13,'parent_id'=>null,'label'=>'Техника','description'=>'','weight'=>20];
try{taxonomy_json_plan_terms($input[0]['terms'],$dup,$key);check(false,'ambiguous match');}catch(InvalidArgumentException $e){check(true,'ambiguous match rejected');}
try{taxonomy_json_export_terms($dup,$key);check(false,'ambiguous export');}catch(InvalidArgumentException $e){check(true,'ambiguous export rejected');}

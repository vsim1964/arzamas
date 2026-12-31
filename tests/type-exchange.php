<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/types/exchange.php';
function check(bool $ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$input=type_json_decode(file_get_contents(__DIR__.'/fixtures/content-types.json'));
check(count($input)===2,'two types');
check(array_sum(array_map(fn($t)=>count($t['fields']),$input))===3,'three fields');
$s=['types'=>[],'vocabs'=>[],'fields'=>[],'refs'=>[],'bindings'=>[],'settings'=>[]];
foreach($input['test_book']['vocabularies'] as $i=>$v){$s['vocabs'][]=['id'=>$i+1,'machine_name'=>$v];}
$p=type_json_plan($input,$s);
check($p['counts']['types_new']===2&&$p['counts']['fields_new']===3&&$p['counts']['bindings_new']===2,'new configuration');
check($input['test_book']['fields']['editor']['multiple']===false&&$input['test_book']['fields']['authors']['multiple']===true,'reference cardinality');
$s['types'][]=['id'=>1,'machine_name'=>'test_book','label'=>'Книга','description'=>''];
$s['fields'][]=['id'=>1,'type_id'=>1,'machine_name'=>'summary','label'=>'Аннотация','field_type'=>'textarea','required_flag'=>0,'public_flag'=>1,'weight'=>30,'options_json'=>'[]','help_text'=>''];
$p=type_json_plan($input,$s);
check($p['counts']['types_kept']===1&&$p['counts']['fields_kept']===1&&$p['counts']['fields_new']===2,'add only');
$s['fields'][0]['field_type']='text';
try{type_json_plan($input,$s);check(false,'incompatible field');}catch(InvalidArgumentException $e){check(true,'incompatible field rejected');}
$s['fields']=[];$s['vocabs']=[];
try{type_json_plan($input,$s);check(false,'missing vocabulary');}catch(InvalidArgumentException $e){check(true,'missing vocabulary rejected');}
foreach(['{','{"format":"wrong","version":1,"types":[]}','{"format":"arzamas-content-types","version":1,"types":{}}'] as $raw){
 try{type_json_decode($raw);check(false,'invalid document');}catch(InvalidArgumentException $e){check(true,'invalid document rejected');}
}

check($input['test_book']['display']['taxonomy_editor']===true,'legacy JSON defaults to visible taxonomy');
$s['settings']['type_taxonomy_editor_hidden_1']='1';
$catalog=type_json_catalog($s);
check($catalog['types']['test_book']['display']['taxonomy_editor']===false,'hidden taxonomy exported');
$raw=json_decode(file_get_contents(__DIR__.'/fixtures/content-types.json'));
$raw->types[0]->display=(object)['taxonomy_editor'=>false];
$decoded=type_json_decode(json_encode($raw));
check($decoded[array_key_first($decoded)]['display']['taxonomy_editor']===false,'hidden taxonomy imported');

$raw->types[0]->display->hidden_vocabularies=[$raw->types[0]->vocabularies[0]];
$decoded=type_json_decode(json_encode($raw));
check($decoded['test_book']['display']['hidden_vocabularies']===$raw->types[0]->display->hidden_vocabularies,'individual hidden vocabulary JSON decoded');
$s['vocabs']=[['id'=>8,'machine_name'=>$raw->types[0]->vocabularies[0]]];
$s['bindings']=[['type_id'=>1,'vocabulary_id'=>8]];
$s['settings']['type_taxonomy_hidden_1_8']='1';
check(type_json_catalog($s)['types']['test_book']['display']['hidden_vocabularies']===$raw->types[0]->display->hidden_vocabularies,'individual hidden vocabulary serialized by machine name');

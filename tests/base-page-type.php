<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/migrations.php';
function page_type_check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
$raw='{"home":"alphabetical","scope":"selected","types":["material","book"],"labels":{"material":"Страницы","book":"Книги"}}';
$out=json_decode(migration_page_catalog($raw),true,32,JSON_THROW_ON_ERROR);
page_type_check($out['types']===['page','book']&&$out['labels']===['book'=>'Книги','page'=>'Страницы'],'catalog preserves other types and labels');
page_type_check($out['home']==='alphabetical'&&$out['scope']==='selected','catalog preserves mode');
page_type_check(migration_page_catalog(migration_page_catalog($raw))===migration_page_catalog($raw),'catalog conversion is idempotent');
try{migration_page_catalog('{');throw new RuntimeException('Invalid JSON accepted');}catch(JsonException $e){echo "PASS: invalid JSON rejected\n";}

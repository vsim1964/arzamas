<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
function verify_block(bool $ok,string $name): void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
verify_block(count(block_registry())===49,'49 registered built-in kinds');
foreach(['material_summary','material_date','material_author','material_updated','material_status','material_field','material_toc'] as $kind){verify_block(block_context_kind($kind)==='material','registered '.$kind);}
$d=block_definition_normalize(array_replace(block_definition_defaults(),['label'=>'Search','kind'=>'search','body'=>'irrelevant']),[],[]);
verify_block($d['body']===''&&!isset($d['region']),'system definition independent of placement');
$d=block_definition_normalize(array_replace(block_definition_defaults(),['label'=>'Text','body'=>'<script>text</script>']),[],[]);
verify_block($d['body']==='<script>text</script>','plain text kept for escaped output');
$a=placement_normalize(array_replace(placement_defaults(),['region'=>'left','page_scope'=>'home']),[]);
$b=placement_normalize(array_replace(placement_defaults(),['region'=>'right','page_scope'=>'section','page_key'=>'7']),[]);
verify_block(block_matches(array_replace($a,['block_enabled'=>1]),['scope'=>'home']),'first placement');
verify_block(block_matches(array_replace($b,['block_enabled'=>1]),['scope'=>'section','key'=>'7']),'second placement');
verify_block(!block_matches(array_replace($b,['block_enabled'=>0]),['scope'=>'section','key'=>'7']),'globally disabled block');
verify_block(!block_matches($b,['scope'=>'section','key'=>'8']),'placement scope');
$old=array_replace(block_defaults(),['id'=>12,'region'=>'material_sidebar','weight'=>40,'page_scope'=>'material','page_key'=>'5','material_type_id'=>2,'enabled'=>0,'show_title'=>0]);
$p=block_legacy_placement($old);
verify_block($p['block_id']===12&&$p['id']===12&&$p['region']==='material_sidebar'&&$p['weight']===40&&$p['show_title']===0&&$p['material_type_id']===2&&$p['page_key']==='5','migration preserves old placement');
verify_block(!block_matches(array_replace($p,['block_enabled'=>$old['enabled']]),['scope'=>'material','key'=>'5','type_id'=>2]),'migration preserves disabled state');
try{placement_normalize(array_replace(placement_defaults(),['region'=>'material_sidebar','page_scope'=>'search']),[]);verify_block(false,'incompatible region');}catch(InvalidArgumentException $e){verify_block(true,'incompatible region rejected');}

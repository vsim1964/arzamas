<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('CMS_ROOT',dirname(__DIR__));
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/themes/model.php';
require __DIR__.'/../modules/site/view.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
require __DIR__.'/../modules/blocks/context.php';
function verify_context(bool $ok,string $name): void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
$_SERVER['SCRIPT_NAME']='/CMS/index.php';
$m=['scope'=>'material','key'=>'7','type_id'=>2,'source'=>['kind'=>'material','row'=>['id'=>7,'status'=>'published','title'=>'A < B'],'fields'=>[]]];
$v=['scope'=>'vocabulary','key'=>'4','source'=>['kind'=>'vocabulary','row'=>['id'=>4,'label'=>'Словарь','description'=>'<script>'],'terms'=>[['id'=>8,'label'=>'Термин','depth'=>0]]]];
$t=['scope'=>'term','key'=>'8','source'=>['kind'=>'term','row'=>['id'=>8,'label'=>'Термин','description'=>'','vocabulary_id'=>4,'vocabulary_label'=>'Словарь'],'children'=>[],'materials'=>[],'page'=>1]];
$contexts=['material'=>$m,'vocabulary'=>$v,'term'=>$t];
$kinds=array_filter(block_registry(),static fn($d)=>isset($d['context']));
verify_context(count($kinds)===24&&count(block_registry())===45,'24 contextual kinds, 45 built-in kinds');
foreach($kinds as $kind=>$def){
    verify_context(strlen($kind)<=24,'schema capacity '.$kind);
    foreach($contexts as $name=>$context){verify_context(block_context_available($kind,$context)===($name===$def['context']),$kind.' / '.$name);}
    verify_context(!block_context_available($kind,['scope'=>'search']),'no context '.$kind);
}
$home=['scope'=>'home','material_page'=>true,'source'=>$m['source']];
verify_context(block_context_available('material_title',$home),'home with material');
verify_context(!block_context_available('material_title',['scope'=>'home','source'=>$m['source']]),'home without material flag');
$draft=$m;$draft['source']['row']['status']='draft';
verify_context(!block_context_available('material_text',$draft),'draft rejected');
$review=$m;$review['source']['row']['status']='review';
verify_context(!block_context_available('material_title',$review),'review rejected');
verify_context(!block_context_available('material_title',array_replace($m,['key'=>'9'])),'mismatched object rejected');
verify_context(block_context_scope_compatible('material_title','all')&&block_context_scope_compatible('material_title','home')&&!block_context_scope_compatible('term_title','material'),'placement scopes');
$b=array_replace(block_defaults(),['kind'=>'material_title','region'=>'left','page_scope'=>'material','material_type_id'=>2,'page_key'=>'7']);
verify_context(block_matches($b,$m)&&!block_matches($b,$draft)&&!block_matches($b,$home),'visibility and source combined');
function context_html(string $kind,array $context): string{ob_start();render_context_block(['kind'=>$kind],$context);return (string)ob_get_clean();}
verify_context(context_html('material_title',$m)==='<h2 class="context-object-title">A &lt; B</h2>','escaped title');
verify_context(context_html('material_title',$draft)==='','no draft output');
verify_context(context_html('material_subtitle',$m)===''&&context_html('term_children',$t)===''&&context_html('term_materials',$t)==='','empty values omit output');
verify_context(str_contains(context_html('vocabulary_description',$v),'&lt;script&gt;'),'escaped description');
verify_context(str_contains(context_html('vocabulary_terms',$v),'/CMS/term.php?id=8'),'term link');
verify_context(str_contains(context_html('term_path',$t),'/CMS/vocabulary.php?id=4'),'term path');
$fields=[['machine_name'=>'subtitle','field_type'=>'text','field_value'=>'Sub'],['field_type'=>'entity_reference','links'=>[]],['machine_name'=>'definition','field_type'=>'textarea','field_value'=>'Definition']];
$parts=context_material_fields($fields);
verify_context($parts['subtitle']==='Sub'&&count($parts['links'])===1&&count($parts['info'])===1,'shared field partition');

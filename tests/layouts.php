<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
require __DIR__.'/../modules/blocks/layout.php';
function verify_layout(bool $ok,string $msg): void{if(!$ok){fwrite(STDERR,"FAIL: $msg\n");exit(1);}echo "OK: $msg\n";}
$library=[['id'=>1,'kind'=>'material_title','label'=>'Title','enabled'=>1],['id'=>2,'kind'=>'material_text','label'=>'Body','enabled'=>1],['id'=>3,'kind'=>'search','label'=>'Search','enabled'=>1]];
$raw=[['block_id'=>'1','region'=>'page_header','weight'=>'10','enabled'=>'1'],['block_id'=>'2','region'=>'content','weight'=>'20','enabled'=>'1'],['block_id'=>'3','region'=>'right','weight'=>'10','enabled'=>'1']];
$d=layout_normalize('material','blocks',$raw,$library);
layout_validate_active('material',$d,$library);
verify_layout(layout_decode(json_encode($d))===$d,'round trip');
verify_layout(count(layout_regions())===9,'universal regions');
verify_layout(layout_key('material','draft')!==layout_key('material','active'),'independent draft and active keys');
verify_layout(layout_reference_counts([layout_key('material','draft')=>json_encode($d),layout_key('material','active')=>json_encode($d)])[1]===2,'reference count');
foreach(page_registry() as $scope=>$def){verify_layout(isset(layout_modes($scope)['native']),'native '.$scope);}
try{layout_validate_active('material',array_replace($d,['items'=>[$d['items'][0]]]),$library);verify_layout(false,'missing required block');}catch(InvalidArgumentException $e){verify_layout(true,'missing required block rejected');}
try{layout_normalize('search','native',$raw,$library);verify_layout(false,'wrong context');}catch(InvalidArgumentException $e){verify_layout(true,'wrong context rejected');}
$raw[2]['remove']='1';verify_layout(count(layout_normalize('material','blocks',$raw,$library)['items'])===2,'remove placement only');

verify_layout(layout_render_complete('material',['material_title'=>1,'material_text'=>1]),'mandatory content rendered');
verify_layout(!layout_render_complete('material',['material_title'=>1]),'failed renderer requires fallback');
verify_layout(!layout_render_complete('material',['material_title'=>2,'material_text'=>1]),'duplicate mandatory renderer requires fallback');

verify_layout(layout_key('material','active','type',2)==='layout_material_type_2_active','type key');
verify_layout(layout_key('view','draft','page',42)==='layout_view_page_42_draft','view stable ID');
verify_layout(layout_parse_key('layout_material_active')===['scope'=>'material','level'=>'scope','id'=>0,'stage'=>'active'],'legacy key');
verify_layout(layout_parse_key('layout_view_page_42_draft')===['scope'=>'view','level'=>'page','id'=>42,'stage'=>'draft'],'individual key');
verify_layout(layout_parse_key('layout_home_page_1_active')===null,'singleton rejects separate instance');
verify_layout(layout_chain('material',7,2)===[['level'=>'page','id'=>7],['level'=>'type','id'=>2],['level'=>'scope','id'=>0]],'material priority');
verify_layout(layout_chain('view',42,2)===[['level'=>'page','id'=>42],['level'=>'scope','id'=>0]],'view priority');
verify_layout(layout_chain('home',7,2)===[['level'=>'scope','id'=>0]],'home independent');
verify_layout(page_target_context('view',42,'renamed')['page_id']===42,'stable public view context');
$chain=layout_chain('material',7,2);
$base=layout_key('material','active');$typeKey=layout_key('material','active','type',2);$pageKey=layout_key('material','active','page',7);
$draftKey=layout_key('material','draft','page',7);
$settings=[$base=>json_encode($d),$typeKey=>json_encode($d),$draftKey=>json_encode($d)];
verify_layout(layout_candidates('material',$chain,$settings,$library)[0]['level']==='type','draft does not override');
$settings[$pageKey]=json_encode($d);
verify_layout(array_column(layout_candidates('material',$chain,$settings,$library),'level')===['page','type','scope'],'published priority');
$settings[$pageKey]='{invalid';
verify_layout(layout_candidates('material',$chain,$settings,$library)[0]['level']==='type','corrupt override falls back');
$settings[$pageKey]='';
verify_layout(layout_candidates('material',$chain,$settings,$library)[0]['level']==='type','reset inherits type');
$settings[$typeKey]='';
verify_layout(layout_candidates('material',$chain,$settings,$library)[0]['level']==='scope','reset inherits page type');
verify_layout(layout_reference_counts($settings)[1]===2,'individual draft protects library references');
verify_layout(count(layout_configured_targets($settings))===1,'stored draft listed');

foreach(['material','section','vocabulary','term','view'] as $scope){
    $key=layout_key($scope,'active','page',18);
    verify_layout(layout_parse_key($key)['id']===18,'individual key '.$scope);
}
$disabled=$library;$disabled[0]['enabled']=0;
verify_layout(layout_candidates('material',$chain,[$base=>json_encode($d)],$disabled)===[],'disabled mandatory block rejected');
verify_layout(layout_chain('material',7,3)[1]['id']===3,'changed material type updates parent');

$homeLibrary=array_merge($library,[['id'=>4,'kind'=>'page_home_main','label'=>'Main','enabled'=>1]]);
$home=$d;$home['items'][]=['block_id'=>4,'region'=>'content','weight'=>10,'enabled'=>true,'show_title'=>false];
layout_validate_active('home',$home,$homeLibrary);
verify_layout(layout_render_complete('home',['material_title'=>1,'material_text'=>1]),'home material source uses individual blocks');
verify_layout(layout_render_complete('home',['page_home_main'=>1]),'home listing uses main block');
verify_layout(!layout_render_complete('home',['material_title'=>1]),'incomplete home material falls back');
verify_layout(!block_context_available('page_home_main',['scope'=>'home','layout_mode'=>'blocks','material_page'=>true,'layout_has_material_parts'=>true,'main_renderer'=>static function(){}]),'no duplicate main block on material home');

verify_layout(layout_appearance($d)==='theme','old configuration retains theme');
foreach(['unified','cards','theme'] as $appearance){
    $styled=layout_with_appearance($d,$appearance);
    verify_layout(layout_appearance(layout_decode(json_encode($styled)))===$appearance&&$styled['items']===$d['items']&&$styled['mode']===$d['mode'],'independent appearance '.$appearance);
    verify_layout(layout_candidate_rows(['layout'=>$styled,'level'=>'type','id'=>2],$library)['appearance']===$appearance,'resolved appearance '.$appearance);
    verify_layout(layout_appearance(layout_normalize('material','blocks',array_slice($raw,0,2),$library,$appearance))===$appearance,'editor normalization '.$appearance);
}
foreach([null,false,[], 'invalid','../../bad'] as $invalid){
    try{layout_decode(json_encode(array_replace($d,['appearance'=>$invalid])));verify_layout(false,'invalid appearance');}catch(InvalidArgumentException $e){verify_layout(true,'invalid appearance rejected');}
}

verify_layout(layout_source_label(null,'material')==='Встроенная компоновка','built-in fallback label');
verify_layout(layout_source_label(['level'=>'scope','id'=>0],'material')==='Общая компоновка','general layout label');
verify_layout(layout_source_label(['level'=>'page','id'=>7],'material')==='Индивидуальная компоновка','individual layout label');
verify_layout(page_type_labels()['material']==='Страница типа материала','new material page label');

// All preset blocks already exist: no database writes are needed in this test.
$presetLibrary=[];$presetId=0;
foreach(block_registry() as $kind=>$def){$presetLibrary[]=['id'=>++$presetId,'kind'=>$kind,'label'=>$def['label'],'enabled'=>1];}
$preset=layout_preset('material',$presetLibrary);
$presetKinds=[];$presetById=array_column($presetLibrary,'kind','id');
foreach($preset['items'] as $item){$presetKinds[]=$presetById[$item['block_id']];}
verify_layout(!in_array('material_sidebar_image',$presetKinds,true),'new preset omits legacy image block');
verify_layout(isset(block_registry()['material_sidebar_image']),'existing legacy block type remains supported');
layout_validate_active('material',$preset,$presetLibrary);

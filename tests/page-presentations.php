<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
require __DIR__.'/../modules/blocks/layout.php';
require __DIR__.'/../modules/site/page-presentations.php';
function pvtest(bool $ok,string $label): void{if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
pvtest(count(page_presentation_registry())===10,'ten presentations');
pvtest(count(page_main_block_types())===6,'six source types');
foreach(page_presentation_registry() as $scope=>$def){
    pvtest(isset(layout_modes($scope)['blocks'])&&count($def['required'])>0,$scope.' full mode');
    foreach($def['required'] as $kind){pvtest(isset(block_registry()[$kind]),$kind.' registered');}
    $main=page_main_block_kind($scope);if($main){
        $ctx=['scope'=>$scope,'layout_mode'=>'blocks','main_renderer'=>static function(array $c):void{}];
        pvtest(block_context_available($main,$ctx),$scope.' main source available');
        pvtest(!block_context_available($main,array_replace($ctx,['layout_mode'=>'native'])),$scope.' no duplicate native');
        pvtest(!block_context_available($main,['scope'=>$scope,'layout_mode'=>'blocks']),$scope.' no untrusted source');
    }
}
$t=page_presentation_parse_target('material:type:5');
pvtest($t===['scope'=>'material','level'=>'type','id'=>5],'parse type');
pvtest(page_presentation_matches($t,['scope'=>'material','page_id'=>9,'type_id'=>5]),'matches inheritance');
pvtest(!page_presentation_matches($t,['scope'=>'material','page_id'=>9,'type_id'=>6]),'reject wrong type');
pvtest(page_presentation_parse_target('home:page:9')===null,'singleton validation');
$lib=[['id'=>1,'kind'=>'page_search_main','label'=>'Search','enabled'=>1]];
$d=['mode'=>'blocks','items'=>[['block_id'=>1,'region'=>'content','weight'=>10,'enabled'=>true,'show_title'=>false]]];
layout_validate_active('search',$d,$lib);
$settings=[layout_key('search','draft')=>json_encode($d)];
$c=page_presentation_preview_candidate(['scope'=>'search','level'=>'scope','id'=>0],['scope'=>'search'],$settings,$lib);
pvtest($c['mode']==='blocks'&&count($c['rows'])===1,'preview draft resolved');
try{page_presentation_preview_candidate(['scope'=>'search','level'=>'scope','id'=>0],['scope'=>'catalog'],$settings,$lib);pvtest(false,'mismatch');}catch(InvalidArgumentException $e){pvtest(true,'mismatched preview rejected');}
try{layout_validate_active('search',['mode'=>'blocks','items'=>[]],$lib);pvtest(false,'missing source');}catch(InvalidArgumentException $e){pvtest(true,'missing source rejected');}
pvtest(layout_render_complete('search',['page_search_main'=>1]),'mandatory renderer');

// Isolated type lookup for resolver labels; no database is required.
function content_type(int $id): ?array{return $id===5?['id'=>5,'label'=>'Лонгрид']:null;}
$layoutFixture=json_encode(layout_defaults());
$materialGeneral=layout_key('material','active');
$materialType=layout_key('material','active','type',5);
pvtest(page_presentation_status([],'material',[],'type',5)==='Встроенная компоновка','type falls back to built-in');
pvtest(page_presentation_status([$materialGeneral=>$layoutFixture],'material',[],'type',5)==='Общая компоновка','type inherits general');
pvtest(page_presentation_status([$materialGeneral=>$layoutFixture,$materialType=>$layoutFixture],'material',[],'type',5)==='Компоновка типа «Лонгрид»','type has its own configuration');
pvtest(page_presentation_status([$materialGeneral=>$layoutFixture,$materialType=>'{broken'],'material',[],'type',5)==='Общая компоновка','unusable type falls back to general');

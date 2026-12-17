<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
function verify_region(bool $ok,string $message): void{if(!$ok){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo "OK: $message\n";}
verify_region(count(region_registry())===13&&array_keys(block_regions())===array_keys(region_registry()),'registry and legacy API');
foreach(page_registry() as $scope=>$def){
    $context=['scope'=>$scope];$map=region_empty_map($context);
    verify_region(count($map)===($scope==='material'?13:9),'regions: '.$scope);
    foreach(['page_header','after_content','page_bottom'] as $region){
        $block=array_replace(block_defaults(),['region'=>$region]);
        verify_region(block_matches($block,$context),$scope.' / '.$region);
    }
}
verify_region(region_empty_map([])===[]&&region_empty_map(['scope'=>'unknown'])===[],'no regions without valid public context');
verify_region(count(region_empty_map(['scope'=>'home','material_page'=>true]))===13,'home with material source');
verify_region(!region_scope_compatible('material_body','search')&&region_scope_compatible('material_body','home'),'scope validation');
$b=array_replace(block_defaults(),['region'=>'material_sidebar','page_scope'=>'all']);
verify_region(!block_matches($b,['scope'=>'search'])&&block_matches($b,['scope'=>'material']),'material-only region');
verify_region(region_columns(['left'=>'','right'=>''])===''&&region_columns(['left'=>'L','right'=>'R'])===' has-left has-right','column detection');
ob_start();render_page_region(['page_header'=>''],'page_header','wrap');verify_region(ob_get_clean()==='','empty wrapper omitted');
ob_start();render_page_region(['page_header'=>'<b>Test</b>'],'page_header','wrap');verify_region(ob_get_clean()==='<div class="wrap" data-region="page_header"><b>Test</b></div>','render populated region');

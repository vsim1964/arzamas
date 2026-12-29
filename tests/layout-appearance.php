<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('CMS_ROOT',dirname(__DIR__));
require CMS_ROOT.'/core/http.php';
require CMS_ROOT.'/modules/types/model.php';
require CMS_ROOT.'/modules/blocks/regions.php';
require CMS_ROOT.'/modules/blocks/layout.php';
require CMS_ROOT.'/modules/blocks/options.php';
require CMS_ROOT.'/modules/themes/model.php';
function appearance_test(bool $ok,string $name): void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
function appearance_fixture(string $appearance,string $scope): string
{
    $block=static function(string $id,string $html,string $kind='text',array $style=[]): string{
        $block=['id'=>1,'kind'=>$kind,'show_title'=>false,'options'=>['class'=>'fixture-'.$id]+($style?['style'=>$style]:[])];
        ob_start();require CMS_ROOT.'/themes/base/templates/block.php';$output=ob_get_clean();
        return str_replace('<section class=', '<section id="'.$id.'" class=', $output);
    };
    $alphabet=$block('alphabet','Alphabet');
    $title=$block('title','<h1 class="context-object-title">Title</h1>','material_title');
    $field='<dl class="custom-values"><dt hidden>Подзаголовок</dt><dd class="article-body">Subtitle</dd></dl>';
    $subtitle=$block('subtitle',$field,'material_common_field',['font-family'=>'sans-serif','font-size'=>'20px']);
    $individual=$block('individual',$field,'material_field',['margin'=>'10px 0','border'=>'2px solid #123456']);
    $group=$block('group','<dl class="custom-values"><dt>Field</dt><dd>Value</dd></dl>','material_fields');
    $date=$block('date','Date');
    $regions=['page_header'=>$alphabet.$title.$subtitle.$date,'left'=>$block('left','Left'),'content'=>$block('text','Text').$block('longread','<iframe title="Longread" sandbox="allow-scripts" src="about:blank"></iframe>').$individual.$group,'right'=>$block('right','Right'),'after_content'=>$block('after','After'),'page_bottom'=>$block('bottom','Bottom')];
    $regionParts=['page_header'=>[['kind'=>'alphabet','html'=>$alphabet],['kind'=>'material_title','html'=>$title],['kind'=>'material_common_field','html'=>$subtitle],['kind'=>'material_date','html'=>$date]]];
    $context=['scope'=>$scope,'layout_mode'=>'blocks','layout_appearance'=>$appearance];
    $columns=region_columns($regions);
    $afterContent=static function(){echo '<span id="callback">callback</span>';};
    $afterPage=static function(){echo '<span id="pagecallback">pagecallback</span>';};
    ob_start();require layout_body_template('start',$appearance);require layout_body_template('end',$appearance);return ob_get_clean();
}
if(($argv[1]??'')==='--html'){
    $appearance=$argv[2];$scope=$argv[3];$theme=$argv[4]??'modern';
    echo '<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1"><style>';
    foreach(['assets/css/main.css','themes/base/style.css','themes/'.$theme.'/style.css','assets/css/layout-appearance.css'] as $file){echo file_get_contents(CMS_ROOT.'/'.$file),"\n";}
    echo ':root{--cms-background:#f4f4f0;--cms-surface:#fff;--cms-text:#223333;--cms-site-width:1100px;--cms-radius:12px;--cms-sidebar-width:270px;--cms-font:serif;--cms-heading-font:sans-serif}</style></head><body class="public-theme composed-page theme-'.e($theme).'" data-page-scope="'.e($scope).'" data-layout-appearance="'.e($appearance).'">';
    echo appearance_fixture($appearance,$scope);render_block_styles();echo '</body></html>';exit;
}
foreach(['home','material'] as $scope){
    foreach(['unified','cards','theme'] as $appearance){
        $html=appearance_fixture($appearance,$scope);
        foreach(['alphabet','title','subtitle','date','left','text','longread','individual','group','right','after','bottom','callback','pagecallback'] as $id){appearance_test(substr_count($html,'id="'.$id.'"')===1,"$scope $appearance once $id");}
        appearance_test(str_contains($html,'sandbox="allow-scripts"'),"$scope $appearance retains frame sandbox");
        appearance_test(strpos($html,'id="title"')<strpos($html,'id="subtitle"')&&strpos($html,'id="subtitle"')<strpos($html,'id="date"')&&strpos($html,'id="text"')<strpos($html,'id="longread"'),"$scope $appearance retains ordering");
        appearance_test(str_contains($html,'cms-composition-surface')===($appearance==='unified'),"$scope $appearance correct shell");
        if($appearance==='unified'){appearance_test(strpos($html,'id="alphabet"')<strpos($html,'cms-composition-surface')&&strpos($html,'id="bottom"')>strpos($html,'</main>'),"$scope navigation and page bottom outside shell");}
    }
}

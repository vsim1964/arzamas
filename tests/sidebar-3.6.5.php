<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('CMS_ROOT',getenv('ARZAMAS_TEST_ROOT')?:dirname(__DIR__));
preg_match("/const CMS_VERSION = '([^']+)'/",file_get_contents(CMS_ROOT.'/core/bootstrap.php'),$version);
define('CMS_VERSION',$version[1]);
define('CMS_DISPLAY_VERSION',CMS_VERSION);
define('CMS_NAME','Арзамас');
require CMS_ROOT.'/core/http.php';
require CMS_ROOT.'/modules/blocks/regions.php';
require CMS_ROOT.'/modules/blocks/layout.php';
require CMS_ROOT.'/modules/blocks/options.php';
require CMS_ROOT.'/modules/views/view.php';
/* Only dependencies unrelated to template rendering are stubbed. */
function seo_head(array $seo): void{echo '<title>Тест боковых колонок</title>';}
function render_site_favicon(string $logo): void{}
function theme_stylesheet_versioned_path(string $key): string{return 'site/themes/macrohistory/style.css';}
function render_extension_assets(): void{}
function page_presentation_is_preview(): bool{return false;}
function theme_template(string $slot): string{return CMS_ROOT.'/themes/base/templates/'.$slot.'.php';}
function installed(): bool{return false;}
function sidebar_fixture(string $scope,string $appearance,bool $fallback=false): string{
    $GLOBALS['cms_block_styles']=[];
    $_SERVER['SCRIPT_NAME']='/index.php';
    $state=['key'=>'macrohistory','logo'=>'','site_name'=>'Тестовая энциклопедия'];
    $seo=[];$admin=false;$navUser=null;$themed=true;
    $context=['scope'=>$scope,'layout_mode'=>'blocks','layout_appearance'=>$appearance];
    $catalog=['title'=>['label'=>'Заголовок'],'summary'=>['label'=>'Анонс']];
    $rows=[['id'=>1,'title'=>'Историческая социология','excerpt'=>'Историческая социология изучает развитие общественных институтов, социальных отношений и политических систем…'],['id'=>2,'title'=>'Исторический контекст','excerpt'=>'Совокупность обстоятельств, институтов и представлений определённой эпохи, в которой изучаемое явление приобретает конкретный смысл…'],['id'=>3,'title'=>'Социальная теория','excerpt'=>'Исследовательские подходы к изучению общества и его исторических преобразований…']];
    $make=static function(int $id,string $label,array $columns,array $rows)use($catalog):string{
        ob_start();render_view_results(['format'=>'list','columns'=>$columns],$catalog,$rows);$html=ob_get_clean();
        if($id===6){$html.='<p class="block-more"><a href="#">Открыть массив</a></p>';}
        $block=['id'=>$id,'kind'=>'view','label'=>$label,'show_title'=>true,'options'=>[]];
        ob_start();require CMS_ROOT.'/themes/base/templates/block.php';return ob_get_clean();
    };
    $regions=['header'=>'<div class="site-block"><h1>Энциклопедия исторической социологии</h1></div>','content'=>$make(2,'Персоналии',['title'],$rows),'right'=>$make(6,'Последние материалы',['title','summary'],$rows)];
    $regionParts=[];$columns=region_columns($regions);$afterContent=null;$afterPage=null;
    ob_start();
    if($fallback){require CMS_ROOT.'/themes/base/templates/page-start.php';require CMS_ROOT.'/themes/base/templates/page-end.php';}
    else{require CMS_ROOT.'/themes/base/templates/layout-start.php';require CMS_ROOT.'/themes/base/templates/layout-end.php';}
    return ob_get_clean();
}
if(($argv[1]??'')==='--html'){echo sidebar_fixture($argv[2]??'view',$argv[3]??'theme',($argv[4]??'')==='fallback');exit;}
foreach(['view','term','search','home','material','section','vocabulary'] as $scope){
    foreach(['theme','cards','unified'] as $mode){
        $html=sidebar_fixture($scope,$mode);
        if(substr_count($html,'assets/css/layout-appearance.css?v='.CMS_VERSION)!==1||strpos($html,'theme-css.php')>strpos($html,'assets/css/layout-appearance.css')||!str_contains($html,'data-block-id="6"')){throw new RuntimeException("$scope/$mode: missing public CSS or sidebar");}
        echo "PASS: $scope/$mode stylesheet and rendered list\n";
    }
}
$html=sidebar_fixture('view','theme',true);
if(substr_count($html,'assets/css/layout-appearance.css?v='.CMS_VERSION)!==1){throw new RuntimeException('Missing fallback public stylesheet');}
echo "PASS: fallback public stylesheet\n";

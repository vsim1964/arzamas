<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{
    if(!materials_ready()){not_found();}
    $settings=site_settings();$types=content_types();
    $letter=page_catalog_filter(is_string($_GET['letter']??null)?$_GET['letter']:'');
    $raw=$_GET['type']??'0';$typeFilter=material_id($raw);
    if($raw!=='0'&&$raw!==0&&!$typeFilter){not_found();}
    $selectedType=$typeFilter?content_type($typeFilter):null;
    if($typeFilter&&!$selectedType){not_found();}
    $page=max(1,min(100000,material_id($_GET['page']??'1')));
    $items=page_catalog_rows($letter,$typeFilter,$page,$settings,$types);
    if($page>1&&!$items){not_found();}
    $sectionTitle=page_catalog_title($selectedType,$settings,$types);
    $context=page_target_context($typeFilter?'section':'catalog',$typeFilter)+['catalog_listing'=>true,'catalog_type_id'=>$typeFilter,'catalog_letter'=>$letter,'seo_filtered'=>$letter!=='','seo_page'=>$page,'seo_description'=>$selectedType['description']??''];
}catch(Throwable $error){unavailable($error);}
$context['main_renderer']=page_main_renderer('catalog',compact('settings','types','letter','typeFilter','selectedType','page','items','sectionTitle'));
page_start($sectionTitle,false,$context);
if(!layout_replaces_content()){require theme_template('catalog');}
page_end();

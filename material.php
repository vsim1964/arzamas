<?php
declare(strict_types=1);
require_once __DIR__ . '/core/bootstrap.php';
require_installation();
try {
    $row = materials_ready() ? material_find(material_id($_GET['id'] ?? ''), true) : null;
    if (!$row) {
        not_found();
    }
    if(($_GET['longread_frame']??'')==='1'){
        if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)){http_response_code(405);exit;}
        if(site_maintenance_active()){http_response_code(503);header('Retry-After: 300');exit;}
        $document=rich_record((int)$row['id'])['longread']??null;
        if($document===null){not_found();}
        longread_frame_output($document);
    }
    $document=rich_record((int)$row['id'])['longread']??null;
    $type = content_type_for_material((int)$row['id']);
    $fields = public_field_values((int)$row['id']);
    $terms = material_terms((int)$row['id']);
    $relatedPage=max(1,min(100000,material_id($_GET['related_page']??'1')));
    $related=public_reverse_references((int)$row['id'],$relatedPage);
    $pageUser=material_page_user();
} catch (Throwable $error) {
    unavailable($error);
}
$context=!empty($GLOBALS['cms_home_dispatch'])?page_target_context('home')+['material_page'=>true]:page_target_context('material',(int)$row['id'])+['type_id'=>(int)($type['id']??0)];
$context['source']=['kind'=>'material','row'=>$row,'type'=>$type,'fields'=>$fields,'terms'=>$terms,'related'=>$related,'related_page'=>$relatedPage];
if($context['scope']==='home'){$context['main_renderer']=page_main_renderer('material',compact('row','type','fields','terms','related','relatedPage','pageUser'));}
$full=($_GET['longread_full']??'')==='1';
if($document!==null&&($full||$document['mode']==='standalone')&&$context['scope']!=='home'&&!page_presentation_is_preview()&&!site_maintenance_active()){
    $settings=seo_settings();
    if(!$full){seo_redirect_duplicate($context,$settings);}
    $meta=seo_metadata($row['title'],theme_public_state()['site_name'],$context,$settings,true);
    if($full){$meta['noindex']=true;header('X-Robots-Tag: noindex, follow');}
    if(!$full&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'){material_record_view((int)$row['id']);}
    render_longread_full($row,$meta,false,$pageUser);
}
page_start($row['title'],false,$context);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&!page_presentation_is_preview()){material_record_view((int)$row['id']);}
if(!layout_replaces_content()){require theme_template('material');}
page_end(null,static function() use($pageUser,$row,$type): void{
    if(!page_presentation_is_preview()){render_material_actions($pageUser,$row,(int)($type['id']??0));}
    echo '<script src="'.e(url('assets/js/image-viewer.js?v='.CMS_VERSION)).'" defer></script>';
});

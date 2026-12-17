<?php
declare(strict_types=1);
require_once __DIR__ . '/core/bootstrap.php';
require_installation();
try {
    $row = materials_ready() ? material_find(material_id($_GET['id'] ?? ''), true) : null;
    if (!$row) {
        not_found();
    }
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
page_start($row['title'],false,$context);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&!page_presentation_is_preview()){material_record_view((int)$row['id']);}
if(!layout_replaces_content()){require theme_template('material');}
page_end(null,static function() use($pageUser,$row,$type): void{
    if(!page_presentation_is_preview()){render_material_actions($pageUser,$row,(int)($type['id']??0));}
    echo '<script src="'.e(url('assets/js/image-viewer.js?v='.CMS_VERSION)).'" defer></script>';
});

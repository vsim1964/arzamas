<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
 $user=require_material_access();if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=material_find($id);$type=$row?content_type_for_material($id):null;
 if(!$row||!$type||!material_can_read($user,$row,(int)$type['id'])){not_found();}
 $document=rich_record($id)['longread']??null;
 if(($_GET['longread_frame']??'')==='1'){
    if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)){http_response_code(405);exit;}
    if($document===null){not_found();}
    longread_frame_output($document);
 }
 if(($_GET['longread_full']??'')==='1'&&$document!==null){
    header('X-Robots-Tag: noindex, nofollow');
    render_longread_full($row,seo_metadata($row['title'],CMS_NAME,[],[],false),true,$user);
 }
 $fields=public_field_values($id);$terms=material_terms($id);$related=[];$relatedPage=1;
}catch(Throwable $error){unavailable($error);}
$GLOBALS['cms_longread_admin_preview']=true;
page_start('Предпросмотр материала',true);
?><p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a> · Предпросмотр (публичные поля)</p><?php
require theme_template('material');
render_material_actions($user,$row,(int)$type['id']);
echo '<script src="'.e(url('assets/js/image-viewer.js?v='.CMS_VERSION)).'" defer></script>';
page_end();

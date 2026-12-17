<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/types/exchange.php';
try{
    require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    $id=null;if(isset($_GET['id'])){$id=material_id($_GET['id']);if(!$id){not_found();}}
    $json=type_json_export(database(),$id);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="arzamas-content-types'.($id===null?'':'-'.$id).'.json"');
    header('Cache-Control: no-store');echo $json;
}catch(InvalidArgumentException $e){
    http_response_code(400);page_start('Экспорт типов материалов',true);
    echo '<p class="notice error">'.e($e->getMessage()).'</p><p><a href="'.e(url('admin/types.php')).'">Типы материалов</a></p>';page_end();
}catch(Throwable $e){unavailable($e);}

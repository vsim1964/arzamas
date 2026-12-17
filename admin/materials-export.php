<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $id=null;if(isset($_GET['id'])){$id=material_id($_GET['id']);if(!$id){not_found();}}
    $json=material_json_export(database(),$id);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="arzamas-materials'.($id===null?'':'-'.$id).'.json"');
    header('Cache-Control: no-store');echo $json;
}catch(InvalidArgumentException $e){
    http_response_code(400);page_start('Экспорт материалов',true);
    echo '<p class="notice error">'.e($e->getMessage()).'</p><p><a href="'.e(url('admin/materials.php')).'">Материалы</a></p>';page_end();
}catch(Throwable $e){unavailable($e);}

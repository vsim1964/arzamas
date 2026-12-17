<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/taxonomy/exchange.php';
try{
    require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
    $id=null;
    if(isset($_GET['vocab'])){$id=material_id($_GET['vocab']);if(!$id){not_found();}}
    $json=taxonomy_json_export(database(),$id);
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="arzamas-taxonomy'.($id===null?'':'-'.$id).'.json"');
    header('Cache-Control: no-store');
    echo $json;
}catch(InvalidArgumentException $error){
    http_response_code(400);page_start('Экспорт таксономии',true);
    echo '<p class="notice error">'.e($error->getMessage()).'</p><p><a href="'.e(url('admin/taxonomy.php')).'">Таксономия</a></p>';page_end();
}catch(Throwable $error){unavailable($error);}

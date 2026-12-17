<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
$id=0;$errorMessage='';$returnPath=null;
try{
    require_material_access();
    if(!materials_ready()){redirect('admin/');}
    verify_csrf();
    if(post_string('return_catalog')==='1'){$returnPath=material_catalog_return_path(post_string('catalog_query'));}
    $id=material_id(post_string('id'));
    $status=post_string('status');
    if(!$id){not_found();}
    material_change_status($id,$status);
    if($returnPath!==null){$_SESSION['material_catalog_notice']=['message'=>material_status_message($status).'.','error'=>false];redirect($returnPath.'#material-'.$id);}
    redirect(material_display_path($id,$status));
}catch(OutOfBoundsException $error){if($returnPath!==null){$_SESSION['material_catalog_notice']=['message'=>'Материал не найден.','error'=>true];redirect($returnPath);}not_found();}
catch(DomainException $error){if($returnPath!==null){$_SESSION['material_catalog_notice']=['message'=>'Нет разрешения на смену статуса.','error'=>true];redirect($returnPath);}access_denied();}
catch(InvalidArgumentException $error){if($returnPath!==null){$_SESSION['material_catalog_notice']=['message'=>$error->getMessage(),'error'=>true];redirect($returnPath);} $errorMessage=$error->getMessage();http_response_code(422);}
catch(Throwable $error){unavailable($error);}
page_start('Статус не изменён',true);
?>
<section class="panel narrow"><h1>Статус не изменён</h1><p class="notice error"><?= e($errorMessage) ?></p>
<div class="form-actions"><a class="button" href="<?= e(url('admin/material-edit.php?id='.$id)) ?>">Внести изменения</a><a href="<?= e(url('admin/materials.php')) ?>">К списку материалов</a></div></section>
<?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
 $typeId=material_id($_GET['type']??'');if($typeId&&!content_type($typeId)){not_found();}
 $back='admin/block-library.php?'.($typeId?'type='.$typeId.'&':'');
 $id=material_id($_GET['id']??'');$row=block_find($id);if(!$row){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();if(layout_block_referenced($id)){redirect($back.'protected=1');}$pdo=database();$pdo->beginTransaction();
 try{placement_options_delete($pdo,$id,true);$pdo->prepare('DELETE FROM cms_blocks WHERE id=?')->execute([$id]);$pdo->commit();}
 catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
 redirect($back.'saved=1');}
}catch(Throwable $error){unavailable($error);}
page_start('Удаление блока',true);
?>
<section class="panel narrow"><h1>Удалить «<?= e($row['label']) ?>»?</h1><p>Будет удалён блок из библиотеки и все его обычные размещения. Если блок используется в компоновке, удаление запрещено. Исходные материалы, словари и представления сохранятся.</p><form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger">Удалить</button><a href="<?= e(url(rtrim($back,'?&'))) ?>">Отмена</a></div></form></section><?php page_end(); ?>

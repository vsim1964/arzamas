<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_views');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=view_find($id);if(!$row){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){verify_csrf();try{database()->prepare('DELETE FROM cms_views WHERE id=?')->execute([$id]);redirect('admin/views.php?saved=1');}catch(PDOException $error){if((int)($error->errorInfo[1]??0)===1451){$errorMessage='Представление используется блоками. Сначала удалите эти блоки или измените их источник.';}else{throw $error;}}}
}catch(Throwable $error){unavailable($error);}
page_start('Удаление представления',true);
?>
<section class="panel narrow"><h1>Удалить «<?= e($row['label']) ?>»?</h1><p>Удаляются только настройки представления. Материалы, поля и термины сохраняются.</p><?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?><form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger">Удалить</button><a href="<?= e(url('admin/views.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

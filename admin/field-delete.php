<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $typeId=material_id($_GET['type']??'');$id=material_id($_GET['id']??'');$field=content_field($typeId,$id);if(!$field){not_found();}
 $back=($_GET['return']??'')==='fields'?'admin/fields.php':'admin/type-fields.php?id='.$typeId;
 $deps=field_delete_dependencies($id);
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $pdo=database();$pdo->beginTransaction();
   try{field_structure_lock($pdo);if(field_shared_key(site_settings(),$id)!==''){throw new InvalidArgumentException('Общее поле отключается через реестр общих полей.');}field_require_deletable($id);field_layout_forget($pdo,'f_'.$id);$pdo->prepare('DELETE FROM cms_content_fields WHERE id=? AND type_id=?')->execute([$id,$typeId]);field_display_save($pdo,$id,'legacy');field_group_save($pdo,$id,true);field_editor_save($pdo,$id,true);field_shared_save($pdo,$id,'');$pdo->commit();}
   catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
   redirect($back.(str_contains($back,'?')?'&':'?').'saved=1');
  }
  catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
  catch(PDOException $error){if(($error->errorInfo[1]??null)==1451){$errorMessage='Поле содержит данные. Чтобы не потерять значения, его нельзя удалить. Сначала очистите сохранённые значения или скройте поле в настройках отображения.';}else{throw $error;}}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Удаление поля',true);
?>
<section class="panel narrow"><h1>Удалить поле «<?= e($field['label']) ?>»?</h1><p>Удаление возможно, только если в поле нет сохранённых значений и прямых зависимостей в блоках и массивах данных. Индивидуальные размещения удаляемого поля будут убраны из компоновок.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if(is_superadmin(current_user())): ?><p><a class="button secondary" href="<?= e(url('admin/field-clear.php?type='.$typeId.'&id='.$id)) ?>">Очистить все значения поля</a></p><?php endif; ?>
<?php if($deps): ?><p class="notice error">Сначала устраните зависимости: <?= e(implode('; ',$deps)) ?>.</p><?php endif; ?>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger" <?= $deps?'disabled':'' ?>>Удалить</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form></section><?php page_end(); ?>

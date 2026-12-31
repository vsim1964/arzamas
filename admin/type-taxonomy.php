<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $action=post_string('action');
   if($action==='editor_visibility'){
    $mode=post_string('taxonomy_editor');
    if(!in_array($mode,['0','1'],true)){throw new InvalidArgumentException('Выберите режим таксономии.');}
    $pdo=database();$pdo->beginTransaction();
    try{
     $lock=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$lock->execute([$id]);
     if(!$lock->fetchColumn()){throw new InvalidArgumentException('Тип материала удалён.');}
     type_taxonomy_editor_save($pdo,$id,$mode==='1');$pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
   }else{
    if(!in_array($action,['attach','detach'],true)){throw new InvalidArgumentException('Некорректное действие.');}
    taxonomy_set_binding($id,material_id(post_string('vocab')),$action==='attach');
   }
   redirect('admin/type-taxonomy.php?id='.$id.'&saved=1');
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
 }
 $taxonomyVisible=type_taxonomy_editor_visible(site_settings(),$id);
 $all=vocabularies();$rules=taxonomy_dependency_rules(database());$names=array_column($all,'label','id');$attached=type_vocabularies($id);$ids=array_map('intval',array_column($attached,'id'));
}catch(Throwable $error){unavailable($error);}
page_start('Словари типа материала',true);
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Словари: <?= e($type['label']) ?></h1>
<?php render_type_navigation($id,'taxonomy'); ?>
<p>Подключённые словари доступны в редакторе, если раздел «Таксономия» включён. Для зависимого словаря подключите также управляющий словарь.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel narrow"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="editor_visibility">
<label for="taxonomy_editor">Раздел «Таксономия» в редакторе</label>
<select id="taxonomy_editor" name="taxonomy_editor"><option value="1" <?= $taxonomyVisible?'selected':'' ?>>Показывать</option><option value="0" <?= !$taxonomyVisible?'selected':'' ?>>Не показывать</option></select>
<small>Настройка касается только редактора материалов этого типа. Словари, сохранённые рубрики, фильтры сайта и дополнительные поля не изменяются.</small>
<div class="form-actions"><button>Сохранить настройку</button></div></form></section>
<section class="panel"><?php if(!$all): ?><p>Сначала <a href="<?= e(url('admin/vocabulary-edit.php')) ?>">создайте словарь</a>.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('bindings',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Словарь</th><th>Доступность</th><th>Подключение</th><th>Действие</th></tr></thead><tbody>
<?php foreach($all as $vocab): $on=in_array((int)$vocab['id'],$ids,true); ?><tr><?php bulk_checkbox($bulkForm,(int)$vocab['id'],$vocab['label'],true); ?><td><a href="<?= e(url('admin/terms.php?vocab='.$vocab['id'])) ?>"><?= e($vocab['label']) ?></a></td><td><?php if($rule=$rules[(int)$vocab['id']]??null): ?>По условию: <?= e($names[$rule['controller']]??'—') ?><?php if(!in_array($rule['controller'],$ids,true)): ?> <strong>Управляющий словарь не подключён</strong><?php endif; ?><?php else: ?>Всегда<?php endif; ?></td><td><?= $on?'Подключён':'Не подключён' ?></td><td><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="vocab" value="<?= e($vocab['id']) ?>"><input type="hidden" name="action" value="<?= $on?'detach':'attach' ?>"><button class="<?= $on?'secondary':'' ?>"><?= $on?'Отключить':'Подключить' ?></button></form></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section><?php page_end(); ?>

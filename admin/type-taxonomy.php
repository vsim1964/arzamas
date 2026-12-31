<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';$preview=null;$result=null;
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
    $mode=post_string('operation');
    if(!isset($_POST['vocab'])&&post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью. Повторите выбор.');}
    $selected=isset($_POST['vocab'])?[post_string('vocab')]:($_POST['vocabs']??[]);
    // A row's non-destructive attach action is immediate. Bulk changes and
    // removal still use the existing preview/confirmation flow.
    if($action==='preview'&&$mode==='attach'&&isset($_POST['vocab'])){
     $ids=taxonomy_binding_ids($selected);
     taxonomy_binding_apply($id,$ids,'attach');
     redirect('admin/type-taxonomy.php?id='.$id.'&attached='.$ids[0]);
    }elseif($action==='preview'){
     $preview=taxonomy_binding_plan(database(),$id,taxonomy_binding_ids($selected),$mode);
    }elseif($action==='apply'){
     $result=taxonomy_binding_apply($id,taxonomy_binding_ids($selected),$mode,post_string('token'),post_string('confirm_delete')==='1');
    }else{throw new InvalidArgumentException('Некорректное действие.');}
   }
   if($action==='editor_visibility'){redirect('admin/type-taxonomy.php?id='.$id.'&saved=1');}
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
 }
 $settings=taxonomy_binding_settings(database());$usage=taxonomy_binding_usage(database(),$id);
 $taxonomyVisible=type_taxonomy_editor_visible(site_settings(),$id);
 $all=vocabularies();$rules=taxonomy_dependency_rules(database());$names=array_column($all,'label','id');$attached=type_vocabularies($id);$ids=array_map('intval',array_column($attached,'id'));
}catch(Throwable $error){unavailable($error);}
page_start('Словари типа материала',true);
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Словари: <?= e($type['label']) ?></h1>
<?php render_type_navigation($id,'taxonomy'); ?>
<p>Подключённые словари доступны в редакторе, если раздел «Таксономия» включён. Для зависимого словаря подключите также управляющий словарь.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php $justAttached=material_id($_GET['attached']??''); ?>
<?php if($justAttached&&in_array($justAttached,$ids,true)): ?><p class="notice" role="status">Словарь «<?= e($names[$justAttached]) ?>» подключён.<?php if(!$taxonomyVisible): ?> Чтобы видеть его в редакторе, включите раздел «Таксономия».<?php elseif(isset($rules[$justAttached])): ?> Для выбора его терминов необходимо выполнить условие доступности.<?php endif; ?></p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel narrow"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="editor_visibility">
<label for="taxonomy_editor">Раздел «Таксономия» в редакторе</label>
<select id="taxonomy_editor" name="taxonomy_editor"><option value="1" <?= $taxonomyVisible?'selected':'' ?>>Показывать</option><option value="0" <?= !$taxonomyVisible?'selected':'' ?>>Не показывать</option></select>
<small>Настройка касается только редактора материалов этого типа. Словари, сохранённые рубрики, фильтры сайта и дополнительные поля не изменяются.</small>
<div class="form-actions"><button>Сохранить настройку</button></div></form></section>
<?php if($result): ?><p class="notice">Обработано словарей: <?= e(count($result['items'])) ?>. <?= $mode==='detach_clear'?'Удалено назначений: '.e(array_sum(array_column($result['items'],'links'))).'.':'Сохранённые назначения не изменены.' ?></p><?php endif; ?>
<?php if($preview): ?>
<section class="panel" id="binding-preview"><h2><?= e(taxonomy_binding_actions()[$mode]) ?></h2>
<p>Операция ещё не выполнена. Нажмите кнопку подтверждения ниже.</p>
<p><?= $mode==='detach_clear'?'Будут удалены только указанные назначения терминов у материалов этого типа. Материалы, словари и дополнительные поля не удаляются.':'Существующие назначения терминов будут сохранены.' ?></p>
<div class="table-wrap"><table><thead><tr><th>Словарь</th><th>Материалов</th><th>Назначений</th></tr></thead><tbody>
<?php foreach($preview['items'] as $item): ?><tr><td><?= e($item['label']) ?></td><td><?= e($item['materials']) ?></td><td><?= e($item['links']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="operation" value="<?= e($mode) ?>"><input type="hidden" name="token" value="<?= e($preview['token']) ?>">
<?php foreach($preview['ids'] as $vid): ?><input type="hidden" name="vocabs[]" value="<?= e($vid) ?>"><?php endforeach; ?>
<input type="hidden" name="form_complete" value="1">
<?php if($mode==='detach_clear'): ?><label class="checkbox-label"><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю необратимое удаление перечисленных назначений.</label><?php endif; ?>
<div class="form-actions"><button <?= $mode==='detach_clear'?'class="danger"':'' ?>><?= $mode==='detach_clear'?'Удалить связи и отключить':'Подтвердить' ?></button><a href="<?= e(url('admin/type-taxonomy.php?id='.$id)) ?>">Отмена</a></div></form></section>
<?php endif; ?>
<section class="panel"><?php if(!$all): ?><p>Сначала <a href="<?= e(url('admin/vocabulary-edit.php')) ?>">создайте словарь</a>.</p><?php else: ?>
<p>«Подключить» в строке словаря сразу сохраняет подключение. Для остальных действий и массовых операций требуется подтверждение в предварительном просмотре.</p>
<p><strong>Скрыть</strong> — убрать из редактора, сохранив подключение. <strong>Отключить с сохранением связей</strong> — убрать из редактора и прекратить назначение новых рубрик, сохранив прежние. Удаление связей — отдельное действие с подтверждением.</p>
<form id="binding-bulk" method="post" action="<?= e(url('admin/type-taxonomy.php?id='.$id)) ?>#binding-preview" class="bulk-toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="preview"><label for="binding-operation">Массовые операции</label><select name="operation" id="binding-operation" required><option value="">Выберите действие</option><?php foreach(taxonomy_binding_actions() as $key=>$label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select><button>Проверить выбранные</button></form>
<div class="table-wrap"><table><thead><tr><th><input type="checkbox" id="binding-all" aria-label="Выбрать все словари"></th><th>Словарь</th><th>Доступность</th><th>Подключение</th><th>Редактор</th><th>Назначений</th><th>Действие</th></tr></thead><tbody>
<?php foreach($all as $vocab): $vid=(int)$vocab['id'];$on=in_array($vid,$ids,true);$hidden=taxonomy_binding_hidden($settings,$id,$vid);$rule=$rules[$vid]??null;$inherited=$rule&&taxonomy_binding_hidden($settings,$id,$rule['controller']);$links=(int)($usage[$vid]['links']??0); ?>
<tr><td><input type="checkbox" name="vocabs[]" value="<?= e($vid) ?>" form="binding-bulk" data-binding-row aria-label="<?= e('Выбрать '.$vocab['label']) ?>"></td><td><a href="<?= e(url('admin/terms.php?vocab='.$vid)) ?>"><?= e($vocab['label']) ?></a></td>
<td><?php if($rule): ?>По условию: <?= e($names[$rule['controller']]??'—') ?><?php if(!in_array($rule['controller'],$ids,true)): ?> <strong>Управляющий словарь не подключён</strong><?php endif; ?><?php else: ?>Всегда<?php endif; ?></td>
<td><?= $on?'Подключён':($links?'Отключён, связи сохранены':'Не подключён') ?></td><td><?= !$on?'—':(!$taxonomyVisible?'Раздел скрыт':($hidden?'Скрыт':($inherited?'Скрыт управляющим словарём':'Показывается'))) ?></td><td><?= e($links) ?></td>
<td><form method="post" action="<?= e(url('admin/type-taxonomy.php?id='.$id)) ?>#binding-preview" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="preview"><input type="hidden" name="vocab" value="<?= e($vid) ?>">
<?php if($on): ?><button name="operation" value="<?= $hidden?'show':'hide' ?>" class="secondary"><?= $hidden?'Показать':'Скрыть' ?></button> <button name="operation" value="detach_keep" class="secondary">Отключить</button><?php else: ?><button name="operation" value="attach">Подключить</button><?php endif; ?>
<?php if($links): ?> <button name="operation" value="detach_clear" class="danger">Отключить и удалить связи</button><?php endif; ?></form></td></tr>
<?php endforeach; ?></tbody></table></div>
<input type="hidden" form="binding-bulk" name="form_complete" value="1">
<script src="<?= e(url('assets/js/taxonomy-bindings.js?v='.CMS_VERSION)) ?>" defer></script>
<?php endif; ?></section><?php page_end(); ?>

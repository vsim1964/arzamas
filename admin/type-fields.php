<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}$fields=content_fields($id);$kinds=field_types();$settings=site_settings();$usageContext=null;$usageRows=[];$usageIncomplete=false;
 if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
     verify_csrf();
     try{
         if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
         $pdo=database();$pdo->beginTransaction();
         try{
             field_structure_lock($pdo);
             if(!content_type($id)){throw new InvalidArgumentException('Тип материала удалён.');}
             $fields=content_fields($id);$settings=site_settings();
             if(!hash_equals(editor_form_revision($fields,$settings,$id),post_string('editor_revision'))){throw new InvalidArgumentException('Настройки полей изменились. Откройте страницу заново.');}
             $hidden=editor_settings_selection($fields,$_POST['editor_visible']??[]);
             type_editor_standard_save($pdo,$id,array_values(array_intersect(array_keys(type_editor_optional_standard()),$hidden)));
             foreach($fields as $field){field_editor_save($pdo,(int)$field['id'],!in_array('f_'.$field['id'],$hidden,true));}
             $pdo->commit();
         }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
         redirect('admin/type-fields.php?id='.$id.'&saved=1');
     }catch(InvalidArgumentException $e){$error=$e->getMessage();$fields=content_fields($id);$settings=site_settings();}
 }
 $hiddenStandard=type_editor_hidden_standard($settings,$id);
 if($fields){
     try{
         $usageContext=field_registry_context();$usageIncomplete=(bool)$usageContext['invalid'];
         foreach($fields as $field){$usageRows[(int)$field['id']]=field_registry_usage($field+['view_keys'=>['f_'.$field['id']],'block_kind'=>'material_field'],$usageContext);}
     }catch(Throwable $e){$usageIncomplete=true;error_log('CMS field usage: '.get_class($e));}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Поля типа',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Поля: <?= e($type['label']) ?></h1></div><div class="actions"><a class="button" href="<?= e(url('admin/field-edit.php?type='.$id)) ?>">Добавить новое поле</a> <a class="button secondary" href="<?= e(url('admin/field-library.php?type='.$id)) ?>">Подключить общее поле</a></div></div>
<?php render_type_navigation($id,'fields'); ?>
<p><a href="<?= e(url('admin/fields.php')) ?>">Все поля сайта</a></p>
<p>Снимите галочку «В редакторе», чтобы скрыть необязательное поле при создании и редактировании материалов этого типа. Сохранённые значения не удаляются. Публичный вывод настраивается отдельно в разделе «Настройка группового вывода полей».</p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form id="editor-fields-form" method="post"><?= csrf_field() ?><input type="hidden" name="editor_revision" value="<?= e(editor_form_revision($fields,$settings,$id)) ?>"></form>
<section class="panel"><h2>Стандартные поля</h2><p>Эти поля общие для всех типов материалов. Их размещение на сайте задаётся компоновкой страницы, а не структурой базы.</p>
<div class="table-wrap"><table><thead><tr><th>Название</th><th>Системное имя</th><th>Правило заполнения</th><th>В редакторе</th><th>Блок</th></tr></thead><tbody>
<?php foreach(standard_field_registry() as $f): $key=substr($f['key'],2); ?><tr><td><a href="<?= e(url('admin/fields.php?field='.$f['key'].'#usage')) ?>"><?= e($f['label']) ?></a></td><td><code><?= e($f['machine_name']) ?></code></td><td><?= e($f['source']) ?></td><td><?php if(isset(type_editor_optional_standard()[$key])): ?><input type="checkbox" form="editor-fields-form" name="editor_visible[]" value="<?= e($key) ?>" aria-label="<?= e('В редакторе: '.$f['label']) ?>"<?= in_array($key,$hiddenStandard,true)?'':' checked' ?>><?php elseif(in_array($key,['title','material_date','status'],true)): ?><small>Всегда</small><?php else: ?><small>Автоматически</small><?php endif; ?></td><td><?php if(has_permission(current_user(),'manage_blocks')): ?><a href="<?= e(url('admin/block-edit.php?type='.$id.'&kind='.$f['block_kind'])) ?>">Создать блок</a><?php endif; ?></td></tr><?php endforeach; ?>
<tr><td>Прежнее дополнительное изображение</td><td><code>sidebar_image</code></td><td>Только для ранее сохранённых изображений</td><td><input type="checkbox" form="editor-fields-form" name="editor_visible[]" value="sidebar_image" aria-label="В редакторе: прежнее дополнительное изображение"<?= in_array('sidebar_image',$hiddenStandard,true)?'':' checked' ?>></td><td></td></tr>
</tbody></table></div></section>
<section class="panel"><h2>Подключённые общие поля и поля этого типа</h2>
<?php if(!$fields): ?><p>Подключённых общих полей и полей этого типа пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('fields',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Вид</th><th>Обязательное</th><th>В редакторе</th><th>На сайте</th><th>Автоматическое отображение</th><th>Использование</th><th>Порядок</th><th>Действия</th></tr></thead><tbody>
<?php foreach($fields as $field): $fieldUsage=$usageRows[(int)$field['id']]??null; ?><tr><?php bulk_checkbox($bulkForm,(int)$field['id'],$field['label'],true); ?><td><a href="<?= e(url('admin/fields.php?field=f_'.$field['id'].'#usage')) ?>"><?= e($field['label']) ?></a><?php if(field_shared_key($settings,(int)$field['id'])): ?> <small>Общее поле</small><?php endif; ?></td><td><code><?= e($field['machine_name']) ?></code></td><td><?= e($kinds[$field['field_type']]??$field['field_type']) ?></td><td><?= $field['required_flag']?'Да':'Нет' ?></td><td><?php if($field['required_flag']): ?><small>Всегда</small><?php else: ?><input type="checkbox" form="editor-fields-form" name="editor_visible[]" value="<?= e('f_'.$field['id']) ?>" aria-label="<?= e('В редакторе: '.$field['label']) ?>"<?= field_editor_visible($settings,$field)?' checked':'' ?>><?php endif; ?></td><td><?= $field['public_flag']?'Да':'Нет' ?></td><td><?= e(field_display_positions()[field_display_position($settings,(int)$field['id'])]) ?></td><td><a href="<?= e(url('admin/fields.php?field=f_'.$field['id'].'#usage')) ?>"><?= e($fieldUsage===null?'Проверить в реестре':field_registry_usage_summary($fieldUsage)) ?></a></td><td><?= e($field['weight']) ?></td><td class="actions"><?php if(has_permission(current_user(),'manage_blocks')&&$field['public_flag']): ?><a href="<?= e(url('admin/block-edit.php?type='.$id.'&kind=material_field&field_id='.$field['id'])) ?>">Создать блок</a><?php elseif(!$field['public_flag']&&has_permission(current_user(),'manage_blocks')): ?><small>Для блока включите показ на сайте.</small><?php endif; ?><a href="<?= e(url('admin/field-edit.php?type='.$id.'&id='.$field['id'])) ?>">Изменить</a><?php if($shared=field_shared_key($settings,(int)$field['id'])): ?><a href="<?= e(url('admin/common-field.php?key='.$shared)) ?>">Настроить подключения</a><?php else: ?><a href="<?= e(url('admin/common-field.php?source='.$field['id'])) ?>">Сделать общим</a><a href="<?= e(url('admin/field-delete.php?type='.$id.'&id='.$field['id'])) ?>">Удалить</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><p class="muted">Использование — ссылки из настроек блоков, размещений, компоновок и массивов данных. Учитываются возможные размещения в действующих компоновках, без архива и заведомо неприменимых блоков. Это не число фактических показов. Автоматическая позиция не меняет размещения блоков.</p><?php if($usageIncomplete): ?><p class="notice error">Часть настроек компоновок не прочитана; сведения об использовании могут быть неполными.</p><?php endif; ?><?php endif; ?></section>
<input type="hidden" form="editor-fields-form" name="form_complete" value="1">
<div class="form-actions"><button form="editor-fields-form">Сохранить видимость в редакторе</button></div>
<?php page_end(); ?>

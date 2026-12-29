<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}$fields=content_fields($id);$kinds=field_types();$settings=site_settings();$usageContext=null;$usageRows=[];$usageIncomplete=false;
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
<p>Добавленное поле сразу доступно в редакторе. Видимость, порядок и место вывода можно настроить в разделе «Настройка группового вывода полей»; отдельные блоки и компоновки нужны только для расширенного оформления.</p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><h2>Стандартные поля</h2><p>Эти поля общие для всех типов материалов. Их размещение на сайте задаётся компоновкой страницы, а не структурой базы.</p>
<div class="table-wrap"><table><thead><tr><th>Название</th><th>Системное имя</th><th>Правило заполнения</th><th>Блок</th></tr></thead><tbody>
<?php foreach(standard_field_registry() as $f): ?><tr><td><a href="<?= e(url('admin/fields.php?field='.$f['key'].'#usage')) ?>"><?= e($f['label']) ?></a></td><td><code><?= e($f['machine_name']) ?></code></td><td><?= e($f['source']) ?></td><td><?php if(has_permission(current_user(),'manage_blocks')): ?><a href="<?= e(url('admin/block-edit.php?type='.$id.'&kind='.$f['block_kind'])) ?>">Создать блок</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Подключённые общие поля и поля этого типа</h2>
<?php if(!$fields): ?><p>Подключённых общих полей и полей этого типа пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('fields',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Вид</th><th>Обязательное</th><th>На сайте</th><th>Автоматическое отображение</th><th>Использование</th><th>Порядок</th><th>Действия</th></tr></thead><tbody>
<?php foreach($fields as $field): $fieldUsage=$usageRows[(int)$field['id']]??null; ?><tr><?php bulk_checkbox($bulkForm,(int)$field['id'],$field['label'],true); ?><td><a href="<?= e(url('admin/fields.php?field=f_'.$field['id'].'#usage')) ?>"><?= e($field['label']) ?></a><?php if(field_shared_key($settings,(int)$field['id'])): ?> <small>Общее поле</small><?php endif; ?></td><td><code><?= e($field['machine_name']) ?></code></td><td><?= e($kinds[$field['field_type']]??$field['field_type']) ?></td><td><?= $field['required_flag']?'Да':'Нет' ?></td><td><?= $field['public_flag']?'Да':'Нет' ?></td><td><?= e(field_display_positions()[field_display_position($settings,(int)$field['id'])]) ?></td><td><a href="<?= e(url('admin/fields.php?field=f_'.$field['id'].'#usage')) ?>"><?= e($fieldUsage===null?'Проверить в реестре':field_registry_usage_summary($fieldUsage)) ?></a></td><td><?= e($field['weight']) ?></td><td class="actions"><?php if(has_permission(current_user(),'manage_blocks')&&$field['public_flag']): ?><a href="<?= e(url('admin/block-edit.php?type='.$id.'&kind=material_field&field_id='.$field['id'])) ?>">Создать блок</a><?php elseif(!$field['public_flag']&&has_permission(current_user(),'manage_blocks')): ?><small>Для блока включите показ на сайте.</small><?php endif; ?><a href="<?= e(url('admin/field-edit.php?type='.$id.'&id='.$field['id'])) ?>">Изменить</a><?php if($shared=field_shared_key($settings,(int)$field['id'])): ?><a href="<?= e(url('admin/common-field.php?key='.$shared)) ?>">Настроить подключения</a><?php else: ?><a href="<?= e(url('admin/common-field.php?source='.$field['id'])) ?>">Сделать общим</a><a href="<?= e(url('admin/field-delete.php?type='.$id.'&id='.$field['id'])) ?>">Удалить</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><p class="muted">Использование — ссылки из настроек блоков, размещений, компоновок и массивов данных. Учитываются возможные размещения в действующих компоновках, без архива и заведомо неприменимых блоков. Это не число фактических показов. Автоматическая позиция не меняет размещения блоков.</p><?php if($usageIncomplete): ?><p class="notice error">Часть настроек компоновок не прочитана; сведения об использовании могут быть неполными.</p><?php endif; ?><?php endif; ?></section>
<?php page_end(); ?>

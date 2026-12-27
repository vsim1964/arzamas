<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}$fields=content_fields($id);$kinds=field_types();$settings=site_settings();
}catch(Throwable $error){unavailable($error);}
page_start('Поля типа',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Поля: <?= e($type['label']) ?></h1></div><div class="actions"><a class="button" href="<?= e(url('admin/field-edit.php?type='.$id)) ?>">Добавить поле</a><?php if(is_superadmin(current_user())): ?> <a class="button" href="<?= e(url(page_presentation_url('material','type',$id))) ?>">Расширенная компоновка</a><?php endif; ?></div></div>
<p class="form-actions"><a class="button secondary" href="<?= e(url('admin/type-edit.php?id='.$id)) ?>">Основные настройки</a> <a class="button secondary" href="<?= e(url('admin/type-taxonomy.php?id='.$id)) ?>">Словари</a> <a class="button secondary" href="<?= e(url('admin/fields.php')) ?>">Все поля сайта</a></p>
<p>Добавленное поле сразу доступно в редакторе. Место вывода можно выбрать в настройках поля; отдельные блоки и компоновки нужны только для расширенного оформления.</p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><h2>Стандартные поля</h2><p>Эти поля общие для всех типов материалов. Их размещение на сайте задаётся представлением страницы, а не структурой базы.</p>
<div class="table-wrap"><table><thead><tr><th>Название</th><th>Системное имя</th><th>Источник</th><th>Блок</th></tr></thead><tbody>
<?php foreach(standard_field_registry() as $f): ?><tr><td><a href="<?= e(url('admin/fields.php?field='.$f['key'].'#usage')) ?>"><?= e($f['label']) ?></a></td><td><code><?= e($f['machine_name']) ?></code></td><td><?= e($f['source']) ?></td><td><?php if(has_permission(current_user(),'manage_blocks')): ?><a href="<?= e(url('admin/block-edit.php?kind='.$f['block_kind'])) ?>">Создать блок</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Дополнительные поля</h2>
<?php if(!$fields): ?><p>Дополнительных полей пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('fields',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Вид</th><th>Обязательное</th><th>На сайте</th><th>Место отображения</th><th>Порядок</th><th>Действия</th></tr></thead><tbody>
<?php foreach($fields as $field): ?><tr><?php bulk_checkbox($bulkForm,(int)$field['id'],$field['label'],true); ?><td><a href="<?= e(url('admin/fields.php?field=f_'.$field['id'].'#usage')) ?>"><?= e($field['label']) ?></a></td><td><code><?= e($field['machine_name']) ?></code></td><td><?= e($kinds[$field['field_type']]??$field['field_type']) ?></td><td><?= $field['required_flag']?'Да':'Нет' ?></td><td><?= $field['public_flag']?'Да':'Нет' ?></td><td><?= e(field_display_positions()[field_display_position($settings,(int)$field['id'])]) ?></td><td><?= e($field['weight']) ?></td><td class="actions"><a href="<?= e(url('admin/field-edit.php?type='.$id.'&id='.$field['id'])) ?>">Изменить</a><a href="<?= e(url('admin/field-delete.php?type='.$id.'&id='.$field['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php page_end(); ?>

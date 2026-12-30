<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
try {
    require_permission('manage_types');
    if (!materials_ready()) { redirect('admin/'); }
    $types=content_types();
} catch(Throwable $error){ unavailable($error); }
page_start('Типы материалов',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / Типы материалов</p><h1>Типы материалов</h1></div><div class="actions"><a class="button" href="<?= e(url('admin/type-edit.php')) ?>">Создать тип</a> <a class="button" href="<?= e(url('admin/types-import.php')) ?>">Импорт JSON</a> <a class="button" href="<?= e(url('admin/types-export.php')) ?>">Экспорт JSON</a></div></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Тип сохранён.</p><?php endif; ?>
<?php if(isset($_GET['deleted'])): ?><p class="notice">Тип удалён.</p><?php endif; ?>
<section class="panel"><?php $bulkForm=bulk_toolbar('types',0); ?><div class="table-wrap"><table class="content-types-table"><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Описание</th><th>Действия</th></tr></thead><tbody>
<?php foreach($types as $type): ?>
<tr><?php bulk_checkbox($bulkForm,(int)$type['id'],$type['label'],is_superadmin(current_user())&&!type_deletion_protected($type)); ?><td><?= e($type['label']) ?></td><td><code><?= e($type['machine_name']) ?></code></td><td><?= e($type['description']) ?></td><td class="actions"><?php foreach(type_navigation_links((int)$type['id'],current_user()) as [$label,$path]): ?><a href="<?= e(url($path)) ?>"><?= e($label) ?></a><?php endforeach; ?><a href="<?= e(url('admin/types-export.php?id='.$type['id'])) ?>">Экспорт JSON</a><?php if(is_superadmin(current_user())&&!type_deletion_protected($type)): ?><a href="<?= e(url('admin/type-delete.php?id='.$type['id'])) ?>">Удалить</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<?php page_end(); ?>

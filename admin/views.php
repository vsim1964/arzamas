<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{require_permission('manage_views');if(!materials_ready()){redirect('admin/');}$rows=views_list();}catch(Throwable $error){unavailable($error);}
page_start('Представления данных (Views)',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / Структура</p><h1>Представления данных (Views)</h1></div><a class="button" href="<?= e(url('admin/view-edit.php')) ?>">Создать представление</a></div>
<p>Представление данных — сохранённые правила отбора, сортировки и отображения материалов. <?php if(is_superadmin(current_user())): ?><a href="<?= e(url('admin/page-presentations.php')) ?>">Представления страниц — источники, регионы и блоки</a>.<?php endif; ?></p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><?php if(!$rows): ?><p>Представлений пока нет.</p><?php else: ?><?php $bulkForm=bulk_toolbar('views',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr><?php bulk_checkbox($bulkForm,(int)$row['id'],$row['label'],true); ?><td><?= e($row['label']) ?></td><td><code><?= e($row['machine_name']) ?></code></td><td><?= $row['enabled']?'Опубликовано':'Отключено' ?></td><td class="actions"><a href="<?= e(url('admin/view-edit.php?id='.$row['id'])) ?>">Настроить</a><a href="<?= e(url('admin/view-preview.php?id='.$row['id'])) ?>">Предпросмотр</a><?php if($row['enabled']): ?><a href="<?= e(url('view.php?name='.$row['machine_name'])) ?>">Открыть</a><?php endif; ?><a class="danger-link" href="<?= e(url('admin/view-delete.php?id='.$row['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section><?php page_end(); ?>

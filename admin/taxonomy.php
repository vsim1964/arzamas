<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $rows=vocabularies();$rules=taxonomy_dependency_rules(database());$names=array_column($rows,'label','id');
 $counts=database()->query('SELECT vocabulary_id,COUNT(*) FROM cms_terms GROUP BY vocabulary_id')->fetchAll(PDO::FETCH_KEY_PAIR);
}catch(Throwable $error){unavailable($error);}
page_start('Таксономия',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / Структура</p><h1>Таксономия</h1></div><div class="actions"><a class="button" href="<?= e(url('admin/vocabulary-edit.php')) ?>">Создать словарь</a> <a class="button" href="<?= e(url('admin/taxonomy-import.php')) ?>">Импорт JSON</a> <a class="button" href="<?= e(url('admin/taxonomy-export.php')) ?>">Экспорт JSON</a></div></div>
<p>Словари объединяют термины, которыми можно классифицировать материалы. Один словарь можно подключить к нескольким типам.</p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><?php if(!$rows): ?><p>Словарей пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('vocabularies',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Словарь</th><th>Системное имя</th><th>Описание</th><th>Доступность</th><th>Термины</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr><?php bulk_checkbox($bulkForm,(int)$row['id'],$row['label'],true); ?><td><?= e($row['label']) ?></td><td><code><?= e($row['machine_name']) ?></code></td><td><?= e($row['description']) ?></td><td><?= isset($rules[(int)$row['id']])?e('По условию: '.($names[$rules[(int)$row['id']]['controller']]??'—')):'Всегда' ?></td><td><?= e((int)($counts[$row['id']]??0)) ?></td><td class="actions"><a href="<?= e(url('admin/terms.php?vocab='.$row['id'])) ?>">Термины</a><a href="<?= e(url('admin/vocabulary-edit.php?id='.$row['id'])) ?>">Изменить</a><a href="<?= e(url('admin/taxonomy-dependency.php?id='.$row['id'])) ?>">Доступность</a><a href="<?= e(url('admin/taxonomy-export.php?vocab='.$row['id'])) ?>">Экспорт JSON</a><a class="danger-link" href="<?= e(url('admin/taxonomy-delete.php?vocab='.$row['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php page_end(); ?>

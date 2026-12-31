<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['vocab']??'');$vocab=vocabulary($id);if(!$vocab){not_found();}
 $terms=taxonomy_tree(vocabulary_terms($id));
}catch(Throwable $error){unavailable($error);}
page_start('Термины словаря',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/taxonomy.php')) ?>">Таксономия</a></p><h1><?= e($vocab['label']) ?></h1><p><?= e($vocab['description']) ?></p></div><a class="button" href="<?= e(url('admin/term-edit.php?vocab='.$id)) ?>">Добавить термин</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<p><a href="<?= e(url('vocabulary.php?id='.$id)) ?>">Публичная страница словаря</a></p>
<section class="panel"><?php if(!$terms): ?><p>Терминов пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('terms',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Термин (иерархия)</th><th>Порядок</th><th>Действия</th></tr></thead><tbody>
<?php foreach($terms as $term): ?><tr><?php bulk_checkbox($bulkForm,(int)$term['id'],$term['label'],true); ?><td><?= e(str_repeat('— ',min(20,$term['depth'])).$term['label']) ?></td><td><?= e($term['weight']) ?></td><td class="actions"><a href="<?= e(url('admin/term-edit.php?vocab='.$id.'&id='.$term['id'])) ?>">Изменить</a><a href="<?= e(url('term.php?id='.$term['id'])) ?>">Открыть</a><?php if(is_superadmin(current_user())): ?><a href="<?= e(url('admin/materials-export.php?term='.$term['id'])) ?>">Экспорт материалов</a><?php endif; ?><a class="danger-link" href="<?= e(url('admin/taxonomy-delete.php?vocab='.$id.'&term='.$term['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section><?php page_end(); ?>

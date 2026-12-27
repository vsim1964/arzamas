<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $rows=block_library_list();$registry=block_registry();$layoutCounts=layout_reference_counts(site_settings());
}catch(Throwable $e){unavailable($e);}
page_start('Библиотека блоков',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/blocks.php')) ?>">Блоки и регионы</a></p><h1>Библиотека блоков</h1></div><div class="actions"><a class="button" href="<?= e(url('admin/block-edit.php')) ?>">Создать блок</a> <a href="<?= e(url('admin/blocks.php')) ?>">Размещения</a></div></div>
<?php if(isset($_GET['protected'])): ?><p class="notice error">Блок используется в действующей компоновке или архиве прежних настроек. Сначала исключите его из компоновок или удалите ненужный архив.</p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><h2>Доступные типы блоков</h2><p>Выберите тип, чтобы создать блок в библиотеке. Само создание не меняет публичные страницы. Блок начинает отображаться после назначения размещения.</p>
<?php foreach(block_categories() as $category): ?><h3><?= e($category) ?></h3><div class="actions"><?php foreach($registry as $kind=>$def): if($def['category']!==$category){continue;} ?><a class="button secondary" href="<?= e(url('admin/block-edit.php?kind='.$kind)) ?>"><?= e($def['label']) ?></a><?php endforeach; ?></div><?php endforeach; ?>
</section>
<section class="panel"><h2>Созданные блоки</h2>
<?php if(!$rows): ?><p>Библиотека пока пуста.</p><?php else: $bulk=bulk_toolbar('blocks'); ?>
<div class="table-wrap"><table><thead><tr><?php bulk_header($bulk); ?><th>Название</th><th>Тип блока</th><th>Категория</th><th>Размещений</th><th>В компоновках и архиве</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $row): $def=$registry[$row['kind']]??['label'=>$row['kind'],'category'=>'—']; ?><tr><?php bulk_checkbox($bulk,(int)$row['id'],$row['label']); ?><td><?= e($row['kind']==='material_fields'&&$row['label']==='Публичные поля материала'?$def['label']:$row['label']) ?></td><td><?= e($def['label']) ?></td><td><?= e($def['category']) ?></td><td><?= e($row['placement_count']) ?></td><td><?= e($layoutCounts[(int)$row['id']]??0) ?></td><td><?= $row['enabled']?'Включён':'Отключён' ?></td><td class="actions"><a href="<?= e(url('admin/block-edit.php?id='.$row['id'])) ?>">Настроить</a><a href="<?= e(url('admin/block-placement.php?block='.$row['id'])) ?>">Разместить</a><a class="danger-link" href="<?= e(url('admin/block-delete.php?id='.$row['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section><?php page_end(); ?>

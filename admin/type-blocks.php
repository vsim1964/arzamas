<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}
    $settings=site_settings();$library=block_library_list();$registry=block_registry();
    $fields=array_column(content_fields($id),null,'id');
    $placements=blocks_list();$usage=type_block_usage($id,$settings,$library,$placements);
    $rows=array_filter($library,static fn($b)=>isset($usage[(int)$b['id']])||type_block_compatible($b,$fields));
    $context='&type='.$id;
}catch(Throwable $e){unavailable($e);}
page_start('Блоки типа материала',true);
?>
<div class="admin-header"><div><p><?php if(has_permission(current_user(),'manage_types')): ?><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a><?php else: ?><a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a><?php endif; ?></p><h1>Блоки для страниц: <?= e($type['label']) ?></h1></div><div class="actions"><a class="button" href="<?= e(url('admin/block-edit.php?type='.$id)) ?>">Создать блок</a> <a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></div></div>
<?php render_type_navigation($id,'blocks'); ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Блок сохранён.</p><?php endif; ?>
<p>Здесь показаны блоки из библиотеки, доступные для страниц этого типа, а также их размещения. Включённый блок ещё не обязательно размещён на странице. Создание блока не меняет страницу; изменение общего блока затрагивает все его размещения. Для размещения в черновике используйте «Компоновка страницы». Общесистемные размещения остаются в разделе «Блоки и регионы».</p>
<section class="panel"><h2>Блоки, использованные или доступные для этого типа</h2>
<?php if(!$rows): ?><p>Нет подходящих блоков.</p><?php else: ?>
<div class="table-wrap"><table class="type-block-table"><thead><tr><th>Название</th><th>Тип блока</th><th>Использование</th><th>Состояние</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $b):$bid=(int)$b['id']; ?>
<tr><td><?= e($b['kind']==='material_fields'&&$b['label']==='Публичные поля материала'?$registry[$b['kind']]['label']:$b['label']) ?></td><td><?= e($registry[$b['kind']]['label']??$b['kind']) ?></td><td><?= e(implode('; ',$usage[$bid]??['Не размещён в компоновках этого типа'])) ?></td><td><?= $b['enabled']?'Включён':'Отключён' ?></td><td class="actions"><a href="<?= e(url('admin/block-edit.php?id='.$bid.$context)) ?>">Настроить</a></td></tr>
<?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="panel"><h2>Размещения в штатном шаблоне</h2><p>Эти размещения действуют при использовании штатного шаблона. Опубликованная компоновка заменяет их, но не удаляет.</p>
<?php $placements=array_filter($placements,static fn($p)=>type_block_placement_matches($p,$id)); ?>
<?php if(!$placements): ?><p>Нет общих или типовых размещений для страниц материала.</p><?php else: ?><ul><?php foreach($placements as $p): ?><li><a href="<?= e(url('admin/block-placement.php?id='.$p['placement_id'])) ?>"><?= e($p['label']) ?></a> · <?= e(block_regions()[$p['region']]??$p['region']) ?> · <?= $p['material_type_id']===null?'Общее':'Для этого типа' ?><?= $p['page_key']!==''?' · страница '.e($p['page_key']):'' ?></li><?php endforeach; ?></ul><?php endif; ?>
<a href="<?= e(url('admin/blocks.php')) ?>">Все размещения</a></section>
<?php page_end(); ?>

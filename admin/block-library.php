<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $typeId=material_id($_GET['type']??'');$type=$typeId?content_type($typeId):null;
    if($typeId&&!$type){not_found();}
    $types=content_types();$settings=site_settings();$library=block_library_list();$rows=$library;
    $registry=block_registry();$layoutCounts=layout_reference_counts($settings);
    $usage=[];$placements=[];$context=$type?'&type='.$typeId:'';
    if($type){
        $fields=array_column(content_fields($typeId),null,'id');
        $placements=blocks_list();$usage=type_block_usage($typeId,$settings,$library,$placements);
        $rows=type_block_library_rows($library,$fields,$usage);
        $placements=array_filter($placements,static fn($p)=>type_block_placement_matches($p,$typeId));
    }
}catch(Throwable $e){unavailable($e);}
page_start('Библиотека блоков',true);
?>
<div class="admin-header"><div><p><?php if($type&&has_permission(current_user(),'manage_types')): ?><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a> / <?= e($type['label']) ?><?php else: ?><a href="<?= e(url('admin/blocks.php')) ?>">Блоки и регионы</a><?php endif; ?></p><h1>Библиотека блоков</h1></div><div class="actions"><a class="button" href="<?= e(url('admin/block-create.php'.($type?'?type='.$typeId:''))) ?>">Создать блок</a> <a href="<?= e(url('admin/blocks.php')) ?>">Размещения</a></div></div>
<?php if($type){render_type_navigation($typeId,'blocks');} ?>
<form method="get" class="form-actions" action="<?= e(url('admin/block-library.php')) ?>">
<label for="library-type">Тип материала</label><select id="library-type" name="type">
<option value="0"<?= !$type?' selected':'' ?>>Все блоки сайта</option>
<?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>"<?= $typeId===(int)$t['id']?' selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?>
</select><button class="secondary">Показать</button></form>
<?php if(isset($_GET['protected'])): ?><p class="notice error">Блок используется в действующей компоновке или архиве прежних настроек. Сначала исключите его из компоновок или удалите ненужный архив.</p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><h2><?= $type?'Блоки для типа «'.e($type['label']).'»':'Созданные блоки' ?></h2><p>Блоки общие для всего сайта. Включение, отключение, настройка и удаление затрагивают все их размещения. Включённый блок без размещения не выводится.</p>
<?php if(!$rows): ?><p><?= $type?'Нет подходящих блоков.':'Библиотека пока пуста.' ?></p><?php else: $bulk=bulk_toolbar('blocks',$typeId); ?>
<div class="table-wrap"><table><thead><tr><?php bulk_header($bulk); ?><th>Название</th><th>Тип блока</th><th>Категория</th><th>Размещений</th><th>В компоновках и архиве</th><?php if($type): ?><th>Использование в этом типе</th><?php endif; ?><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $row): $def=$registry[$row['kind']]??['label'=>$row['kind'],'category'=>'—']; ?><tr><?php bulk_checkbox($bulk,(int)$row['id'],$row['label']); ?><td><?= e($row['kind']==='material_fields'&&$row['label']==='Публичные поля материала'?$def['label']:$row['label']) ?></td><td><?= e($def['label']) ?></td><td><?= e($def['category']) ?></td><td><?= e($row['placement_count']) ?></td><td><?= e($layoutCounts[(int)$row['id']]??0) ?></td><?php if($type): ?><td><?= e(implode('; ',$usage[(int)$row['id']]??['Не размещён в компоновках этого типа'])) ?></td><?php endif; ?><td><?= $row['enabled']?'Включён':'Отключён' ?></td><td class="actions"><a href="<?= e(url('admin/block-edit.php?id='.$row['id'].$context)) ?>">Настроить</a><a href="<?= e(url('admin/block-placement.php?block='.$row['id'].$context)) ?>">Разместить</a><a class="danger-link" href="<?= e(url('admin/block-delete.php?id='.$row['id'].$context)) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php if($type): ?><section class="panel"><h2>Размещения во встроенной компоновке</h2><p>Эти размещения действуют при использовании встроенной компоновки. Настроенная компоновка заменяет их, но не удаляет.</p>
<?php if(!$placements): ?><p>Нет общих или типовых размещений для страниц материала.</p><?php else: ?><ul><?php foreach($placements as $p): ?><li><a href="<?= e(url('admin/block-placement.php?id='.$p['placement_id'].$context)) ?>"><?= e($p['label']) ?></a> · <?= e(block_regions()[$p['region']]??$p['region']) ?> · <?= $p['material_type_id']===null?'Общее':'Для этого типа' ?></li><?php endforeach; ?></ul><?php endif; ?></section><?php endif; ?>
<?php page_end(); ?>

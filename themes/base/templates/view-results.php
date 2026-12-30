<?php
declare(strict_types=1);
if(!$rows){?><section class="panel"><p>Нет материалов, соответствующих условиям.</p></section><?php return;}
// The selected title already links to the material. Keep a separate link
// only if the author of the array intentionally omitted the title column.
$showOpen=!in_array('title',$config['columns'],true);
if($config['format']==='table'){
    ?><section class="panel table-wrap"><table><thead><tr><?php foreach($config['columns'] as $key): ?><th><?= e($catalog[$key]['label']) ?></th><?php endforeach; ?><?php if($showOpen): ?><th>Материал</th><?php endif; ?></tr></thead><tbody>
    <?php foreach($rows as $row): ?><tr><?php foreach($config['columns'] as $key): ?><td class="view-cell"><?php render_view_cell($key,$catalog[$key],$row); ?></td><?php endforeach; ?><?php if($showOpen): ?><td><a href="<?= e(url('material.php?id='.$row['id'])) ?>">Открыть</a></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></section><?php
    return;
}
$cards=$config['format']==='cards';
?><<?= $cards?'div class="view-cards"':'ul class="view-list" role="list"' ?>><?php foreach($rows as $row): ?><<?= $cards?'article class="panel view-item"':'li class="view-item"' ?>><?php foreach($config['columns'] as $key): ?>
<?php if($key==='title'): ?><h2 class="view-title"><?php render_view_cell($key,$catalog[$key],$row); ?></h2><?php elseif($key==='image'||$key==='body'||$key==='summary'): ?><div class="view-cell" data-view-field="<?= e($key) ?>"><?php render_view_cell($key,$catalog[$key],$row); ?></div><?php else: ?><div class="view-cell"><strong><?= e($catalog[$key]['label']) ?>:</strong> <?php render_view_cell($key,$catalog[$key],$row); ?></div><?php endif; ?>
<?php endforeach; ?><?php if($showOpen): ?><p class="view-open"><a href="<?= e(url('material.php?id='.$row['id'])) ?>">Открыть материал</a></p><?php endif; ?></<?= $cards?'article':'li' ?>><?php endforeach; ?></<?= $cards?'div':'ul' ?>>

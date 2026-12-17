<?php
declare(strict_types=1);
if(!$rows){?><section class="panel"><p>Нет материалов, соответствующих условиям.</p></section><?php return;}
    if($config['format']==='table'){
        ?><section class="panel table-wrap"><table><thead><tr><?php foreach($config['columns'] as $key): ?><th><?= e($catalog[$key]['label']) ?></th><?php endforeach; ?><th>Материал</th></tr></thead><tbody>
        <?php foreach($rows as $row): ?><tr><?php foreach($config['columns'] as $key): ?><td class="view-cell"><?php render_view_cell($key,$catalog[$key],$row); ?></td><?php endforeach; ?><td><a href="<?= e(url('material.php?id='.$row['id'])) ?>">Открыть</a></td></tr><?php endforeach; ?></tbody></table></section><?php
    }else{
        ?><div class="<?= $config['format']==='cards'?'view-cards':'material-list' ?>"><?php foreach($rows as $row): ?><article class="panel view-item"><?php foreach($config['columns'] as $key): ?>
        <?php if($key==='title'): ?><h2 class="view-title"><?php render_view_cell($key,$catalog[$key],$row); ?></h2><?php elseif($key==='image'||$key==='body'||$key==='summary'): ?><div class="view-cell" data-view-field="<?= e($key) ?>"><?php render_view_cell($key,$catalog[$key],$row); ?></div><?php else: ?><div class="view-cell"><strong><?= e($catalog[$key]['label']) ?>:</strong> <?php render_view_cell($key,$catalog[$key],$row); ?></div><?php endif; ?>
        <?php endforeach; ?><p class="view-open"><a href="<?= e(url('material.php?id='.$row['id'])) ?>">Открыть материал</a></p></article><?php endforeach; ?></div><?php
    }


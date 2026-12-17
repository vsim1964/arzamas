<?php
declare(strict_types=1);

function render_reference_field(array $field,array $selected,int $sourceId): void
{
    $id=(int)$field['id'];$settings=reference_settings($id);
    if(!$settings){echo '<p class="notice error">Настройки ссылки отсутствуют.</p>';return;}
    $multiple=(bool)$settings['multiple_flag'];$candidates=reference_candidates((int)$settings['target_type_id'],false,$sourceId);
    $visible=array_map('intval',array_column($candidates,'id'));
    foreach($selected as $selectedId){if(!in_array($selectedId,$visible,true)){$candidates[]=['id'=>$selectedId,'title'=>'Недоступный связанный материал','status'=>'draft'];}}
    ?><fieldset class="reference-picker" data-reference-picker><legend><?= e($field['label']) ?><?= $field['required_flag']?' *':'' ?></legend>
    <p class="muted">Тип: <?= e($settings['target_label']) ?> · <?= $multiple?'Несколько материалов (до 100)':'Один материал' ?></p>
    <label>Поиск по названию<input type="search" data-reference-search placeholder="Введите часть названия" autocomplete="off"></label>
    <div class="reference-options" data-reference-options>
    <?php if(!$multiple): ?><label class="checkbox-label"><input type="radio" name="custom[<?= $id ?>][]" value="" <?= !$selected?'checked':'' ?>> — Не выбрано —</label><?php endif; ?>
    <?php foreach($candidates as $candidate): $cid=(int)$candidate['id']; ?><label class="checkbox-label" data-reference-option><input type="<?= $multiple?'checkbox':'radio' ?>" name="custom[<?= $id ?>][]" value="<?= $cid ?>" <?= in_array($cid,$selected,true)?'checked':'' ?>> <?= e($candidate['title']) ?> <span class="muted">(№<?= $cid ?><?= $candidate['status']==='draft'?', черновик':'' ?>)</span></label><?php endforeach; ?>
    <?php if(!$candidates): ?><p>Нет материалов подходящего типа. Создайте их в разделе «Материалы».</p><?php endif; ?>
    </div><small data-reference-count></small><?php if($field['help_text']!==''): ?><small><?= e($field['help_text']) ?></small><?php endif; ?></fieldset><?php
}

function render_reference_links(array $rows): void
{
    foreach($rows as $i=>$row){if($i){echo ', ';}?><a href="<?= e(url('material.php?id='.$row['id'])) ?>"><?= e($row['title']) ?></a><?php }
}

// Render each relationship field as a natural paragraph rather than a definition grid.
function render_material_link_fields(array $fields): void
{
    foreach($fields as $field){
        ?><p class="material-link-line"><strong><?= e(rtrim($field['label'],": \t\r\n")) ?>:</strong> <?php
        if($field['field_type']==='entity_reference'){render_reference_links($field['links']);}
        else{echo e($field['field_value']);}
        ?></p><?php
    }
}

function render_reverse_references(array $rows,int $id,int $page): void
{
    if(!$rows&&$page===1){return;}
    $groups=[];
    foreach(array_slice($rows,0,50) as $row){
        $key=(int)$row['field_id'];
        if(!isset($groups[$key])){$groups[$key]=['label'=>$row['type_label'].' — '.$row['field_label'],'rows'=>[]];}
        $groups[$key]['rows'][]=$row;
    }
    ?><section class="material-incoming"><h2>Связанные материалы</h2><p class="muted">Опубликованные материалы, которые ссылаются на этот материал.</p>
    <?php foreach($groups as $group): ?><p class="material-link-line"><strong><?= e(rtrim($group['label'],": \t\r\n")) ?>:</strong> <?php render_reference_links($group['rows']); ?></p><?php endforeach; ?>
    <div class="pagination"><?php if($page>1): ?><a href="<?= e(url('material.php?id='.$id.'&related_page='.($page-1))) ?>">Назад</a><?php endif; ?><?php if(count($rows)>50&&$page<100000): ?><a href="<?= e(url('material.php?id='.$id.'&related_page='.($page+1))) ?>">Далее</a><?php endif; ?></div></section><?php
}

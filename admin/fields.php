<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
    require_permission('manage_types');$user=current_user();if(!materials_ready()){redirect('admin/');}
     $settings=site_settings();$types=content_types();$kinds=field_registry_kind_labels();$rows=field_registry_rows();$context=field_registry_context();$common=common_field_catalog();
    $type=is_string($_GET['type']??null)?$_GET['type']:'';
    $kind=is_string($_GET['kind']??null)?$_GET['kind']:'';
    $selected=is_string($_GET['field']??null)?$_GET['field']:'';
    $q=is_string($_GET['q']??null)?trim($_GET['q']):'';
    $canBlocks=has_permission($user,'manage_blocks');$canViews=has_permission($user,'manage_views');$canLayouts=is_superadmin($user);
    $details=null;$list=[];
    foreach($rows as $field){
        if($field['key']===$selected){$details=$field;}
        if($type==='standard'&&(int)$field['id']!==0){continue;}
        if($type==='common'){continue;}
        if($type===''&&(int)$field['id']>0&&field_shared_key($settings,(int)$field['id'])!==''){continue;}
        if((int)$field['id']>0&&!field_attachment_enabled($settings,(int)$field['id'])){continue;}
        if($type!==''&&$type!=='standard'&&(int)$field['type_id']!==(int)$type){continue;}
        if($kind!==''&&$field['field_type']!==$kind){continue;}
        if($q!==''&&stripos($field['machine_name'],$q)===false&&preg_match('/'.preg_quote($q,'/').'/iu',$field['label'].' '.$field['type_label'])!==1){continue;}
        $list[]=$field;
    }
    if($selected!==''&&!$details){not_found();}
}catch(Throwable $e){unavailable($e);}
page_start('Поля',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / Поля</p><h1>Поля</h1></div><a class="button" href="#new-field">Добавить новое поле</a></div>
<p><strong>Стандартные</strong> — встроенные поля CMS. <strong>Общие</strong> создаются администратором и подключаются к любым типам. <strong>Поля типов материалов</strong> принадлежат одному типу. Показ читателям — отдельная настройка каждого подключения.</p>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($context['invalid']): ?><p class="notice error">Не удалось прочитать часть настроек: <?= e(implode(', ',$context['invalid'])) ?>. Сведения об использовании могут быть неполными.</p><?php endif; ?>
<section class="panel" id="new-field"><h2>Добавить новое поле</h2><p><a class="button" href="<?= e(url('admin/common-field.php')) ?>">Создать общее поле</a></p><p>Или создайте поле только для одного типа материала:</p><form action="<?= e(url('admin/field-edit.php')) ?>" method="get"><input type="hidden" name="return" value="fields"><label for="new-type">Тип материала</label><select id="new-type" name="type" required><option value="">— Выберите тип —</option><?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['label']) ?></option><?php endforeach; ?></select><div class="form-actions"><button>Продолжить</button></div></form></section>
<section class="panel"><h2>Реестр полей</h2><form method="get"><div class="fields">
<div><label for="type">Принадлежность</label><select id="type" name="type"><option value="">Все поля</option><option value="standard" <?= $type==='standard'?'selected':'' ?>>Стандартные</option><option value="common" <?= $type==='common'?'selected':'' ?>>Общие поля</option><?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>" <?= (string)$t['id']===$type?'selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select></div>
<div><label for="kind">Вид поля</label><select id="kind" name="kind"><option value="">Все виды</option><?php foreach($kinds as $k=>$label): ?><option value="<?= e($k) ?>" <?= $k===$kind?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div><label for="q">Поиск</label><input id="q" name="q" value="<?= e($q) ?>"></div></div><div class="form-actions"><button>Найти</button><a href="<?= e(url('admin/fields.php')) ?>">Сбросить</a></div></form>
<?php if($type===''||$type==='common'): ?>
<h3>Общие поля</h3><div class="table-wrap"><table><thead><tr><th>Название</th><th>Системное имя</th><th>Вид</th><th>Подключено к типам</th><th>Действия</th></tr></thead><tbody>
<?php $commonCount=0;foreach($common as $key=>$item):$d=$item['definition'];if($kind!==''&&$kind!==$d['field_type']){continue;}if($q!==''&&stripos($d['machine_name'],$q)===false&&preg_match('/'.preg_quote($q,'/').'/iu',$d['label'])!==1){continue;}$commonCount++;$activeCount=count(array_filter($item['attachments'],static fn($f)=>$f['attached'])); ?>
<tr><td><?= e($d['label']) ?></td><td><code><?= e($d['machine_name']) ?></code></td><td><?= e($kinds[$d['field_type']]??$d['field_type']) ?></td><td><?= $activeCount ?> из <?= count($types) ?><?= $item['conflict']?' · конфликт определений':'' ?></td><td><a href="<?= e(url('admin/common-field.php?key='.$key)) ?>">Настроить и подключить</a><?php if($canBlocks&&!$item['conflict']): ?> · <a href="<?= e(url('admin/block-edit.php?kind=material_common_field&common_key='.$key)) ?>">Создать общий блок</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php if(!$commonCount): ?><p>Общих полей нет.</p><?php endif; ?>
<?php endif; ?>
<?php if($type!=='common'): ?><h3><?= $type===''?'Стандартные поля и поля типов материалов':'Поля выбранной категории' ?></h3><p>Найдено: <?= count($list) ?></p><div class="table-wrap"><table><thead><tr><th>Название</th><th>Системное имя</th><th>Вид</th><th>Принадлежность</th><th>На сайте</th><th>Автоматическое отображение</th><th>Использование</th><th>Действия</th></tr></thead><tbody>
<?php foreach($list as $f): $u=field_registry_usage($f,$context);$custom=(int)$f['id']>0; ?><tr><td><a href="<?= e(url('admin/fields.php?field='.$f['key'].'#usage')) ?>"><?= e($f['label']) ?></a></td><td><code><?= e($f['machine_name']) ?></code></td><td><?= e($kinds[$f['field_type']]??$f['field_type']) ?></td><td><?php if($custom): ?><a href="<?= e(url('admin/type-fields.php?id='.$f['type_id'])) ?>"><?= e($f['type_label']) ?></a><?php else: ?>Все типы<?php endif; ?></td><td><?= $custom?($f['public_flag']?'Да':'Нет'):'По компоновке' ?></td><td><?= $custom?e(field_display_positions()[field_display_position($settings,(int)$f['id'])]):'По компоновке' ?></td><td><a href="<?= e(url('admin/fields.php?field='.$f['key'].'#usage')) ?><?= e(field_registry_usage_summary($u)) ?></a></td><td class="actions"><?php if($custom): ?><a href="<?= e(url('admin/field-edit.php?type='.$f['type_id'].'&id='.$f['id'].'&return=fields')) ?>">Изменить</a> <?php if($shared=field_shared_key($settings,(int)$f['id'])): ?><a href="<?= e(url('admin/common-field.php?key='.$shared)) ?>">Общее поле</a><?php else: ?><a href="<?= e(url('admin/common-field.php?source='.$f['id'])) ?>">Сделать общим</a> <a href="<?= e(url('admin/field-delete.php?type='.$f['type_id'].'&id='.$f['id'].'&return=fields')) ?>">Удалить</a><?php endif; ?><?php endif; ?><?php if($canBlocks&&$f['public_flag']): ?> <a href="<?= e(url('admin/block-edit.php?kind='.$f['block_kind'].($custom?'&field_id='.$f['id']:''))) ?>">Создать блок</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div><p class="muted">Счётчики показывают связи настроек, а не число страниц, на которых поле видно. Условные размещения зависят от материала, его данных и собственной компоновки. Архив прежних настроек не учитывается. Штатные шаблоны и код расширений не анализируются.</p><?php endif; ?></section>
<?php if($details): $u=field_registry_usage($details,$context);$regions=block_regions(); ?>
<section class="panel" id="usage"><h2>Использование: <?= e($details['label']) ?> (<?= e($details['type_label']) ?>)</h2>
<h3>Блоки</h3><?php if(!$u['blocks']): ?><p>Нет настроенных блоков.</p><?php else: ?><ul><?php foreach($u['blocks'] as $b): ?><li><?php if($canBlocks): ?><a href="<?= e(url('admin/block-edit.php?id='.$b['id'])) ?>"><?= e($b['label']) ?></a><?php else: ?><?= e($b['label']) ?><?php endif; ?> — <?= e(['direct'=>'Отдельное поле','group'=>'Условно через группу полей','view'=>'Через Arrays'][$b['match']]) ?><?= $b['enabled']?'':' · отключён' ?></li><?php endforeach; ?></ul><?php endif; ?>
<h3>Обычные размещения блоков</h3><?php if(!$u['placements']): ?><p>Нет.</p><?php else: ?><ul><?php foreach($u['placements'] as $p): ?><li><?php if($canBlocks): ?><a href="<?= e(url('admin/block-placement.php?id='.$p['placement_id'])) ?>"><?= e($p['label']) ?></a><?php else: ?><?= e($p['label']) ?><?php endif; ?> — <?= e($regions[$p['region']]??$p['region']) ?> · <?= e(block_scopes()[$p['page_scope']]??$p['page_scope']) ?><?= $p['enabled']&&$p['block_enabled']?'':' · отключено' ?></li><?php endforeach; ?></ul><?php endif; ?>
<h3>Компоновки страниц</h3><?php if(!$u['layouts']&&!$u['excluded']): ?><p>Нет.</p><?php else: ?><div class="table-wrap"><table><thead><tr><th>Вид страницы</th><th>К каким страницам применяется</th><th>Блок</th><th>Регион и порядок</th><th>Условия вывода</th></tr></thead><tbody><?php foreach(array_merge($u['layouts'],$u['excluded']) as $l): $p=$l['placement'];$b=$u['blocks'][$p['block_id']];$label=layout_target_usage_label($l['scope'],$l['level'],$l['id']); ?><tr><td><?= e(page_type_labels()[$l['scope']]??$l['scope']) ?></td><td><?php if($canLayouts): ?><a href="<?= e(url(page_presentation_url($l['scope'],$l['level'],$l['id']))) ?>"><?= e($label) ?></a><?php else: ?><?= e($label) ?><?php endif; ?></td><td><?= e($b['label']) ?></td><td><?= e($regions[$p['region']]??$p['region']) ?> · <?= e($p['weight']) ?></td><td><?= e($l['explanation']) ?></td></tr><?php endforeach; ?></tbody></table></div><p class="muted">Перечислены настройки действующих компоновок. Заведомо неприменимые размещения показаны с причиной и не входят в счётчик. Собственная компоновка материала может заменить общую.</p><?php endif; ?>
<h3>Массивы данных (Arrays)</h3><?php if(!$u['views']): ?><p>Нет.</p><?php else: ?><ul><?php foreach($u['views'] as $v): ?><li><?php if($canViews): ?><a href="<?= e(url('admin/view-edit.php?id='.$v['id'])) ?>"><?= e($v['label']) ?></a><?php else: ?><?= e($v['label']) ?><?php endif; ?> — <?= e(implode(', ',$v['roles'])) ?><?= $v['enabled']?'':' · отключено' ?></li><?php endforeach; ?></ul><?php endif; ?>
</section><?php endif; ?>
<?php page_end(); ?>

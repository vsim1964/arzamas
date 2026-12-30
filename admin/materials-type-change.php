<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$batch=null;$report=null;$error='';$ids=[];$targetId=0;$returnType=0;
try{
    $user=require_material_access();
    if(!is_superadmin($user)){access_denied();}
    if(!materials_ready()){redirect('admin/');}
    if($_SERVER['REQUEST_METHOD']!=='POST'){redirect('admin/materials.php');}
    verify_csrf();$returnType=material_id($_POST['return_type']??'');
    try{
        $ids=bulk_ids(post_string('ids'));
        $targetId=material_id($_POST['target']??'');
        $batch=type_conversion_batch_plan($ids,$targetId);
        if(post_string('apply')==='1'){
            $report=change_material_types($ids,$targetId,post_string('plan_token'),post_string('confirm_remove')==='1');
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}catch(Throwable $error){unavailable($error);}
page_start('Массовое изменение типа',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Управление материалами</a> / Изменение типа</p>
<section class="panel">
<h1>Массовое изменение типа материалов</h1>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($report): ?>
<p class="notice">Преобразовано: <?= count($report['converted']) ?>. Уже имели выбранный тип: <?= count($report['skipped']) ?>. Входящих связей от других материалов сохранено: <?= count($report['kept']) ?>, удалено: <?= count($report['removed']) ?>.</p>
<ul><?php foreach($report['converted'] as $id=>$title): ?><li><a href="<?= e(url('admin/material-edit.php?id='.$id)) ?>"><?= e($title) ?></a></li><?php endforeach; ?></ul>
<?php render_type_conversion_incoming(array_merge($report['kept'],$report['removed']),true); ?>
<h2>Связи преобразованных материалов</h2>
<?php render_type_conversion_outgoing($report['outgoing'],true); ?>
<?php elseif($batch): ?>
<h2>Предварительная проверка: <?= e($batch['target']['label']) ?></h2>
<p>Преобразуется <?= count($batch['items']) ?> материалов. Пропускается <?= count($batch['skipped']) ?> (уже нужного типа). Заголовки, тексты, изображения, адреса и статусы сохраняются. Совместимые дополнительные поля и термины переносятся автоматически; прежние значения архивируются.</p>
<?php foreach($batch['items'] as $id=>$item): ?>
<details><summary><?= e($item['title']) ?> (<?= e($item['source']['label']) ?>)</summary>
<p><a href="<?= e(url('admin/material-type-change.php?id='.$id.'&type='.$targetId)) ?>">Преобразовать отдельно с ручным заполнением полей</a></p>
<h3>Значения нового типа</h3>
<dl class="custom-values"><?php foreach($item['plan']['definitions'] as $field): $value=$item['plan']['values'][(int)$field['id']]??''; ?><dt><?= e($field['label']) ?></dt><dd><?= e(is_array($value)?implode(', ',array_map(fn($v)=>'№'.$v,$value)):$value) ?></dd><?php endforeach; ?></dl>
<p>Термины (ID): <?= e(implode(', ',$item['plan']['terms'])) ?></p>
<h3>Архивируемые значения</h3><?php render_type_conversion_snapshot($item['plan']['snapshot']); ?>
</details>
<?php endforeach; ?>
<?php if($batch['skipped']): ?><details><summary>Пропущенные материалы</summary><ul><?php foreach($batch['skipped'] as $title): ?><li><?= e($title) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<h2>Входящие связи от материалов вне преобразуемой группы</h2>
<?php render_type_conversion_incoming($batch['incoming']); ?>
<h2>Связи из преобразуемых материалов</h2>
<?php render_type_conversion_outgoing(type_conversion_outgoing($batch['items'])); ?>
<p>Связи между преобразуемыми материалами переносятся по совместимым полям нового типа; остальные сохраняются в архиве прежних значений и перестают быть действующими.</p>
<?php if($batch['errors']): ?>
<p class="notice error">Массовое преобразование остановлено. Заполните обязательные поля при индивидуальном преобразовании:</p>
<ul><?php foreach($batch['errors'] as $issue): ?><li><?= e($issue) ?></li><?php endforeach; ?></ul>
<?php elseif($batch['items']): ?>
<form method="post">
<?= csrf_field() ?><input type="hidden" name="return_type" value="<?= e($returnType) ?>">
<input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="target" value="<?= $targetId ?>">
<input type="hidden" name="plan_token" value="<?= e($batch['token']) ?>">
<?php render_type_conversion_confirm($batch['incoming']); ?>
<label class="checkbox-label"><input type="checkbox" name="apply" value="1" required> Проверил перенос полей, терминов и связей между выбранными материалами.</label>
<div class="form-actions"><button type="submit">Преобразовать все проверенные материалы</button></div>
</form>
<?php endif; ?>
<?php endif; ?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Вернуться к списку материалов</a></p>
</section>
<?php if($returnType&&content_type($returnType)): ?><p><a href="<?= e(url('admin/type-delete.php?id='.$returnType)) ?>">Вернуться к проверке удаления типа</a></p><?php endif; ?>
<?php page_end(); ?>

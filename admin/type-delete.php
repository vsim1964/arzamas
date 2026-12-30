<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';$report=null;
try{
    $user=require_admin();if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            if(post_string('confirmed')!=='1'){throw new InvalidArgumentException('Подтвердите план удаления.');}
            $report=type_deletion_apply($id,post_string('token'),$user);
        }catch(InvalidArgumentException $e){$errorMessage=$e->getMessage();}
        catch(PDOException $e){error_log('CMS type deletion: '.$e->getCode());$errorMessage='База данных отклонила удаление. Все изменения отменены; повторите проверку.';}
    }
    $plan=$report??type_deletion_plan(database(),$id);
}catch(Throwable $error){unavailable($error);}
page_start('Удаление типа',true);
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a> / Удаление</p>
<section class="panel"><h1><?= $report?'Удалён тип':'Удаление типа' ?> «<?= e($type['label']) ?>»</h1>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($report): ?>
<p class="notice">Тип удалён. Общие определения, словари, стандартные поля и материалы других типов сохранены.</p>
<h2>Выполненные действия</h2><?php render_type_deletion_rows($report['changes']); ?>
<p><a href="<?= e(url('admin/types.php?deleted=1')) ?>">К списку типов</a></p>
<?php else: ?>
<p>Системное имя: <code><?= e($type['machine_name']) ?></code>. Перед необратимой операцией создайте резервную копию базы и файлов.</p>
<h2>Что препятствует удалению</h2>
<?php if($plan['blockers']): ?><p class="notice error">Устраните перечисленные зависимости, затем откройте эту страницу снова.</p><?php else: ?><p class="notice">Блокирующих зависимостей нет.</p><?php endif; ?>
<?php render_type_deletion_rows($plan['blockers']); ?>
<?php if($plan['materials']&&!type_deletion_protected($type)): ?>
<details><summary>Материалы: <?= count($plan['materials']) ?></summary><ul>
<?php foreach($plan['materials'] as $m): ?><li><a href="<?= e(url('admin/material-edit.php?id='.$m['id'])) ?>"><?= e($m['title']) ?></a> — <?= e(material_statuses()[$m['status']]??$m['status']) ?></li><?php endforeach; ?></ul></details>
<?php $ids=array_map('intval',array_column($plan['materials'],'id')); ?>
<?php if(count($ids)<=250): ?><form method="post" action="<?= e(url('admin/materials-type-change.php')) ?>"><?= csrf_field() ?><input type="hidden" name="return_type" value="<?= e($id) ?>">
<input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>">
<label for="target">Преобразовать все материалы в другой тип</label><select id="target" name="target" required><option value="">Выберите тип</option><?php foreach(content_types() as $t): if((int)$t['id']===$id){continue;} ?><option value="<?= e($t['id']) ?>"><?= e($t['label']) ?></option><?php endforeach; ?></select>
<button>Проверить преобразование</button></form><?php endif; ?>
<?php if(count($ids)<=5000): ?><form method="post" action="<?= e(url('admin/bulk.php')) ?>"><?= csrf_field() ?><input type="hidden" name="return_type" value="<?= e($id) ?>">
<input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>"><input type="hidden" name="section" value="materials"><input type="hidden" name="scope" value="0"><input type="hidden" name="operation" value="delete"><input type="hidden" name="stage" value="preview">
<button class="danger">Проверить удаление всех материалов</button></form><?php endif; ?>
<p><a href="<?= e(url('admin/materials.php?type%5B%5D='.$id.'&size=all')) ?>">Открыть список материалов (в том числе для обработки по частям)</a></p>
<?php endif; ?>
<h2>Что будет удалено или очищено вместе с типом</h2>
<?php render_type_deletion_rows($plan['changes']); ?>
<p>Стандартные поля, определения общих полей, словари и термины, общие блоки и данные других типов сохраняются. Массивы и поля-ссылки, имеющие зависимость, надо настроить отдельно: система не изменяет их назначение автоматически.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($plan['token']) ?>">
<label class="checkbox-label"><input type="checkbox" name="confirmed" value="1" required <?= $plan['blockers']?'disabled':'' ?>> Подтверждаю удаление типа и перечисленных объектов и настроек</label>
<div class="form-actions"><button class="danger" <?= $plan['blockers']?'disabled':'' ?>>Удалить тип и очистить зависимости</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form>
<?php endif; ?></section><?php page_end(); ?>

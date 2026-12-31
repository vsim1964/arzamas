<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
$errors=[];$plan=null;$target=null;$values=[];$terms=[];
try{
    $user=require_material_access();
    if(!is_superadmin($user)){access_denied();}
    if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');
    $row=$id?material_find($id):null;
    $source=$id?content_type_for_material($id):null;
    if(!$row||!$source){not_found();}
    $sourceId=(int)$source['id'];
    $return=($_GET['return']??'')==='material'?'&return=material':'';
    $editPath='admin/material-edit.php?id='.$id.$return;
    $targetId=material_id($_GET['type']??'');
    $types=array_values(array_filter(content_types(),fn($t)=>(int)$t['id']!==$sourceId));
    if($targetId&&$targetId!==$sourceId){$target=content_type($targetId);}
    if($target){
        $plan=type_conversion_plan($id,$source,$target);
        $values=$plan['values'];$terms=$plan['terms'];
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        if($_POST===[]&&(int)($_SERVER['CONTENT_LENGTH']??0)>0){$errors[]='Запрос слишком велик.';}
        else{
            verify_csrf();
            if(!$target||post_string('form_complete')!=='1'||material_id($_POST['source_type']??'')!==$sourceId){$errors[]='Форма неполная или тип материала изменился. Повторите выбор.';}
            elseif(!hash_equals($plan['token'],post_string('plan_token'))){$errors[]='Данные изменились после предварительного просмотра. Проверьте обновлённые значения.';}
            else{
                try{
                    $report=change_material_type($id,$sourceId,$targetId,post_string('plan_token'),$_POST['custom']??[],$_POST['terms']??[],post_string('confirm_remove')==='1');
                    start_session();$_SESSION['type_conversion_report']=['id'=>$id,'report'=>$report];
                    redirect($editPath.'&type_changed=1');
                }catch(InvalidArgumentException $error){
                    $errors[]=$error->getMessage();
                    [$values]=submitted_fields($plan['definitions'],$_POST['custom']??[],$id);
                    try{$terms=validated_term_ids($plan['groups'],$_POST['terms']??[],false);taxonomy_dependency_validate_selection($plan['groups'],$terms);}catch(InvalidArgumentException $e){$errors[]=$e->getMessage();}
                }
            }
        }
    }
    $history=$plan['history']??type_conversion_history($id);
}catch(Throwable $error){unavailable($error);}
page_start('Изменение типа материала',true);
?>
<p><a href="<?= e(url($editPath)) ?>">Редактирование материала</a> / Изменение типа</p>
<section class="panel">
<h1>Изменить тип материала</h1>
<h2><?= e($row['title']) ?></h2>
<p>Текущий тип: <strong><?= e($source['label']) ?></strong></p>
<p>Заголовок, текст, изображения, даты, статус, ID и короткий адрес сохранятся. Несохранённые изменения из предыдущей формы не переносятся.</p>
<?php foreach($errors as $error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endforeach; ?>
<form method="get" action="<?= e(url('admin/material-type-change.php')) ?>">
<input type="hidden" name="id" value="<?= $id ?>">
<?php if($return): ?><input type="hidden" name="return" value="material"><?php endif; ?>
<label for="type">Новый тип материала</label>
<select id="type" name="type" required><option value="">— Выберите тип —</option>
<?php foreach($types as $type): ?><option value="<?= (int)$type['id'] ?>" <?= (int)$type['id']===$targetId?'selected':'' ?>><?= e($type['label']) ?></option><?php endforeach; ?>
</select>
<div class="form-actions"><button type="submit">Предварительный просмотр полей</button><a href="<?= e(url($editPath)) ?>">Отмена</a></div>
</form>
<?php if($target&&$plan): ?>
<h2 class="field-heading">Поля нового типа: <?= e($target['label']) ?></h2>
<p>Совместимые значения уже подставлены. Заполните недостающие поля и проверьте классификацию. Значения прежнего типа будут сохранены в архиве.</p>
<h3>Входящие типизированные связи</h3>
<?php render_type_conversion_incoming($plan['incoming']); ?>
<details><summary>Значения текущего типа (для ручного переноса)</summary><?php render_type_conversion_snapshot($plan['snapshot']); ?></details>
<form method="post" action="<?= e(url('admin/material-type-change.php?id='.$id.'&type='.$targetId.$return)) ?>">
<?= csrf_field() ?>
<input type="hidden" name="source_type" value="<?= $sourceId ?>">
<input type="hidden" name="plan_token" value="<?= e($plan['token']) ?>">
<?php if(!$plan['definitions']): ?><p>У нового типа нет дополнительных полей.</p><?php endif; ?>
<?php foreach($plan['definitions'] as $field){render_custom_field($field,$values[(int)$field['id']]??'',$id);} ?>
<?php render_taxonomy_fields($plan['groups'],$terms); ?>
<?php render_type_conversion_confirm($plan['incoming']); ?>
<input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button type="submit">Изменить тип и сохранить</button><a href="<?= e(url($editPath)) ?>">Отмена</a></div>
</form>
<?php endif; ?>
<h2 class="field-heading">Архив значений прежних типов</h2>
<?php if(!$history): ?><p>Пока нет записей.</p><?php endif; ?>
<?php foreach($history as $entry): ?><details><summary><?= e($entry['created_at']) ?> — <?= e($entry['source_type_label']) ?> → <?= e($entry['target_type_name']) ?></summary><?php render_type_conversion_snapshot($entry['snapshot']); ?></details><?php endforeach; ?>
</section>
<script src="<?= e(url('assets/js/references.js')) ?>" defer></script>
<?php ?><script src="<?= e(url('assets/js/field-image.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

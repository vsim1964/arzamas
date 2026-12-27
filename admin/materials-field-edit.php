<?php
declare(strict_types=1);
require_once __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/types/bulk-fields.php';
require_installation();
$error='';$selection=null;$plan=null;$result=null;$ids=[];$fieldId=0;$mode='empty';$value='';$confirmation='';
try{
    $user=require_material_access();if(!materials_ready()){redirect('admin/');}
    if($_SERVER['REQUEST_METHOD']!=='POST'){redirect('admin/materials.php');}
    verify_csrf();start_session();
    try{
        $stage=post_string('field_stage','choose');
        if($stage==='apply'){
            $saved=$_SESSION['bulk_field_preview']??null;unset($_SESSION['bulk_field_preview']);
            if(!is_array($saved)||$saved['user']!==(int)$user['id']||time()-$saved['time']>1800||
                !hash_equals($saved['confirmation'],post_string('confirmation'))||post_string('confirmed')!=='1'){
                throw new InvalidArgumentException('Подтверждение отсутствует или устарело. Выберите материалы снова.');
            }
            $result=bulk_field_apply($saved['ids'],$saved['field'],$saved['mode'],$saved['value'],$saved['digest'],(int)$user['id']);
        }else{
            unset($_SESSION['bulk_field_preview']);
            if(!in_array($stage,['choose','value','preview'],true)){throw new InvalidArgumentException('Неизвестное действие.');}
            $ids=bulk_ids(post_string('ids'));$selection=bulk_field_selection($ids,$user);
            if($stage!=='choose'){
                $fieldId=material_id($_POST['field']??'');
                if(!isset($selection['fields'][$fieldId])){throw new InvalidArgumentException('Выберите совместимое поле.');}
            }
            if($stage==='preview'){
                $mode=post_string('mode');
                $raw=is_array($_POST['custom']??null)?($_POST['custom'][$fieldId]??''):'';
                $value=$raw;
                $plan=bulk_field_plan($ids,$fieldId,$mode,$raw,$user);
                if($plan['changed']){
                    $confirmation=bin2hex(random_bytes(32));
                    $_SESSION['bulk_field_preview']=['ids'=>$ids,'field'=>$fieldId,'mode'=>$mode,'value'=>$plan['value'],'digest'=>$plan['token'],'confirmation'=>$confirmation,'user'=>(int)$user['id'],'time'=>time()];
                }
            }
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}catch(Throwable $error){unavailable($error);}
page_start('Массовое редактирование поля',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Управление материалами</a></p>
<section class="panel"><h1>Изменить значение поля</h1>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($result): ?>
<p class="notice">Изменено: <?= $result['changed'] ?>. Сохранены непустые: <?= $result['skipped'] ?>. Уже имели новое значение: <?= $result['unchanged'] ?>.</p>
<?php elseif($plan): ?>
<h2>Предварительная проверка: <?= e($plan['entry']['field']['label']) ?></h2>
<p>Будет изменено: <strong><?= $plan['changed'] ?></strong>. Сохранится без изменения: <?= $plan['skipped']+$plan['unchanged'] ?>. Режим: <?= $mode==='empty'?'Заполнить только пустые':'Заменить все значения' ?>.</p>
<p>Другие поля, основной текст, адреса и статусы материалов не изменятся. Дата последнего изменения обновится только у изменённых материалов.</p>
<div class="table-wrap"><table><thead><tr><th>Материал</th><th>Прежнее значение</th><th>После операции</th><th>Действие</th></tr></thead><tbody>
<?php foreach($plan['items'] as $item): ?><tr><td><?= e($item['title']) ?><br><small><?= e($item['type_label']) ?></small></td><td><?= e(bulk_field_text($item['field'],$item['old'],$user)) ?></td><td><?= e(bulk_field_text($item['field'],$item['state']==='changed'?$item['new']:$item['old'],$user)) ?></td><td><?= e(['changed'=>'Изменить','skipped'=>'Сохранить непустое','unchanged'=>'Без изменений'][$item['state']]) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($plan['changed']): ?>
<form method="post" action="<?= e(url('admin/materials-field-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="field_stage" value="apply"><input type="hidden" name="confirmation" value="<?= e($confirmation) ?>">
<label class="checkbox-label"><input type="checkbox" name="confirmed" value="1" required> Проверил список. Применить изменение ко всей группе.</label>
<div class="form-actions"><button type="submit">Сохранить значения</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form>
<?php else: ?><p>Изменений не требуется.</p><?php endif; ?>
<?php elseif($selection): ?>
<p>Выбрано материалов: <?= count($selection['ids']) ?>. Доступны поля, присутствующие во всех выбранных типах, с совместимыми настройками.</p>
<?php if(!$selection['fields']): ?><p class="notice">Нет общих совместимых дополнительных полей. Выберите материалы одного типа либо типов с подключённым общим полем.</p>
<?php else: ?>
<form method="post" action="<?= e(url('admin/materials-field-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>">
<input type="hidden" name="field_stage" value="value"><label for="field">Поле</label><select id="field" name="field" required><option value="">— Выберите поле —</option>
<?php foreach($selection['fields'] as $fid=>$entry): ?><option value="<?= $fid ?>" <?= $fieldId===$fid?'selected':'' ?>><?= e($entry['field']['label'].' — '.$entry['field']['machine_name']) ?></option><?php endforeach; ?></select><button>Выбрать поле</button></form>
<?php if(isset($selection['fields'][$fieldId])): $f=$selection['fields'][$fieldId]['field']; ?>
<form method="post" action="<?= e(url('admin/materials-field-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>"><input type="hidden" name="field" value="<?= $fieldId ?>"><input type="hidden" name="field_stage" value="preview">
<h2>Новое значение: <?= e($f['label']) ?></h2>
<?php render_custom_field($f,$value); ?>
<fieldset><legend>Режим</legend>
<label class="checkbox-label"><input type="radio" name="mode" value="empty" <?= $mode==='replace'?'':'checked' ?>> Заполнить только пустые поля</label>
<label class="checkbox-label"><input type="radio" name="mode" value="replace" <?= $mode==='replace'?'checked':'' ?>> Заменить все значения</label></fieldset>
<div class="form-actions"><button>Предварительный просмотр</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form>
<?php endif; ?><?php endif; ?><?php endif; ?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Вернуться к списку материалов</a></p></section>
<script src="<?= e(url('assets/js/references.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

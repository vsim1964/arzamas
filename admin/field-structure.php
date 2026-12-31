<?php
declare(strict_types=1);
require_once __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';$plan=null;$result=null;$back='admin/types.php';$ids=[];$scope=0;$action='';$position='';$choose=false;$token='';
try{
    $user=require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST'){http_response_code(405);header('Allow: POST');exit;}
    verify_csrf();start_session();
    try{
        $stage=post_string('field_settings_stage','choose');
        if($stage==='apply'){
            $saved=$_SESSION['field_settings_preview']??null;unset($_SESSION['field_settings_preview']);
            if(!is_array($saved)||$saved['user']!==(int)$user['id']||time()-$saved['time']>1800||
                !hash_equals($saved['token'],post_string('token'))||post_string('confirmed')!=='1'){
                throw new InvalidArgumentException('Подтверждение отсутствует или устарело. Выберите поля снова.');
            }
            $scope=$saved['scope'];$back='admin/type-fields.php?id='.$scope;
            $result=field_structure_apply(database(),$scope,$saved['ids'],$saved['action'],$saved['position'],$saved['digest']);
        }else{
            unset($_SESSION['field_settings_preview']);
            if(!in_array($stage,['choose','preview'],true)){throw new InvalidArgumentException('Неизвестная операция.');}
            $scope=material_id(post_string('scope'));$back='admin/type-fields.php?id='.$scope;
            $ids=bulk_ids(post_string('ids'));$action=post_string('operation');$position=post_string('position');
            if(!in_array($action,field_structure_actions(),true)||count($ids)>250||!content_type($scope)){throw new InvalidArgumentException('Выберите от 1 до 250 полей существующего типа.');}
            foreach($ids as $id){if(!content_field($scope,$id)){throw new InvalidArgumentException('Выбранное поле отсутствует или относится к другому типу.');}}
            if($stage==='choose'&&$action==='field_position'){$choose=true;}
            else{
                $plan=field_structure_plan(database(),$scope,$ids,$action,$position);
                if(!$plan['blocked']&&$plan['changed']){
                    $token=bin2hex(random_bytes(32));$_SESSION['field_settings_preview']=[
                        'scope'=>$scope,'ids'=>$ids,'action'=>$action,'position'=>$position,'digest'=>$plan['digest'],
                        'token'=>$token,'time'=>time(),'user'=>(int)$user['id']];
                }
            }
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}catch(Throwable $e){unavailable($e);}
page_start('Настройки полей',true);
?>
<p><a href="<?= e(url($back)) ?>">Вернуться к полям типа</a></p>
<section class="panel"><h1>Массовая настройка полей</h1>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($result!==null): ?><p class="notice">Изменено полей: <?= e($result) ?>.</p><?php endif; ?>
<?php if($choose): ?>
<form method="post" action="<?= e(url('admin/field-structure.php')) ?>"><?= csrf_field() ?>
<input type="hidden" name="field_settings_stage" value="preview"><input type="hidden" name="scope" value="<?= e($scope) ?>"><input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>"><input type="hidden" name="operation" value="<?= e($action) ?>">
<label for="position">Место автоматического отображения</label><select id="position" name="position" required><option value="">— Выберите —</option><?php foreach(layout_field_position_options() as $key=>$label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?></select>
<p>Выбрано полей: <?= count($ids) ?>. Блоки, их размещения и массивы данных не меняются.</p><div class="form-actions"><button>Предварительная проверка</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form>
<?php elseif($plan!==null): ?>
<h2><?= e(bulk_actions()[$action]) ?></h2>
<p>Настройки изменятся только у выбранных полей этого типа. Значения, места размещения блоков и представления данных сохраняются.</p>
<div class="table-wrap"><table><thead><tr><th>Поле</th><th>Сейчас</th><th>После операции</th><th>Результат проверки</th></tr></thead><tbody>
<?php foreach($plan['rows'] as $row): ?><tr><td><?= e($row['label']) ?></td><td><?= e($row['old']) ?></td><td><?= e($row['new']) ?></td><td><?= e($row['error']?:($row['change']?'Будет изменено':'Без изменений')) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if($plan['blocked']): ?><p class="notice error">Операция заблокирована: обязательные поля нельзя оставить пустыми у существующих материалов. Ни одно поле не изменено.</p>
<?php foreach($plan['rows'] as $row): if(!$row['error']){continue;}$examples=field_structure_missing_examples(database(),content_field($scope,$row['id']),$user); ?>
<h3><?= e($row['label']) ?></h3><p><?= e($row['error']) ?></p>
<?php if($examples): ?><ul><?php foreach($examples as $example): ?><li><?php if($example['edit']): ?><a href="<?= e(url('admin/material-edit.php?id='.$example['id'].'#additional-fields')) ?>"><?= e($example['title']) ?></a><?php else: ?><?= e($example['title']) ?><?php endif; ?> · №<?= e($example['id']) ?></li><?php endforeach; ?></ul><?php endif; ?>
<p class="muted">Показано до 20 первых материалов, доступных вам для чтения. Заполните отсутствующие значения и повторите операцию либо оставьте поле необязательным.</p><?php endforeach; ?>

<?php elseif(!$plan['changed']): ?><p>Изменений не требуется.</p>
<?php else: ?><form method="post" action="<?= e(url('admin/field-structure.php')) ?>"><?= csrf_field() ?><input type="hidden" name="field_settings_stage" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>"><label class="checkbox-label"><input type="checkbox" name="confirmed" value="1" required> Проверил список. Применить ко всей группе.</label><div class="form-actions"><button>Сохранить настройки</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form><?php endif; ?>
<?php endif; ?>
<p><a href="<?= e(url($back)) ?>">К списку полей</a></p></section>
<?php page_end(); ?>

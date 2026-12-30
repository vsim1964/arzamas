<?php
declare(strict_types=1);
require_once __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';$selection=null;$plan=null;$result=null;$ids=[];$action='';$vocabId=0;$termId=0;$replacementId=0;$confirmation='';$terms=[];
try{
    $user=require_material_access();if(!materials_ready()){redirect('admin/');}
    if($_SERVER['REQUEST_METHOD']!=='POST'){redirect('admin/materials.php');}
    verify_csrf();start_session();
    try{
        $stage=post_string('term_stage','choose');
        if($stage==='apply'){
            $saved=$_SESSION['bulk_term_preview']??null;unset($_SESSION['bulk_term_preview']);
            if(!is_array($saved)||$saved['user']!==(int)$user['id']||time()-$saved['time']>1800||
                !hash_equals($saved['confirmation'],post_string('confirmation'))||post_string('confirmed')!=='1'){
                throw new InvalidArgumentException('Подтверждение отсутствует или устарело. Выберите материалы снова.');
            }
            $action=$saved['action'];
            $result=bulk_term_apply($saved['ids'],$action,$saved['vocab'],$saved['term'],$saved['replacement'],$saved['digest'],(int)$user['id']);
        }else{
            unset($_SESSION['bulk_term_preview']);
            if(!in_array($stage,['choose','term','preview'],true)){throw new InvalidArgumentException('Неизвестное действие.');}
            $action=post_string('operation');
            if(!isset(bulk_term_actions()[$action])){throw new InvalidArgumentException('Выберите действие с рубриками.');}
            $ids=bulk_ids(post_string('ids'));$selection=bulk_term_selection($ids,$user);
            if($stage!=='choose'){
                $vocabId=material_id($_POST['vocab']??'');
                if(!isset($selection['vocabularies'][$vocabId])){throw new InvalidArgumentException('Выберите общий словарь.');}
                $terms=taxonomy_tree(vocabulary_terms($vocabId));
            }
            if($stage==='preview'){
                $termId=material_id($_POST['term']??'');
                $replacementId=material_id($_POST['replacement']??'');
                $plan=bulk_term_plan($ids,$action,$vocabId,$termId,$replacementId,$user);
                if($plan['changed']){
                    $confirmation=bin2hex(random_bytes(32));
                    $_SESSION['bulk_term_preview']=['ids'=>$ids,'action'=>$action,'vocab'=>$vocabId,'term'=>$termId,'replacement'=>$replacementId,'digest'=>$plan['token'],'confirmation'=>$confirmation,'user'=>(int)$user['id'],'time'=>time()];
                }
            }
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(PDOException $e){error_log('CMS bulk terms: '.$e->getCode());$error='Ошибка базы данных. Изменения всей группы отменены. Повторите проверку.';}
}catch(Throwable $error){unavailable($error);}
$title=bulk_term_actions()[$action]??'Массовое редактирование рубрик';
page_start($title,true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Управление материалами</a></p>
<section class="panel"><h1><?= e($title) ?></h1>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($result||$plan): $report=$result??$plan; ?>
<h2><?= $result?'Результат операции':'Предварительная проверка' ?> — <?= e($report['vocab']['label']) ?></h2>
<p>Выбрано материалов: <?= count($report['items']) ?>. <?= $result?'Изменено':'Будет изменено' ?>: <strong><?= $report['changed'] ?></strong>. Без изменений: <strong><?= $report['unchanged'] ?></strong>.</p>
<p>В таблице показаны рубрики выбранного словаря. Остальные рубрики, поля, текст и статус материала сохраняются. Дата последнего изменения обновляется только у изменённых материалов.</p>
<div class="table-wrap"><table><thead><tr><th>Материал</th><th>До операции</th><th>После операции</th><th><?= $result?'Результат':'Действие' ?></th></tr></thead><tbody>
<?php foreach($report['items'] as $item): ?><tr><td><?= e($item['title']) ?> <small>(№<?= $item['id'] ?>, <?= e($item['type_label']) ?>)</small></td><td><?= e(bulk_term_labels($report['terms'],$item['before'])) ?></td><td><?= e(bulk_term_labels($report['terms'],$item['after'])) ?></td><td><?= $item['state']==='changed'?($result?'Изменено':'Изменить'):'Без изменений' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php if(!$result&&$plan['changed']): ?>
<form method="post" action="<?= e(url('admin/materials-term-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="term_stage" value="apply"><input type="hidden" name="confirmation" value="<?= e($confirmation) ?>">
<label class="checkbox-label"><input type="checkbox" name="confirmed" value="1" required> Проверил список. Применить операцию ко всей группе.</label>
<div class="form-actions"><button type="submit">Подтвердить и сохранить</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form>
<?php elseif(!$result): ?><p>Изменений не требуется.</p><?php endif; ?>
<?php elseif($selection): ?>
<p>Выбрано материалов: <?= count($selection['ids']) ?>. Доступны словари, подключённые ко всем выбранным типам.</p>
<?php if(!$selection['vocabularies']): ?><p class="notice">Нет общих подключённых словарей. Подключите нужный словарь к типу материала или выберите другую группу материалов.</p>
<?php else: ?>
<form method="post" action="<?= e(url('admin/materials-term-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>"><input type="hidden" name="operation" value="<?= e($action) ?>"><input type="hidden" name="term_stage" value="term">
<label for="vocab">Словарь</label><select id="vocab" name="vocab" required><option value="">— Выберите словарь —</option>
<?php foreach($selection['vocabularies'] as $vid=>$v): ?><option value="<?= $vid ?>" <?= $vocabId===(int)$vid?'selected':'' ?>><?= e($v['label']) ?></option><?php endforeach; ?></select><button type="submit">Выбрать словарь</button></form>
<?php if(isset($selection['vocabularies'][$vocabId])): ?>
<?php if(!$terms): ?><p class="notice">В словаре нет доступных терминов.</p><?php else: ?>
<form method="post" action="<?= e(url('admin/materials-term-edit.php')) ?>"><?= csrf_field() ?><input type="hidden" name="ids" value="<?= e(json_encode($ids,JSON_THROW_ON_ERROR)) ?>"><input type="hidden" name="operation" value="<?= e($action) ?>"><input type="hidden" name="term_stage" value="preview"><input type="hidden" name="vocab" value="<?= $vocabId ?>">
<h2><?= e($selection['vocabularies'][$vocabId]['label']) ?></h2>
<label for="term"><?= $action==='term_replace'?'Прежняя рубрика':'Рубрика' ?></label><select id="term" name="term" required><option value="">— Выберите термин —</option>
<?php foreach($terms as $t): ?><option value="<?= e($t['id']) ?>" <?= $termId===(int)$t['id']?'selected':'' ?>><?= e(str_repeat('— ',min(10,$t['depth'])).$t['label']) ?></option><?php endforeach; ?></select>
<?php if($action==='term_replace'): ?>
<label for="replacement">Новая рубрика</label><select id="replacement" name="replacement" required><option value="">— Выберите термин —</option>
<?php foreach($terms as $t): ?><option value="<?= e($t['id']) ?>" <?= $replacementId===(int)$t['id']?'selected':'' ?>><?= e(str_repeat('— ',min(10,$t['depth'])).$t['label']) ?></option><?php endforeach; ?></select>
<p>Замена выполняется только в материалах, где уже назначена прежняя рубрика.</p>
<?php endif; ?>
<div class="form-actions"><button type="submit">Предварительный просмотр</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form>
<?php endif; ?><?php endif; ?><?php endif; ?><?php endif; ?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Вернуться к списку материалов</a></p></section>
<?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
require_once CMS_ROOT.'/modules/types/field-clear.php';
$error='';$result=null;$plan=null;
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $key=is_string($_GET['key']??null)?$_GET['key']:'';
    $typeId=material_id($_GET['type']??'');$fieldId=material_id($_GET['id']??'');
    // Resolve only the URL's selected scope; never trust field IDs sent in POST.
    $plan=field_clear_plan(database(),$key,$typeId,$fieldId);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            if(post_string('confirm_clear')!=='1'){throw new InvalidArgumentException('Подтвердите безвозвратную очистку значений.');}
            $result=field_clear_apply(database(),$key,$typeId,$fieldId,post_string('plan_token'));
            $plan=field_clear_plan(database(),$key,$typeId,$fieldId);
        }catch(InvalidArgumentException $e){$error=$e->getMessage();$plan=field_clear_plan(database(),$key,$typeId,$fieldId);}
    }
}catch(InvalidArgumentException $e){$error=$e->getMessage();}
catch(Throwable $e){unavailable($e);}
page_start('Очистка значений поля',true);
?>
<section class="panel narrow">
<h1>Очистить все значения поля<?= $plan?' «'.e($plan['label']).'»':'' ?>?</h1>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($plan): ?>
<p>Область: <?= $key!==''?'все типы этого общего поля, в том числе отключённые':'только выбранный тип материала' ?>.</p>
<p>Удаляются только значения и ссылки, записанные именно в этом поле. Сами материалы, их тексты, другие поля и связи в других полях не удаляются. Определение поля, блоки и компоновки сохраняются.</p>
<?php if($result): ?><p class="notice" role="status">Очистка завершена. Материалов: <?= count($result['materials']) ?>. Удалено значений: <?= $result['totalValues'] ?>; ссылок: <?= $result['totalReferences'] ?>.</p><?php endif; ?>
<div class="table-wrap"><table><thead><tr><th>Тип материала</th><th>Состояние</th><th>Материалов</th><th>Значений</th><th>Ссылок</th></tr></thead><tbody>
<?php foreach($plan['items'] as $item): ?><tr><td><?= e($item['type']) ?></td><td><?= $item['attached']?'Подключено':'Отключено' ?></td><td><?= $item['materials'] ?></td><td><?= $item['values'] ?></td><td><?= $item['references'] ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<p>Всего материалов: <strong><?= count($plan['materials']) ?></strong>. Значений: <?= $plan['totalValues'] ?>. Ссылок: <?= $plan['totalReferences'] ?>.</p>
<?php if($plan['blocked']): ?><p class="notice error">Сначала снимите обязательность или отключите поле в типах: <?= e(implode(', ',$plan['blocked'])) ?>.</p><?php endif; ?>
<?php if($plan['materials']&&!$plan['blocked']): ?>
<p class="notice error">Операция необратима без резервной копии. Перед очисткой сохраните резервную копию базы данных.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="plan_token" value="<?= e($plan['token']) ?>">
<label class="checkbox-label"><input type="checkbox" name="confirm_clear" value="1" required> Подтверждаю удаление всех перечисленных значений и ссылок.</label>
<div class="form-actions"><button class="danger">Очистить все значения поля</button><a href="<?= e(url($plan['back'])) ?>">Отмена</a></div>
</form>
<?php elseif(!$plan['materials']): ?><p>Сохранённых значений нет. Поле можно удалить, если не осталось других зависимостей.</p><?php endif; ?>
<p><a href="<?= e(url($plan['back'])) ?>">Вернуться к настройкам поля</a></p>
<?php else: ?><p><a href="<?= e(url('admin/fields.php')) ?>">Все поля</a></p><?php endif; ?>
</section><?php page_end(); ?>

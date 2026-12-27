<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
require_once CMS_ROOT.'/modules/site/profile.php';
require_once CMS_ROOT.'/modules/site/region-update.php';
$error='';$report=null;$profile=null;$regionPatch=null;
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    header('Cache-Control: no-store');
    try{
        $profile=site_profile_read();
        if(is_file(CMS_ROOT.'/site/config/region-update.json')){$regionPatch=region_update_read();}
        if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
            verify_csrf();$action=post_string('action');
            if(post_string('confirm')!=='1'){throw new InvalidArgumentException('Подтвердите создание или публикацию настроек.');}
            if($action==='prepare'){$report=site_profile_prepare($profile,post_string('replace_drafts')==='1');}
            elseif($action==='publish'){$report=site_profile_publish();}
            elseif($action==='region_update'&&$regionPatch!==null){$report=region_update_apply($regionPatch);}
            else{throw new InvalidArgumentException('Неизвестное действие.');}
        }
    }catch(InvalidArgumentException|JsonException $e){$error=$e->getMessage();}
    $settings=site_settings();$prepared=site_profile_state($settings);
    $audit=site_profile_audit($settings,block_library_list(),blocks_list(),block_registry());
}catch(Throwable $e){unavailable($e);}
page_start('Профиль компоновок сайта',true);
?>
<p><a href="<?= e(url('admin/page-presentations.php')) ?>">Настройки страниц</a></p>
<h1>Профиль компоновок сайта</h1>
<section class="panel"><h2>Проверка независимости компоновок</h2>
<p>Проверка только читает базу. Для штатного вывода всех типов страниц нужны опубликованные компоновки в режиме блоков.</p>
<p><strong><?= count(array_filter($audit['roots'],static fn($r)=>$r['ready'])) ?> из <?= count($audit['roots']) ?></strong> системных компоновок готовы.</p>
<?php foreach($audit['roots'] as $scope=>$r):if(!$r['ready']): ?><p><a href="<?= e(url(layout_target_url($scope,'scope',0))) ?>"><?= e($r['label']) ?></a> — нет действующей штатной компоновки или нужна проверка.</p><?php endif;endforeach; ?>
<?php if($audit['invalid']): ?><p class="notice error">Повреждённых компоновок или ссылок на отсутствующие блоки: <?= count($audit['invalid']) ?>. Не удаляйте блоки до исправления.</p><?php endif; ?>
<?php if(!$audit['special']): ?><p>В библиотеке нет блоков расширений или неизвестных типов.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Блок</th><th>Тип</th><th>Опубликованные</th><th>Черновики</th><th>Размещения</th></tr></thead><tbody>
<?php foreach($audit['special'] as $b): ?><tr><td><?= e($b['label']) ?></td><td><?= e($b['kind']) ?></td><td><?= $b['active'] ?></td><td><?= $b['draft'] ?></td><td><?= $b['placement'] ?></td></tr><?php endforeach; ?>
</tbody></table></div><p>Расширения могут быть штатно установлены намеренно. Перед удалением конкретного устаревшего блока исключите его из компоновок и обычных размещений. Блоки без ссылок можно удалить через библиотеку блоков. Отчёт сам ничего не удаляет.</p><?php endif; ?>
</section>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if($report!==null): ?><section class="panel"><h2>Результат</h2>
<?php foreach(['menus'=>'Новых меню','views'=>'Новых включённых Arrays','blocks'=>'Новых блоков','drafts'=>'Сохранённых черновиков','published'=>'Опубликованных компоновок','skipped'=>'Пропущено','active'=>'Обновлено опубликованных компоновок','draft'=>'Обновлено черновиков','unchanged'=>'Уже обновлены'] as $key=>$label):if(isset($report[$key])): ?><p><?= e($label) ?>: <?= e((int)$report[$key]) ?></p><?php endif;endforeach; ?>
<?php foreach($report['warnings'] as $warning): ?><p class="notice"><?= e($warning) ?></p><?php endforeach; ?></section><?php endif; ?>
<?php if($regionPatch!==null): ?><section class="panel"><h2><?= e($regionPatch['label']) ?></h2><p>Заменяет только прежний неизменённый набор блоков указанного региона в опубликованных компоновках и черновиках. Остальные регионы, материалы и пользовательские изменения не затрагиваются.</p><form method="post"><?= csrf_field() ?><label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required> Подтверждаю обновление региона после резервного копирования базы.</label><button name="action" value="region_update">Применить обновление региона</button></form></section><?php endif; ?>
<?php if($profile!==null): ?>
<section class="panel"><h2><?= e($profile['label']) ?></h2><p>Источник: <code>site/config/presentations.json</code>. Данные записываются в штатные таблицы CMS; готовые объекты можно редактировать в административной панели. Материалы и адреса не изменяются.</p>
<p>Профиль: <?= count($profile['layouts']) ?> компоновок, <?= count($profile['views']) ?> Arrays, <?= count($profile['menus']) ?> меню. Перед применением сделайте резервную копию базы данных. Не редактируйте настройки сайта параллельно с этой операцией.</p>
<form method="post"><?= csrf_field() ?><label class="checkbox-label"><input type="checkbox" name="replace_drafts" value="1"> Заменить существующие неопубликованные черновики перечисленных компоновок</label>
<label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required> Подтверждаю создание объектов и включение новых Arrays. Существующие опубликованные компоновки не изменяются.</label>
<button name="action" value="prepare">Подготовить штатные компоновки</button></form></section>
<section class="panel"><h2>Предпросмотр и публикация</h2><p>Проверьте черновики. Пакетная публикация применяется только к подготовленным неизменённым черновикам без собственной опубликованной версии. Подготовленные настройки можно также открыть в редакторе и сохранить отдельно.</p>
<?php if(!$prepared): ?><p>Сначала подготовьте компоновки.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Массив данных</th><th>Состояние</th><th>Проверка</th></tr></thead><tbody>
<?php foreach($prepared as $key=>$hash):$target=layout_parse_key((string)$key);if(!$target||$target['stage']!=='draft'){continue;}['scope'=>$scope,'level'=>$level,'id'=>$id]=$target;$name=layout_target_label($scope,$level,$id);if($name===null){continue;}$active=!empty($settings[layout_key($scope,'active',$level,$id)]);$same=is_string($hash)&&hash_equals($hash,hash('sha256',$settings[$key]??''));$sample=page_presentation_sample($scope,$level,$id);$preview=page_presentation_preview_url($scope,$level,$id,$sample); ?>
<tr><td><?= e(page_type_labels()[$scope].' — '.$name) ?></td><td><?= $active?'Опубликована':($same?'Подготовлена':'Изменена') ?></td><td><a href="<?= e(url(layout_target_url($scope,$level,$id).'&archive=1')) ?>">Конструктор</a><?php if($preview!==null): ?> · <a href="<?= e($preview) ?>" target="_blank" rel="noopener">Предпросмотр</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<form method="post"><?= csrf_field() ?><label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required> Проверил черновики и подтверждаю публикацию</label><button name="action" value="publish">Опубликовать неизменённые компоновки</button></form>
<?php endif; ?></section><?php endif; ?>
<?php page_end(); ?>

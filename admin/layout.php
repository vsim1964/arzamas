<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $types=page_type_labels();$scope=is_string($_GET['scope']??null)?$_GET['scope']:'material';
    if(!isset($types[$scope])){$scope='material';}
    $level=is_string($_GET['level']??null)?$_GET['level']:'scope';
    $id=$level==='scope'?0:material_id($_GET['id']??'');
    try{$draftKey=layout_key($scope,'draft',$level,$id);$activeKey=layout_key($scope,'active',$level,$id);}
    catch(InvalidArgumentException $e){not_found();}
    $settings=site_settings();$library=block_library_list();$regions=layout_regions();$modes=layout_modes($scope);
    $label=layout_target_label($scope,$level,$id);
    $orphan=$label===null;
    if($orphan&&empty($settings[$draftKey])&&empty($settings[$activeKey])){not_found();}
    $parent=(!$orphan?layout_candidates($scope,layout_parent_chain($scope,$level,$id),$settings,$library):[])[0]??null;
    $parentLabel=$parent?layout_level_label($parent['level']).' — '.(layout_target_label($scope,$parent['level'],$parent['id'])??''):'Штатный шаблон';
    $draftJson=$settings[$draftKey]??'';$activeJson=$settings[$activeKey]??'';
    $active=$activeJson!=='';$hasDraft=$draftJson!=='';
    try{$draft=layout_decode($hasDraft?$draftJson:($active?$activeJson:''));}
    catch(Throwable $e){$draft=$parent['layout']??layout_defaults();$error='Сохранённая конфигурация повреждена. Сохраните новый черновик, скопируйте родительскую или удалите собственные настройки.';}
    if(!$hasDraft&&!$active&&$parent){$draft=$parent['layout'];}
    $back=layout_target_url($scope,$level,$id);
    $selectedBlock=material_id($_GET['block']??'');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();$action=post_string('action');
        try{
            if($action==='reset'){
                $pdo=database();$q=$pdo->prepare('DELETE FROM cms_settings WHERE name IN (?,?)');$q->execute([$draftKey,$activeKey]);
                redirect($orphan?'admin/pages.php?kind='.$scope:$back.'&saved=1');
            }
            if($orphan){throw new InvalidArgumentException('Объект удалён. Можно только удалить его настройки.');}
            if($action==='disable'){theme_setting_set(database(),$activeKey,'');redirect($back.'&saved=1');}
            if($action==='copy_parent'){
                if(!$parent){throw new InvalidArgumentException('Нет опубликованной родительской компоновки.');}
                layout_save(database(),$scope,'draft',$parent['layout'],$level,$id);redirect($back.'&saved=1');
            }
            if($action==='restore_draft'){
                if(!$active){throw new InvalidArgumentException('Нет собственной опубликованной версии.');}
                try{$published=layout_decode($activeJson);}catch(Throwable $e){throw new InvalidArgumentException('Опубликованная конфигурация повреждена. Восстановите родительскую или начальную компоновку.');}
                layout_save(database(),$scope,'draft',$published,$level,$id);redirect($back.'&saved=1');
            }
            if($action==='complete'){
                $pdo=database();$pdo->beginTransaction();
                try{$draft=page_presentation_complete($scope,$draft,$library);layout_save($pdo,$scope,'draft',$draft,$level,$id);$pdo->commit();}
                catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
                redirect($back.'&saved=1');
            }
            if($action==='preset'){
                $pdo=database();$pdo->beginTransaction();
                try{$draft=layout_preset($scope,$library);layout_save($pdo,$scope,'draft',$draft,$level,$id);$pdo->commit();}
                catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
                redirect($back.'&saved=1');
            }
            if(!in_array($action,['save','add','publish'],true)||post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            $raw=$_POST['items']??[];if(!is_array($raw)){throw new InvalidArgumentException('Некорректные размещения.');}
            if($action==='add'){
                $blockId=material_id(post_string('add_block'));$region=post_string('add_region');$b=null;
                foreach($library as $candidate){if((int)$candidate['id']===$blockId){$b=$candidate;break;}}
                if(!$b||!isset($regions[$region])){throw new InvalidArgumentException('Выберите блок и регион.');}
                $weight=0;foreach($raw as $r){if(is_array($r)&&($r['region']??'')===$region){$weight=max($weight,(int)($r['weight']??0));}}
                $raw[]=['block_id'=>$blockId,'region'=>$region,'weight'=>min(10000,$weight+10),'enabled'=>'1','show_title'=>$b['show_title']?'1':'0'];
            }
            $draft=layout_normalize($scope,post_string('mode'),$raw,$library);
            if($action==='publish'){
                layout_validate_active($scope,$draft,$library);
                $pdo=database();$pdo->beginTransaction();
                try{layout_save($pdo,$scope,'draft',$draft,$level,$id);layout_save($pdo,$scope,'active',$draft,$level,$id);$pdo->commit();}
                catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            }else{layout_save(database(),$scope,'draft',$draft,$level,$id);}
            redirect($back.'&saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $byId=array_column($library,null,'id');
    $preview=null;
    if(!$orphan&&$hasDraft&&$error===''){
        $preview=page_presentation_preview_url($scope,$level,$id,page_presentation_sample($scope,$level,$id));
    }
}catch(Throwable $e){unavailable($e);}
page_start('Конструктор компоновок',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url(page_presentation_url($scope,$level,$id))) ?>">Настройки страницы</a> / Компоновки</p><h1>Конструктор компоновок</h1></div><div class="actions"><?php if($preview!==null): ?><a class="button secondary" href="<?= e($preview) ?>">Предпросмотр сохранённого черновика</a><?php endif; ?><a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></div></div>
<?php if($scope==='material'&&$level==='type'&&!$orphan): ?><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a> / <?= e($label) ?></p><?php render_type_navigation($id,'layout'); ?><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<section class="panel"><form method="get" class="filterbar"><label for="scope">Тип страницы</label><select id="scope" name="scope"><?php foreach($types as $k=>$scopeLabel): ?><option value="<?= e($k) ?>"<?= $scope===$k?' selected':'' ?>><?= e($scopeLabel) ?></option><?php endforeach; ?></select><button>Открыть</button></form>
<h2><?= e(layout_level_label($level)) ?>: <?= e($label??('Удалённый объект №'.$id)) ?></h2>
<?php if($level!=='scope'): ?><p><a href="<?= e(url(layout_target_url($scope))) ?>">Для всех страниц этого вида</a><?php if($parent&&$parent['level']==='type'): ?> · <a href="<?= e(url(layout_target_url($scope,'type',$parent['id']))) ?>">Для материалов этого типа</a><?php endif; ?></p><?php endif; ?>
<p>Публичная версия: <strong><?= $active?'Опубликована собственная компоновка':e($parentLabel) ?></strong>. <?= $active?'Изменения общей компоновки не применяются.':'До публикации собственной версии действует более общая компоновка.' ?> Черновик не меняет размещения на публичном сайте. Содержимое общих блоков изменяется сразу во всех размещениях.</p>
<?php if($orphan): ?><p class="notice error">Объект удалён. Настройки можно удалить, чтобы освободить используемые блоки.</p><form method="post"><?= csrf_field() ?><button class="danger" name="action" value="reset">Удалить оставшиеся настройки</button></form></section><?php page_end();return;endif; ?>
<p>При публикации новый набор размещений заменяет прежние внешние регионы, встроенные шапку, навигацию и подвал темы. В режиме основного содержимого сохраняется штатный вывод самого объекта или выборки. Старые размещения не удаляются.</p>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button class="secondary" name="action" value="preset">Создать начальную компоновку</button><?php if(page_main_block_kind($scope)!==null&&$draft['mode']==='native'): ?><button class="secondary" name="action" value="complete">Перенести основной источник в блок</button><?php endif; ?><?php if($parent): ?><button class="secondary" name="action" value="copy_parent">Копировать родительскую в черновик</button><?php endif; ?><?php if($active): ?><button class="secondary" name="action" value="restore_draft">Восстановить черновик из опубликованной версии</button><button class="secondary" name="action" value="disable"><?= $level==='scope'?'Вернуть штатный шаблон':'Вернуть наследование (сохранить черновик)' ?></button><?php endif; ?></div></form>
<?php if($hasDraft||$active): ?><form method="post"><?= csrf_field() ?><p class="muted">Удаление собственной настройки удаляет черновик и публикацию, не удаляя блоки. Страница вернётся к наследованию или штатному шаблону.</p><button class="danger" name="action" value="reset">Удалить собственную настройку</button></form><?php endif; ?>
<p class="muted">Начальная компоновка заменяет только черновик, создаёт недостающие блоки в библиотеке и не воспроизводит все пользовательские элементы сайта.</p></section>
<form method="post" id="layout-editor"><?= csrf_field() ?>
<section class="panel"><h2><?= e($label) ?> — черновик<?= !$hasDraft&&!$active&&$parent?' (копия родительской)':'' ?></h2><label for="mode">Режим содержимого</label><select id="mode" name="mode"><?php foreach($modes as $k=>$modeLabel): ?><option value="<?= e($k) ?>"<?= $draft['mode']===$k?' selected':'' ?>><?= e($modeLabel) ?></option><?php endforeach; ?></select>
<p>Переместите блок, выбрав другой регион. Порядок задаётся числом: меньшее значение выводится раньше. Отметка «Удалить» убирает только размещение из черновика.</p>
<div class="layout-editor-grid">
<?php foreach($regions as $code=>$region): ?>
<section class="layout-editor-region layout-editor-<?= e($code) ?>"><h3><?= e($region['label']) ?></h3>
<?php $found=false;$sorted=$draft['items'];uasort($sorted,static fn($a,$b)=>$a['weight']<=>$b['weight']);foreach($sorted as $i=>$r):if($r['region']!==$code){continue;}$found=true;$b=$byId[$r['block_id']]??null;$prefix='items['.$i.']'; ?>
<div class="layout-editor-item"><strong><?= e($b['label']??('Удалённый блок №'.$r['block_id'])) ?></strong><?php if($b&&!$b['enabled']): ?><small>Блок отключён в библиотеке</small><?php endif; ?>
<?php if($b): ?>
<a href="<?= e(url('admin/block-edit.php?id='.$b['id'])) ?>" target="_blank" rel="noopener">Содержимое в библиотеке ↗</a>
<?php $group=$b['kind']==='material_fields';
block_options_editor($prefix.'[options]',$r['options']??[],$group,false,$group?block_options($b['body']):[]); endif; ?>
<input type="hidden" name="<?= e($prefix.'[block_id]') ?>" value="<?= e($r['block_id']) ?>">
<label>Регион<select name="<?= e($prefix.'[region]') ?>"><?php foreach($regions as $key=>$def): ?><option value="<?= e($key) ?>"<?= $key===$r['region']?' selected':'' ?>><?= e($def['label']) ?></option><?php endforeach; ?></select></label>
<label>Порядок<input type="number" min="-10000" max="10000" required name="<?= e($prefix.'[weight]') ?>" value="<?= e($r['weight']) ?>"></label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[enabled]') ?>" value="1"<?= $r['enabled']?' checked':'' ?>> Включён</label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[show_title]') ?>" value="1"<?= $r['show_title']?' checked':'' ?>> Показывать название блока</label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[remove]') ?>" value="1"> Удалить размещение</label>
</div>
<?php endforeach; ?>
<?php if(!$found): ?><p class="muted">Нет блоков.</p><?php endif; ?>
<?php if($code==='content'): ?><div class="layout-native-marker">В режиме основного содержимого здесь после блоков выводится штатное содержимое страницы.</div><?php endif; ?>
</section><?php endforeach; ?>
</div></section>
<section class="panel"><h2>Добавить блок из библиотеки</h2>
<?php if($scope==='material'): ?><p><a href="<?= e(url('admin/fields.php')) ?>" target="_blank" rel="noopener">Создать блок из отдельного поля ↗</a>. Перед обновлением списка блоков сохраните черновик и перезагрузите страницу.</p><?php endif; ?><label for="add_block">Блок</label><select id="add_block" name="add_block"><option value="">— Выберите —</option><?php foreach($library as $b):if(!block_context_scope_compatible($b['kind'],$scope)){continue;} ?><option value="<?= e($b['id']) ?>"<?= $selectedBlock===(int)$b['id']?' selected':'' ?>><?= e($b['label'].' · '.(block_kinds()[$b['kind']]??$b['kind'])) ?></option><?php endforeach; ?></select>
<label for="add_region">Регион</label><select id="add_region" name="add_region"><?php foreach($regions as $k=>$r): ?><option value="<?= e($k) ?>"<?= $k==='content'?' selected':'' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select><button name="action" value="add">Добавить в черновик</button></section>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button name="action" value="save">Сохранить черновик</button><?php if($preview!==null): ?><a class="button secondary" href="<?= e($preview) ?>">Предпросмотр сохранённого черновика</a><?php endif; ?><button name="action" value="publish">Опубликовать собственную компоновку</button><a href="<?= e(url(page_presentation_url($scope,$level,$id))) ?>">К представлению</a></div></form>
<?php block_options_assets(); page_end(); ?>

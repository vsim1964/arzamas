<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';$confirmReset=false;$editorNotice='';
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
    $parentLabel=layout_source_label($parent,$scope);
    $draftJson=$settings[$draftKey]??'';$activeJson=$settings[$activeKey]??'';
    $active=$activeJson!=='';
    $local=(!$orphan&&$active?layout_candidates($scope,[['level'=>$level,'id'=>$id]],$settings,$library):[])[0]??null;
    $currentLabel=layout_source_label($local??$parent,$scope);
    $resetLabel=$parent===null?'Вернуться к встроенной компоновке':($parent['level']==='scope'?'Вернуться к общей компоновке':'Вернуться к компоновке типа «'.(layout_target_label($scope,'type',$parent['id'])??('№'.$parent['id'])).'»');
    $archive=layout_has_archive($settings,$scope,$level,$id);
    $loadArchive=$archive&&($_GET['archive']??'')==='1';
    try{$draft=$loadArchive?layout_decode($draftJson):($active?layout_decode($activeJson):($parent['layout']??layout_defaults()));}
    catch(Throwable $e){$draft=$parent['layout']??layout_defaults();$error='Сохранённая конфигурация повреждена. Проверьте настройки перед сохранением.';}
    $back=layout_target_url($scope,$level,$id);
    $fieldChoices=$orphan?[]:layout_field_choices_for_target($scope,$level,$id,$settings);
    $fieldLocal=$scope==='material'?layout_field_config($settings,$level,$id):[];
    $fieldParent=$scope==='material'?layout_field_effective($settings,layout_parent_chain($scope,$level,$id)):[];
    $fieldOriginal=$fieldLocal;
    $classificationParent=$scope==='material'?material_classification_heading($settings,layout_parent_chain($scope,$level,$id)):null;
    $originalDraft=$draft;
    $originalFieldChoices=layout_field_editor_choices($fieldChoices,$draft,$library,$settings,layout_field_merge($fieldParent,$fieldLocal));
    $selectedBlock=material_id($_GET['block']??'');
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();$action=post_string('action');
        try{
            if($action==='request_reset'){
                if($orphan||(!$active&&!$fieldLocal)){throw new InvalidArgumentException('Нет сохранённой компоновки для отмены.');}
                $confirmReset=true;
            }else{
            if($action==='delete_archive'){
                if($orphan||post_string('confirm_archive')!=='1'){throw new InvalidArgumentException('Подтвердите удаление архива.');}
                database()->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$draftKey]);
                redirect($back.'&saved=1');
            }
            if($action==='reset'){
                if(!$orphan&&post_string('confirm_reset')!=='1'){throw new InvalidArgumentException('Подтвердите сброс компоновки.');}
                $pdo=database();
                if($orphan){$pdo->prepare('DELETE FROM cms_settings WHERE name IN (?,?)')->execute([$draftKey,$activeKey]);}
                else{layout_reset_current($pdo,$scope,$level,$id);}
                redirect($orphan?'admin/pages.php?kind='.$scope:$back.'&saved=1');
            }
            if($orphan){throw new InvalidArgumentException('Объект удалён. Можно только удалить его настройки.');}
            if(!in_array($action,['save','add','add_field','field_group','field_inherit','field_hide','preset','complete','copy_parent'],true)||post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            $raw=$_POST['items']??[];if(!is_array($raw)){throw new InvalidArgumentException('Некорректные размещения.');}
            if($scope==='material'){
                $rawFields=$_POST['field_elements']??[];
                if(!is_array($rawFields)){throw new InvalidArgumentException('Некорректные размещения полей.');}
                $fieldLocal=layout_field_placement_form($rawFields,$originalFieldChoices,$fieldLocal,$fieldParent,$originalDraft['mode']);
                if(array_key_exists('classification_heading',$_POST)){$fieldLocal=material_classification_heading_form($_POST['classification_heading'],$fieldLocal);}
                $known=array_merge(...array_values($fieldChoices?:[[]]));$byLibrary=array_column($library,null,'id');
                foreach($rawFields as $key=>$row){
                    if(empty($row['remove'])){continue;}
                    foreach($raw as &$old){$b=$byLibrary[material_id($old['block_id']??'')]??null;
                        if($b&&layout_field_editor_legacy_match($b,$known[$key],$settings)){$old['remove']='1';}
                    }unset($old);
                }
            }
            if(in_array($action,['add_field','field_group','field_inherit','field_hide'],true)){
                $key=post_string('add_field');$known=array_merge(...array_values($fieldChoices?:[[]]));
                if($scope!=='material'||!isset($known[$key])){throw new InvalidArgumentException('Выберите доступное поле.');}
                if($action==='add_field'){
                    $fieldLocal=layout_field_add_placement($originalFieldChoices,$fieldParent,$fieldLocal,$key,post_string('add_field_region'),$settings,post_string('mode'));
                    // Converting an old direct block placement keeps the library definition.
                    $byLibrary=array_column($library,null,'id');
                    foreach($raw as &$old){
                        $b=$byLibrary[material_id($old['block_id']??'')]??null;
                        if($b&&layout_field_editor_legacy_match($b,$known[$key],$settings)){
                            if(!empty($old['enabled'])&&empty($old['remove'])){
                                $fieldLocal[$key]['options']=block_effective_options(block_options($old['options']??[]),block_library_style($settings,(int)$b['id']));
                                $fieldLocal[$key]['show_title']=!empty($old['show_title']);
                            }
                            $old['remove']='1';
                        }
                    }unset($old);
                }elseif($action==='field_group'){
                    if(isset($fieldParent[$key])){$fieldLocal[$key]=['mode'=>'group'];}else{unset($fieldLocal[$key]);}
                    $byLibrary=array_column($library,null,'id');
                    foreach($raw as &$old){$b=$byLibrary[material_id($old['block_id']??'')]??null;
                        if($b&&layout_field_editor_legacy_match($b,$known[$key],$settings)){$old['remove']='1';}
                    }unset($old);
                }
                elseif($action==='field_hide'){$fieldLocal[$key]=layout_field_override(['mode'=>'hidden'],$key);}
                else{unset($fieldLocal[$key]);}
            }
            if($action==='add'){
                $selection=post_string('add_block');$blockId=material_id($selection);$region=post_string('add_region');$b=null;$choice=null;
                if($selection==='builtin_material_toc'&&in_array($scope,['material','home'],true)&&isset($regions[$region])){
                    $blockId=material_toc_library_block();
                    $library=block_library_list();
                }
                foreach($library as $candidate){if((int)$candidate['id']===$blockId){$b=$candidate;break;}}
                if($scope==='material'&&$b&&in_array($b['kind'],array_merge(array_values(layout_standard_field_map()),['material_field','material_common_field']),true)){throw new InvalidArgumentException('Поле уже доступно среди элементов компоновки.');}
                if(!$b||!isset($regions[$region])){throw new InvalidArgumentException('Выберите блок и регион.');}
                $weight=0;foreach($raw as $r){if(is_array($r)&&($r['region']??'')===$region){$weight=max($weight,(int)($r['weight']??0));}}
                $raw[]=['block_id'=>$blockId,'region'=>$region,'weight'=>min(10000,$weight+10),'enabled'=>'1','show_title'=>($choice['show_title']??$b['show_title'])?'1':'0'];
            }
            $appearance=array_key_exists('appearance',$_POST)?layout_appearance(['appearance'=>$_POST['appearance']]):layout_appearance($draft);
            if(!in_array($action,['copy_parent','preset'],true)){
                $draft=layout_normalize($scope,post_string('mode'),$raw,$library,$appearance);
                if($scope==='material'&&$draft['mode']==='blocks'){
                    $enabledKinds=[];foreach($draft['items'] as $item){foreach($library as $b){if($b['id']==$item['block_id']&&$b['enabled']&&$item['enabled']){$enabledKinds[]=$b['kind'];break;}}}
                    if(!empty($originalDraft['direct_fields'])||!in_array('material_title',$enabledKinds,true)||!in_array('material_text',$enabledKinds,true)){$draft['direct_fields']=true;}
                }
            }
            if($action==='save'){
                layout_save_current(database(),$scope,$draft,$library,$level,$id,$scope==='material'?$fieldLocal:null,$scope!=='material'||$active||$loadArchive||$draft!==$originalDraft);
                redirect($back.'&saved=1');
            }
            if($action==='copy_parent'){
                if(!$parent){throw new InvalidArgumentException('Нет сохранённой вышестоящей компоновки для копирования.');}
                $draft=$parent['layout'];$editorNotice='Компоновка загружена в редактор. Сайт не изменён.';
            }
            if(in_array($action,['preset','complete'],true)){
                $pdo=database();$pdo->beginTransaction();
                try{$draft=$action==='preset'?layout_with_appearance(layout_preset($scope,$library,true),$appearance):page_presentation_complete($scope,$draft,$library);$pdo->commit();}
                catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
                $library=block_library_list();
                $editorNotice='Настройки в редакторе обновлены. Сайт не изменён.';
            }
            }
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $byId=array_column($library,null,'id');
}catch(Throwable $e){unavailable($e);}
page_start('Конструктор компоновок',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url(page_presentation_url($scope,$level,$id))) ?>">Настройки страницы</a> / <a href="<?= e(url('admin/page-presentations.php')) ?>">Компоновки страниц</a></p><h1>Конструктор компоновок</h1></div><div class="actions"><a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></div></div>
<?php if($scope==='material'&&$level==='type'&&!$orphan): ?><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a> / <?= e($label) ?></p><?php render_type_navigation($id,'layout'); ?><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<section class="panel">
<?php if($level==='scope'): ?><form method="get" class="filterbar"><label for="scope">Тип страницы</label><select id="scope" name="scope"><?php foreach($types as $k=>$scopeLabel): ?><option value="<?= e($k) ?>"<?= $scope===$k?' selected':'' ?>><?= e($scopeLabel) ?></option><?php endforeach; ?></select><button>Открыть</button></form><?php endif; ?>
<h2><?= e(layout_local_label($level)) ?>: <?= e($label??('Удалённый объект №'.$id)) ?></h2>
<?php if($level==='scope'): ?>
<p>Применяется <?= $scope==='material'?'ко всем материалам, у которых нет отдельной компоновки типа или индивидуальной компоновки.': 'к страницам этого вида без индивидуальной компоновки.' ?></p>
<?php else: ?>
<p><?= $level==='type'?'Применяется ко всем материалам типа «'.e($label??'').'», кроме материалов с индивидуальной компоновкой.':'Применяется только к этой странице.' ?></p>
<p><a href="<?= e(url(layout_target_url($scope))) ?>"><?= $scope==='material'?'Общая компоновка всех материалов':'Общая компоновка страниц этого вида' ?></a><?php if($level==='page'&&$scope==='material'&&!$orphan&&($tid=(int)(content_type_for_material($id)['id']??0))>0): ?> · <a href="<?= e(url(layout_target_url($scope,'type',$tid))) ?>">Компоновка типа материала</a><?php endif; ?></p>
<?php endif; ?>
<p>Сейчас действует: <strong><?= e($currentLabel) ?></strong>.</p>
<?php if($orphan): ?><p class="notice error">Объект удалён. Настройки можно удалить, чтобы освободить используемые блоки.</p><form method="post"><?= csrf_field() ?><button class="danger" name="action" value="reset">Удалить оставшиеся настройки</button></form></section><?php page_end();return;endif; ?>
<?php if($active&&!$local): ?><p class="notice error">Сохранённая компоновка этого уровня непригодна. Сайт использует указанный выше вариант. Исправьте настройки или отмените сохранённую компоновку.</p><?php endif; ?>
<?php if(!$active): ?><p><?= $parent?'При открытии редактор заполняется действующей вышестоящей компоновкой.':'Пока используется разметка и обычные размещения, заданные CMS и темой.' ?> Если изменить расположение блоков и нажать «Сохранить компоновку», будет создана <?= e(mb_strtolower(layout_local_label($level),'UTF-8')) ?>.<?php if($level!=='scope'): ?> Последующие изменения вышестоящей компоновки не изменят её размещения.<?php endif; ?></p><?php endif; ?>
<?php if($active): ?><p>Изменения размещения и оформления вступят в силу после нажатия «Сохранить компоновку». Содержимое и общее оформление блоков меняются в библиотеке. Индивидуальные параметры оформления имеют приоритет.</p><?php endif; ?>
<?php if($archive): ?><p class="notice">Сохранены прежние неопубликованные настройки. <a href="<?= e(url($back.'&archive=1')) ?>">Открыть архив прежних настроек</a>. Они не действуют на сайте, пока вы явно не сохраните компоновку.</p><details><summary>Удалить архив прежних настроек</summary><form method="post"><?= csrf_field() ?><label class="checkbox-label"><input type="checkbox" required name="confirm_archive" value="1"> Удалить только архив, не меняя действующую компоновку</label><button class="danger" name="action" value="delete_archive">Удалить архив</button></form></details><?php endif; ?>
<?php if($loadArchive): ?><p class="notice">Вы редактируете настройки из архива. <a href="<?= e(url($back)) ?>">Вернуться к действующей компоновке</a>.</p><?php endif; ?>
<?php if($active||$fieldLocal): ?>
<?php if($confirmReset): ?><p class="notice">Отменить сохранённую компоновку этого уровня? Сразу начнёт действовать: <strong><?= e($parentLabel) ?></strong>. Материалы, блоки и отдельный архив прежних настроек останутся.</p><form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="confirm_reset" value="1"><button class="danger" name="action" value="reset">Подтвердить возврат</button><a href="<?= e(url($back)) ?>">Отмена</a></form>
<?php else: ?><p>После возврата расположение блоков будет определяться вариантом «<?= e($parentLabel) ?>».</p><form method="post"><?= csrf_field() ?><button class="secondary" name="action" value="request_reset"><?= e($resetLabel) ?></button></form><?php endif; ?>
<?php endif; ?>
</section>
<?php if($editorNotice): ?><p class="notice" role="status"><?= e($editorNotice) ?></p><?php endif; ?>
<form method="post" id="layout-editor"><?= csrf_field() ?>
<?php if(!$active&&!$parent&&!$loadArchive&&!$draft['items']): ?>
<section class="panel"><h2>Начать настройку</h2><p>Чтобы собрать страницу из блоков, можно заполнить редактор рекомендуемым набором. CMS создаст недостающие блоки в библиотеке. До сохранения внешний вид сайта не изменится.</p><button class="secondary" name="action" value="preset" formnovalidate>Заполнить редактор набором блоков</button></section>
<?php else: ?>
<details class="panel"><summary>Заменить настройки в редакторе</summary>
<p>Эти действия заменяют только настройки в текущей форме. Сайт изменится после сохранения.</p>
<?php if($parent): ?><p>Загрузить расположение и оформление из варианта «<?= e($parentLabel) ?>». При сохранении получится отдельная копия компоновки, а не наследование.</p><button class="secondary" name="action" value="copy_parent" formnovalidate>Загрузить <?= e(mb_strtolower($parentLabel,'UTF-8')) ?> в редактор</button><?php endif; ?>
<p>Заполнить форму рекомендуемым набором блоков вместо текущих размещений. Недостающие блоки будут созданы в библиотеке.</p><button class="secondary" name="action" value="preset" formnovalidate>Заполнить редактор набором блоков</button>
</details>
<?php endif; ?>
<?php if(page_main_block_kind($scope)!==null&&$draft['mode']==='native'): ?><div class="form-actions"><button class="secondary" name="action" value="complete">Перенести основной источник в блок</button></div><?php endif; ?>
<section class="panel"><h2><?= e($label) ?> — изменение компоновки</h2><label for="mode">Режим содержимого</label><select id="mode" name="mode"><?php foreach($modes as $k=>$modeLabel): ?><option value="<?= e($k) ?>"<?= $draft['mode']===$k?' selected':'' ?>><?= e($modeLabel) ?></option><?php endforeach; ?></select>
<label for="appearance">Оформление компоновки</label><select id="appearance" name="appearance"><?php foreach(layout_appearances() as $appearance=>$appearanceLabel): ?><option value="<?= e($appearance) ?>"<?= layout_appearance($draft)===$appearance?' selected':'' ?>><?= e($appearanceLabel) ?></option><?php endforeach; ?></select>
<p class="muted">Единая область объединяет заголовок, центральную и боковые колонки и блоки после содержимого. Шапка, навигация, область под колонками и подвал остаются отдельно. Режим содержимого, места и индивидуальные стили блоков не меняются. Самостоятельный полноэкранный лонгрид сохраняет собственное оформление.</p>
<p>Переместите элемент, выбрав другой регион. Порядок задаётся числом: меньшее значение выводится раньше. Отметка «Удалить» убирает только размещение из компоновки при сохранении.</p>
<?php if($fieldChoices): ?><p>В компоновке показаны только размещённые поля и блоки. Остальные поля доступны в списке «Добавить поле». Поля с назначенным местом вывода показаны автоматически. Удаление размещения отключает вывод поля на сайте, не удаляя его значения. Поле можно разместить снова.</p><?php endif; ?>
<?php if($scope==='material'):
$classificationOwn=$fieldLocal['__classification_heading']??null;
$classification=$classificationOwn??$classificationParent??['show_title'=>true,'title'=>'Классификация']; ?>
<fieldset><legend>Классификация материала</legend>
<p class="muted">Управляет заголовком над словарями и рубриками, в том числе при выводе отдельным блоком. Сами рубрики сохраняются.</p>
<label>Настройки заголовка<select name="classification_heading[mode]"><option value="inherit"<?= !$classificationOwn?' selected':'' ?>>Наследовать</option><option value="custom"<?= $classificationOwn?' selected':'' ?>>Свои настройки</option></select></label>
<label>Видимость заголовка<select name="classification_heading[show_title]"><option value="1"<?= $classification['show_title']?' selected':'' ?>>Показывать</option><option value="0"<?= !$classification['show_title']?' selected':'' ?>>Скрыть</option></select></label>
<label>Текст заголовка<input name="classification_heading[title]" maxlength="160" value="<?= e($classification['title']) ?>"></label>
<p class="muted">Чтобы переименовать или скрыть заголовок, выберите «Свои настройки» и сохраните компоновку.</p>
</fieldset>
<?php endif; ?>
<div class="layout-editor-grid">
<?php
$fieldTiles=[];
$effectiveFields=layout_field_merge($fieldParent,$fieldLocal);
$editorFieldChoices=layout_field_editor_choices($fieldChoices,$draft,$library,$settings,$effectiveFields);
$placedFields=layout_field_placed($editorFieldChoices,$fieldParent,$fieldLocal,$draft['mode']);
foreach($fieldChoices as $category=>$choices){foreach($choices as $key=>$field){
    if(!isset($placedFields[$key])){continue;}
    $default=layout_field_default($field,$key,$settings,$draft['mode']);
    $fid=$field['field_id']??0;
    $groupStyle=$default['options'];
    foreach($draft['items'] as $old){
        $b=$byId[$old['block_id']]??null;
        if(!$b||!$old['enabled']||!$b['enabled']||$b['kind']!=='material_fields'||!$fid){continue;}
        $opt=block_effective_options($old['options']??[],block_library_style($settings,(int)$b['id']));
        $group=$opt['group']??block_options($b['body'])['group']??null;
        $selected=block_group_fields([['id'=>$fid,'weight'=>$default['weight']]],$group);
        if($selected){
            $groupStyle=block_library_style_normalize($opt);
            if(($field['position']??'legacy')==='legacy'){
                $default['region']=$old['region'];$default['weight']=$selected[0]['weight'];
                $default['show_title']=empty($selected[0]['hide_label']);
            }
            break;
        }
    }
    $default['options']=$groupStyle;
    foreach($draft['items'] as $old){$b=$byId[$old['block_id']]??null;if($b&&$old['enabled']&&$b['enabled']&&layout_field_editor_legacy_match($b,$field,$settings)){
        $default=array_replace($default,['region'=>$old['region'],'weight'=>$old['weight'],'show_title'=>$old['show_title'],'options'=>$old['options']??[]]);break;
    }}
    $inherited=$fieldParent[$key]??[];
    $row=($fieldLocal[$key]['mode']??'')==='custom'?$fieldLocal[$key]:array_replace($default,$placedFields[$key],['mode'=>$fieldLocal[$key]['mode']??'inherit']);
    $tile=array_replace($default,$row);
    if(($placedFields[$key]['mode']??'')==='inherit'){$tile['options']=$default['options'];}
    $tile['mode']=$fieldLocal[$key]['mode']??'inherit';
    $fieldTiles[$tile['region']][]=[$category,$key,$field,$tile,$inherited+['options'=>$default['options']]];
}}
foreach($fieldTiles as &$tiles){usort($tiles,static fn($a,$b)=>$a[3]['weight']<=>$b[3]['weight']);}unset($tiles);
$editorRegions=$scope==='material'?region_registry():$regions;
?>
<?php foreach($editorRegions as $code=>$region): ?>
<section class="layout-editor-region layout-editor-<?= e($code) ?>"><h3><?= e($region['label']) ?></h3>
<?php $found=false;$sorted=$draft['items'];uasort($sorted,static fn($a,$b)=>$a['weight']<=>$b['weight']);foreach($sorted as $i=>$r):if($r['region']!==$code){continue;}$found=true;$b=$byId[$r['block_id']]??null;$prefix='items['.$i.']'; ?>
<?php $legacyField=$scope==='material'&&$b&&in_array($b['kind'],array_merge(array_values(layout_standard_field_map()),['material_field','material_common_field']),true); ?>
<div class="layout-editor-item"><?php if($legacyField): ?><details><summary>Прежнее размещение — <?= e($b['label']) ?></summary><p class="muted">Сохранено для совместимости. Индивидуальная настройка поля имеет приоритет.</p><?php endif; ?><strong><?= e($b['label']??('Удалённый блок №'.$r['block_id'])) ?></strong><?php if($b): ?><small><?= e(layout_placement_explanation($scope,$level,$id,$r,$b,$settings)) ?></small><?php endif; ?>
<?php if($b): ?>
<a href="<?= e(url('admin/block-edit.php?id='.$b['id'])) ?>" target="_blank" rel="noopener">Блок и его общее оформление ↗</a>
<?php $group=$b['kind']==='material_fields';
block_options_editor($prefix.'[options]',$r['options']??[],$group,false,($group?block_options($b['body']):[])+block_library_style($settings,(int)$b['id'])); endif; ?>
<input type="hidden" name="<?= e($prefix.'[block_id]') ?>" value="<?= e($r['block_id']) ?>">
<label>Регион<select name="<?= e($prefix.'[region]') ?>"><?php foreach($regions as $key=>$def): ?><option value="<?= e($key) ?>"<?= $key===$r['region']?' selected':'' ?>><?= e($def['label']) ?></option><?php endforeach; ?></select></label>
<label>Порядок<input type="number" min="-10000" max="10000" required name="<?= e($prefix.'[weight]') ?>" value="<?= e($r['weight']) ?>"></label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[enabled]') ?>" value="1"<?= $r['enabled']?' checked':'' ?>> Включён</label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[show_title]') ?>" value="1"<?= $r['show_title']?' checked':'' ?>> Показывать название блока</label><?php if($b&&$b['kind']==='material_terms'): ?><p class="muted">Видимость и текст заголовка классификации задаются в разделе «Классификация материала» выше.</p><?php endif; ?>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[remove]') ?>" value="1"> Удалить размещение</label>
<?php if($legacyField): ?></details><?php endif; ?></div>
<?php endforeach; ?>
<?php foreach($fieldTiles[$code]??[] as [$category,$key,$field,$tile,$inherited]): $found=true;$prefix='field_elements['.$key.']'; ?>
<div class="layout-editor-item layout-field-element" data-field-element="<?= e($key) ?>">
<strong><?= e($field['display_label']??$field['label']) ?></strong>
<small><?= e(['standard'=>'Стандартное поле','common'=>'Общее поле','typed'=>'Поле типа материала','sets'=>'Набор полей'][$category]) ?> · <?= $tile['mode']==='custom'?'Индивидуальное размещение':(!empty($field['automatic'])?'Автоматическое размещение':'Размещение унаследовано') ?></small>
<label>Вывод<select name="<?= e($prefix.'[mode]') ?>" data-field-mode><option value="inherit"<?= $tile['mode']==='inherit'?' selected':'' ?>>Наследовать (группа или вышестоящая компоновка)</option><?php if($tile['mode']==='group'): ?><option value="group" selected>Автоматический / групповой вывод</option><?php endif; ?><option value="custom"<?= $tile['mode']==='custom'?' selected':'' ?>>Индивидуально</option><?php if(!in_array($key,['s_title','s_body'],true)): ?><option value="hidden"<?= $tile['mode']==='hidden'?' selected':'' ?>>Не выводить</option><?php endif; ?></select></label>
<label>Регион<select name="<?= e($prefix.'[region]') ?>" data-field-custom><?php foreach($editorRegions as $k=>$def): ?><option value="<?= e($k) ?>"<?= $k===$tile['region']?' selected':'' ?>><?= e($def['label']) ?></option><?php endforeach; ?></select></label>
<label>Порядок<input type="number" min="-10000" max="10000" required name="<?= e($prefix.'[weight]') ?>" value="<?= e($tile['weight']) ?>" data-field-custom></label>
<label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[show_title]') ?>" value="1"<?= $tile['show_title']?' checked':'' ?> data-field-custom> <?= $category==='sets'?'Показывать название набора':'Показывать название поля' ?></label>
<?php block_options_editor($prefix.'[options]',$fieldLocal[$key]['options']??[],false,false,$inherited['options']??$tile['options']??[]); ?>
<?php if(!in_array($key,['s_title','s_body'],true)): ?><label class="checkbox-label"><input type="checkbox" name="<?= e($prefix.'[remove]') ?>" value="1"> Удалить размещение поля</label><?php endif; ?>
</div>
<?php endforeach; ?>
<?php if(!$found): ?><p class="muted">Нет элементов.</p><?php endif; ?>
<?php if($code==='content'): ?><div class="layout-native-marker">В режиме «Основное содержимое + блоки» здесь выводится встроенное содержимое страницы.</div><?php endif; ?>
</section><?php endforeach; ?>
</div></section>
<?php if($fieldChoices): ?>
<?php $known=array_merge(...array_values($fieldChoices));$originalPlaced=layout_field_placed($originalFieldChoices,$fieldParent,$fieldOriginal,$originalDraft['mode']);
foreach($known as $key=>$field){
    if(isset($placedFields[$key])){continue;}
    $mode=$fieldLocal[$key]['mode']??null;
    if(in_array($mode,['hidden','group'],true)||isset($originalPlaced[$key])||isset($fieldOriginal[$key])){
        ?><input type="hidden" name="<?= e('field_elements['.$key.'][mode]') ?>" value="<?= e($mode??'inherit') ?>"><?php
    }
} ?>
<section class="panel"><h2>Добавить поле или набор полей</h2>
<p><a class="button" href="<?= e(url('admin/field-sets.php'.($level==='type'?'?type='.$id:''))) ?>">Добавить набор полей</a>. Подключённые наборы появляются в сетке автоматически.</p>
<p>Доступные публичные поля. Добавление создаёт только размещение, не новый блок и не новое поле. Поля без назначенного места доступны здесь; прежний групповой вывод сохраняется, пока поле не скрыто.</p>
<label for="add_field">Доступное поле</label><select id="add_field" name="add_field"><option value="">— Выберите —</option>
<?php foreach($fieldChoices as $category=>$choices): ?><optgroup label="<?= e(['standard'=>'Стандартные','common'=>'Общие','typed'=>'Поля типа','sets'=>'Наборы полей'][$category]) ?>"><?php foreach($choices as $key=>$field):if(isset($placedFields[$key])){continue;} ?><option value="<?= e($key) ?>"><?= e(($field['display_label']??$field['label']).(($effectiveFields[$key]['mode']??'')==='hidden'?' · скрыто':'')) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select>
<label for="add_field_region">Регион</label><select id="add_field_region" name="add_field_region"><?php foreach($editorRegions as $k=>$r): ?><option value="<?= e($k) ?>"<?= $k==='content'?' selected':'' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select>
<div class="form-actions"><button name="action" value="add_field">Добавить поле в компоновку</button><button class="secondary" name="action" value="field_group">Вернуть групповой вывод</button><button class="secondary" name="action" value="field_inherit">Вернуть наследование</button><button class="secondary" name="action" value="field_hide">Не выводить поле</button></div></section>
<?php endif; ?>
<section class="panel"><h2>Добавить блок</h2>
<label for="add_block">Блок</label><select id="add_block" name="add_block"><option value="">— Выберите —</option>
<optgroup label="Библиотека блоков"><?php if($scope==='home'&&!array_filter($library,static fn($b)=>$b['kind']==='material_toc'&&!empty($b['enabled']))): ?><option value="builtin_material_toc">Оглавление материала (создать автоматически)</option><?php endif; ?><?php foreach($library as $b):if(!block_context_scope_compatible($b['kind'],$scope)||($scope==='material'&&in_array($b['kind'],array_merge(array_values(layout_standard_field_map()),['material_field','material_common_field']),true))){continue;} ?><option value="<?= e($b['id']) ?>"<?= $selectedBlock===(int)$b['id']?' selected':'' ?>><?= e($b['label'].' · '.(block_kinds()[$b['kind']]??$b['kind'])) ?></option><?php endforeach; ?></optgroup></select>
<label for="add_region">Регион</label><select id="add_region" name="add_region"><?php foreach($regions as $k=>$r): ?><option value="<?= e($k) ?>"<?= $k==='content'?' selected':'' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select><button name="action" value="add">Добавить в компоновку</button></section>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button name="action" value="save">Сохранить компоновку</button><a href="<?= e(url(page_presentation_url($scope,$level,$id))) ?>">К настройкам страницы</a></div></form>
<?php block_options_assets(); ?>
<script src="<?= e(url('assets/js/layout-field-elements.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $registry=page_presentation_registry();$settings=site_settings();$library=block_library_list();$byId=array_column($library,null,'id');
    $scope=is_string($_GET['scope']??null)?$_GET['scope']:'';
    $level=is_string($_GET['level']??null)?$_GET['level']:'scope';$id=$level==='scope'?0:material_id($_GET['id']??'');
    if($scope!==''){
        try{layout_key($scope,'active',$level,$id);}catch(InvalidArgumentException $e){not_found();}
        $label=layout_target_label($scope,$level,$id);if($label===null){not_found();}
    }
    $draft=null;$published=null;$parent=null;$preview=null;$sample=null;
    if($scope!==''){
        $local=layout_candidates($scope,[['level'=>$level,'id'=>$id]],$settings,$library)[0]??null;
        $published=$local['layout']??null;
        if($published===null&&!empty($settings[layout_key($scope,'active',$level,$id)])){$error='Сохранённая компоновка непригодна. Откройте конструктор для восстановления.';}
        $parent=layout_candidates($scope,layout_parent_chain($scope,$level,$id),$settings,$library)[0]??null;
        $sample=page_presentation_sample($scope,$level,$id);
    }
}catch(Throwable $e){unavailable($e);}
page_start($scope===''?'Компоновки страниц':'Настройки страницы',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / <a href="<?= e(url('admin/page-presentations.php')) ?>">Компоновки страниц</a></p><h1><?= $scope===''?'Компоновки страниц':e($registry[$scope]['label']) ?></h1></div><div class="actions"><a href="<?= e(url('admin/pages.php')) ?>">Реестр страниц</a> <a href="<?= e(url('admin/views.php')) ?>">Массивы данных (Arrays)</a> <a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></div></div>
<?php if($scope==='material'&&$level==='type'): ?><?php render_type_navigation($id,'layout'); ?><?php endif; ?>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if($scope===''): ?>
<?php if(is_file(CMS_ROOT.'/site/config/presentations.json')): ?><section class="panel"><h2>Профиль сайта</h2><p>Создание обычных блоков, меню, Arrays и подготовленных компоновок из пользовательской конфигурации.</p><a class="button" href="<?= e(url('admin/site-profile.php')) ?>">Применить профиль компоновок сайта</a></section><?php endif; ?>
<section class="panel"><h2>Системные виды страниц</h2><p>Здесь можно узнать, откуда страница получает содержимое, какая компоновка действует. Это обзор настроек страницы; расположение блоков редактируется в конструкторе компоновок.</p>
<div class="table-wrap"><table><thead><tr><th>Вид страницы</th><th>Источник</th><th>Код</th><th>Состояние</th><th>Действия</th></tr></thead><tbody>
<?php foreach($registry as $k=>$def): ?><tr><td><a href="<?= e(url(page_presentation_url($k))) ?>"><?= e($def['label']) ?></a></td><td><?= e($def['source']) ?></td><td><code><?= e($k) ?></code></td><td><?= e(page_presentation_status($settings,$k,$library)) ?></td><td><a href="<?= e(url(layout_target_url($k))) ?>">Изменить компоновку</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Компоновки для типов материалов</h2><div class="table-wrap"><table><thead><tr><th>Тип материала</th><th>Состояние</th><th>Действие</th></tr></thead><tbody>
<?php foreach(content_types() as $type):$tid=(int)$type['id']; ?><tr><td><?= e($type['label']) ?></td><td><?= e(page_presentation_status($settings,'material',$library,'type',$tid)) ?></td><td><a href="<?= e(url(layout_target_url('material','type',$tid))) ?>">Изменить компоновку</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Особые компоновки страниц</h2><p>Выберите нужный экземпляр в реестре: <a href="<?= e(url('admin/pages.php?kind=material#page-list')) ?>">материалы</a> · <a href="<?= e(url('admin/pages.php?kind=section#page-list')) ?>">разделы</a> · <a href="<?= e(url('admin/pages.php?kind=vocabulary#page-list')) ?>">словари</a> · <a href="<?= e(url('admin/pages.php?kind=term#page-list')) ?>">термины</a> · <a href="<?= e(url('admin/pages.php?kind=view#page-list')) ?>">Массивы данных</a>.</p>
<?php $special=array_filter(layout_configured_targets($settings),static fn($r)=>$r['level']==='page');if($special): ?><div class="table-wrap"><table><thead><tr><th>Вид страницы</th><th>Конкретная страница</th><th>Состояние</th><th>Действие</th></tr></thead><tbody><?php foreach($special as $r):$name=layout_target_label($r['scope'],$r['level'],$r['id']); ?><tr><td><?= e(page_type_labels()[$r['scope']]) ?></td><td><a href="<?= e(url($name===null?layout_target_url($r['scope'],$r['level'],$r['id']):page_presentation_url($r['scope'],$r['level'],$r['id']))) ?>"><?= e($name??('Удалённая страница №'.$r['id'])) ?></a></td><td><?= e(page_presentation_status($settings,$r['scope'],$library,$r['level'],$r['id'])) ?></td><td><a href="<?= e(url(layout_target_url($r['scope'],$r['level'],$r['id']))) ?>"><?= $name===null?'Очистить':'Изменить компоновку' ?></a></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p>Особые настройки ещё не созданы.</p><?php endif; ?></section>
<?php else: ?>
<section class="panel"><h2><?= e($label) ?></h2><dl class="custom-values">
<dt>К каким страницам применяется</dt><dd><?= e(layout_level_label($level)) ?></dd><dt>Системный код</dt><dd><code><?= e(page_presentation_target($scope,$level,$id)) ?></code></dd>
<dt>Источник содержания</dt><dd><?= e($registry[$scope]['source']) ?><?php if($level!=='scope'): ?> · <?= e($label) ?><?php endif; ?></dd>

<dt>Обязательные блоки в полном режиме</dt><dd><?= e(implode(', ',array_map(static fn($k)=>block_kinds()[$k],$registry[$scope]['required']))) ?></dd>
<dt>Состояние</dt><dd><?= e(page_presentation_status($settings,$scope,$library,$level,$id)) ?></dd>
<dt>Компоновка при отсутствии настроек этого уровня</dt><dd><?php if($parent): ?><a href="<?= e(url(page_presentation_url($scope,$parent['level'],$parent['id']))) ?>"><?= e(layout_source_label($parent,$scope)) ?></a><?php else: ?>Встроенная компоновка<?php endif; ?></dd></dl>
<div class="form-actions"><a class="button" href="<?= e(url(layout_target_url($scope,$level,$id))) ?>">Редактировать компоновку</a><?php if($sample!==null): ?><a href="<?= e(url($sample)) ?>">Открыть публичный пример</a><?php endif; ?></div>
<?php if(layout_has_archive($settings,$scope,$level,$id)): ?><p><a href="<?= e(url(layout_target_url($scope,$level,$id).'&archive=1')) ?>">Открыть архив прежних настроек</a></p><?php endif; ?>
<?php if($scope==='home'): ?><p><a href="<?= e(url('admin/site.php')) ?>">Выбрать источник главной страницы</a></p><?php endif; ?>
</section>
<?php foreach(['Действующая компоновка'=>$published??$parent['layout']??null] as $heading=>$layout): ?>
<section class="panel"><h2><?= e($heading) ?></h2><?php if($layout===null): ?><p>Действует встроенная компоновка.</p><?php else: ?>
<p>Режим: <?= e(layout_modes($scope)[$layout['mode']]??$layout['mode']) ?> · Оформление: <?= e(layout_appearances()[layout_appearance($layout)]) ?> · размещений: <?= count($layout['items']) ?></p>
<div class="layout-editor-grid">
<?php foreach(layout_regions() as $region=>$def): ?><section class="layout-editor-region layout-editor-<?= e($region) ?>"><h3><?= e($def['label']) ?></h3><?php $items=array_values(array_filter($layout['items'],static fn($r)=>$r['region']===$region));usort($items,static fn($a,$b)=>$a['weight']<=>$b['weight']);foreach($items as $r):$b=$byId[$r['block_id']]??null; ?><div class="layout-editor-item"><?= e($b['label']??('Удалённый блок №'.$r['block_id'])) ?><?php if($b): ?><small><?= e(layout_placement_explanation($scope,$level,$id,$r,$b,$settings)) ?></small><?php endif; ?><small> · <?= e($r['weight']) ?></small></div><?php endforeach; ?><?php if(!$items): ?><p class="muted">Нет блоков.</p><?php endif; ?><?php if($region==='content'&&$layout['mode']==='native'): ?><p class="layout-native-marker">Встроенный вывод основного источника</p><?php endif; ?></section><?php endforeach; ?></div><?php endif; ?></section><?php endforeach; ?>
<?php endif; ?><?php page_end(); ?>

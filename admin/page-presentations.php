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
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        if(post_string('action')!=='prepare'||$scope!==''){throw new InvalidArgumentException('Неизвестная операция.');}
        $pdo=database();$pdo->beginTransaction();
        try{$count=page_presentation_prepare_missing($pdo,$settings,$library);$pdo->commit();}
        catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
        redirect('admin/page-presentations.php?prepared='.$count);
    }
    $draft=null;$published=null;$parent=null;$preview=null;$sample=null;
    if($scope!==''){
        try{$draft=page_presentation_snapshot($settings,$scope,$level,$id,'draft');$published=page_presentation_snapshot($settings,$scope,$level,$id,'active');}
        catch(Throwable $e){$error='Сохранённая компоновка повреждена. Откройте конструктор для восстановления.';}
        $parent=layout_candidates($scope,layout_parent_chain($scope,$level,$id),$settings,$library)[0]??null;
        $sample=page_presentation_sample($scope,$level,$id);
        if($draft!==null){$preview=page_presentation_preview_url($scope,$level,$id,$sample);}
    }
}catch(Throwable $e){unavailable($e);}
page_start('Представления страниц',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / <a href="<?= e(url('admin/page-presentations.php')) ?>">Представления страниц</a></p><h1><?= $scope===''?'Представления страниц':e($registry[$scope]['label']) ?></h1></div><div class="actions"><a href="<?= e(url('admin/pages.php')) ?>">Реестр страниц</a> <a href="<?= e(url('admin/views.php')) ?>">Представления данных (Views)</a> <a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></div></div>
<?php if($scope==='material'&&$level==='type'): ?><?php render_type_navigation($id,'layout'); ?><?php endif; ?>
<?php if(isset($_GET['prepared'])): ?><p class="notice">Создано недостающих черновиков: <?= e(material_id($_GET['prepared'])) ?>. Публичный сайт не изменён.</p><?php endif; ?>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if($scope===''): ?>
<?php if(is_file(CMS_ROOT.'/site/config/presentations.json')): ?><section class="panel"><h2>Профиль сайта</h2><p>Создание обычных блоков, меню, Views и черновиков из пользовательской конфигурации.</p><a class="button" href="<?= e(url('admin/site-profile.php')) ?>">Применить профиль компоновок сайта</a></section><?php endif; ?>
<section class="panel"><h2>Десять системных представлений</h2><p>Представление страницы определяет источник содержания, режим вывода и компоновку. Базовые представления существуют автоматически; опубликованная компоновка, черновик и переопределения используют единое хранилище.</p>
<form method="post"><?= csrf_field() ?><button name="action" value="prepare">Создать недостающие стандартные черновики</button></form><p class="muted">Существующие черновики и публикации не перезаписываются.</p>
<div class="table-wrap"><table><thead><tr><th>Представление</th><th>Источник</th><th>Код</th><th>Состояние</th><th>Действия</th></tr></thead><tbody>
<?php foreach($registry as $k=>$def): ?><tr><td><a href="<?= e(url(page_presentation_url($k))) ?>"><?= e($def['label']) ?></a></td><td><?= e($def['source']) ?></td><td><code><?= e($k) ?></code></td><td><?= e(page_presentation_status($settings,$k)) ?></td><td><a href="<?= e(url(layout_target_url($k))) ?>">Компоновка</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Представления типов материалов</h2><div class="table-wrap"><table><thead><tr><th>Тип материала</th><th>Состояние</th><th>Действие</th></tr></thead><tbody>
<?php foreach(content_types() as $type):$tid=(int)$type['id']; ?><tr><td><?= e($type['label']) ?></td><td><?= e(page_presentation_status($settings,'material','type',$tid)) ?></td><td><a href="<?= e(url(page_presentation_url('material','type',$tid))) ?>">Открыть представление</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Индивидуальные представления</h2><p>Выберите нужный экземпляр в реестре: <a href="<?= e(url('admin/pages.php?kind=material#page-list')) ?>">материалы</a> · <a href="<?= e(url('admin/pages.php?kind=section#page-list')) ?>">разделы</a> · <a href="<?= e(url('admin/pages.php?kind=vocabulary#page-list')) ?>">словари</a> · <a href="<?= e(url('admin/pages.php?kind=term#page-list')) ?>">термины</a> · <a href="<?= e(url('admin/pages.php?kind=view#page-list')) ?>">Views</a>.</p>
<?php $special=layout_configured_targets($settings);if($special): ?><div class="table-wrap"><table><thead><tr><th>Уровень</th><th>Объект</th><th>Состояние</th></tr></thead><tbody><?php foreach($special as $r):$name=layout_target_label($r['scope'],$r['level'],$r['id']); ?><tr><td><?= e(layout_level_label($r['level'])) ?></td><td><a href="<?= e(url($name===null?layout_target_url($r['scope'],$r['level'],$r['id']):page_presentation_url($r['scope'],$r['level'],$r['id']))) ?>"><?= e($name??('Удалённый объект №'.$r['id'])) ?></a></td><td><?= e(page_presentation_status($settings,$r['scope'],$r['level'],$r['id'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p>Особые настройки ещё не созданы.</p><?php endif; ?></section>
<?php else: ?>
<section class="panel"><h2><?= e($label) ?></h2><dl class="custom-values">
<dt>Уровень</dt><dd><?= e(layout_level_label($level)) ?></dd><dt>Системный код</dt><dd><code><?= e(page_presentation_target($scope,$level,$id)) ?></code></dd>
<dt>Источник содержания</dt><dd><?= e($registry[$scope]['source']) ?><?php if($level!=='scope'): ?> · <?= e($label) ?><?php endif; ?></dd>
<dt>Штатный шаблон</dt><dd><code><?= e($registry[$scope]['template']) ?></code></dd>
<dt>Обязательные блоки в полном режиме</dt><dd><?= e(implode(', ',array_map(static fn($k)=>block_kinds()[$k],$registry[$scope]['required']))) ?></dd>
<dt>Состояние</dt><dd><?= e(page_presentation_status($settings,$scope,$level,$id)) ?></dd>
<dt>Родитель</dt><dd><?php if($parent): ?><a href="<?= e(url(page_presentation_url($scope,$parent['level'],$parent['id']))) ?>"><?= e(layout_level_label($parent['level'])) ?></a><?php else: ?>Штатный шаблон<?php endif; ?></dd></dl>
<div class="form-actions"><a class="button" href="<?= e(url(layout_target_url($scope,$level,$id))) ?>">Редактировать компоновку</a><?php if($preview!==null): ?><a class="button secondary" href="<?= e($preview) ?>">Предпросмотр черновика на сайте</a><?php endif; ?><?php if($sample!==null): ?><a href="<?= e(url($sample)) ?>">Открыть публичный пример</a><?php endif; ?></div>
<?php if($draft===null): ?><p>Сначала сохраните черновик в конструкторе.</p><?php elseif($sample===null): ?><p>Нет доступного опубликованного объекта для предпросмотра. Схему черновика можно проверить ниже.</p><?php endif; ?>
<?php if($scope==='home'): ?><p><a href="<?= e(url('admin/site.php')) ?>">Выбрать источник главной страницы</a></p><?php endif; ?>
</section>
<?php foreach(['Черновик'=>$draft,'Опубликованная собственная компоновка'=>$published,'Наследуемая компоновка'=>$parent['layout']??null] as $heading=>$layout): ?>
<section class="panel"><h2><?= e($heading) ?></h2><?php if($layout===null): ?><p>Отсутствует.</p><?php else: ?>
<p>Режим: <?= e(layout_modes($scope)[$layout['mode']]??$layout['mode']) ?> · размещений: <?= count($layout['items']) ?></p>
<div class="layout-editor-grid">
<?php foreach(layout_regions() as $region=>$def): ?><section class="layout-editor-region layout-editor-<?= e($region) ?>"><h3><?= e($def['label']) ?></h3><?php $items=array_values(array_filter($layout['items'],static fn($r)=>$r['region']===$region));usort($items,static fn($a,$b)=>$a['weight']<=>$b['weight']);foreach($items as $r):$b=$byId[$r['block_id']]??null; ?><div class="layout-editor-item"><?= e($b['label']??('Удалённый блок №'.$r['block_id'])) ?><?php if(!$r['enabled']||!($b['enabled']??false)): ?> (отключён)<?php endif; ?><small> · <?= e($r['weight']) ?></small></div><?php endforeach; ?><?php if(!$items): ?><p class="muted">Нет блоков.</p><?php endif; ?><?php if($region==='content'&&$layout['mode']==='native'): ?><p class="layout-native-marker">Штатный вывод основного источника</p><?php endif; ?></section><?php endforeach; ?></div><?php endif; ?></section><?php endforeach; ?>
<?php endif; ?><?php page_end(); ?>

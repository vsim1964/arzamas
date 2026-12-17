<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
    require_permission('manage_blocks');
    if(!materials_ready()){redirect('admin/');}
    $registry=region_registry();$types=page_type_labels();
    $scope=is_string($_GET['scope']??null)?$_GET['scope']:'material';
    if(!isset($types[$scope])){$scope='material';}
    $context=['scope'=>$scope];
    if($scope==='home'){
        $settings=site_settings();
        $context['material_page']=($settings['home_kind']??'')==='material'&&site_target_path('material',material_id($settings['home_id']??''))!==null;
    }
    $available=region_empty_map($context);$blocks=blocks_list();$menus=menu_list();
}catch(Throwable $error){unavailable($error);}
page_start('Регионы страниц',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/blocks.php')) ?>">Блоки и регионы</a></p><h1>Регионы страниц</h1></div></div>
<section class="panel">
<p>Регион — именованная область размещения блоков. Здесь показаны прежние размещения штатного шаблона. Для опубликованной компоновки используется собственный набор размещений.</p><p><a href="<?= e(url('admin/layout.php?scope='.$scope)) ?>">Конструктор компоновки выбранного типа</a></p>
<form method="get" class="filterbar"><label for="scope">Тип страницы</label><select name="scope" id="scope"><?php foreach($types as $key=>$label): ?><option value="<?= e($key) ?>"<?= $scope===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button>Показать</button></form>
<p>Доступно регионов: <strong><?= count($available) ?></strong>. Пустые боковые колонки не занимают место. Встроенное содержимое темы пока не считается настроенным блоком.</p>
<div class="region-overview" aria-label="Схема внешних регионов">
<?php foreach(['header','navigation','page_header','left','content','right','after_content','page_bottom','footer'] as $key): ?>
<a class="region-overview-<?= e($key) ?>" href="#region-<?= e($key) ?>"><?= e($registry[$key]['label']) ?></a>
<?php endforeach; ?>
</div>
<?php if(isset($available['material_header'])): ?><p>Внутри материала дополнительно доступны четыре региона: заголовок, основной текст, информационная колонка и связи.</p><?php endif; ?>
</section>
<?php foreach($registry as $key=>$def): if(!isset($available[$key])){continue;}
    $matching=array_filter($blocks,static fn($b)=>$b['region']===$key&&in_array($b['page_scope'],['all',$scope],true)&&block_context_scope_compatible($b['kind'],$scope)&&($scope!=='home'||block_context_kind($b['kind'])!=='material'||!empty($context['material_page'])));
    $matchingMenus=array_filter($menus,static fn($m)=>$m['region']===$key);
?>
<section class="panel" id="region-<?= e($key) ?>">
<div class="admin-header"><h2><?= e($def['label']) ?></h2><a href="<?= e(url('admin/block-placement.php?region='.$key.'&scope='.$scope)) ?>">Добавить блок</a></div>
<p><?= e($def['description']) ?> · <code><?= e($key) ?></code></p>
<?php if(!$matching&&!$matchingMenus): ?><p class="muted">Нет настроенных блоков и меню.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Название</th><th>Источник</th><th>Видимость</th><th>Порядок</th><th>Статус</th></tr></thead><tbody>
<?php foreach($matching as $b): ?><tr><td><a href="<?= e(url('admin/block-placement.php?id='.$b['placement_id'])) ?>"><?= e($b['label']) ?></a></td><td>Блок</td><td><?= e(block_scopes()[$b['page_scope']]??$b['page_scope']) ?><?= $b['page_key']!==''?' · '.e($b['page_key']):'' ?><?= $b['material_type_id']?' · тип №'.e($b['material_type_id']):'' ?></td><td><?= e($b['weight']) ?></td><td><?= !$b['block_enabled']?'Блок отключён':($b['enabled']?'Включено':'Отключено') ?></td></tr><?php endforeach; ?>
<?php foreach($matchingMenus as $m): ?><tr><td><a href="<?= e(url('admin/menu-edit.php?id='.$m['id'])) ?>"><?= e($m['label']) ?></a></td><td>Меню</td><td>Все доступные страницы</td><td><?= e($m['weight']) ?></td><td><?= $m['enabled']?'Включено':'Отключено' ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
</section>
<?php endforeach; ?>
<?php page_end(); ?>

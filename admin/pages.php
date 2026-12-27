<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $registry=page_registry();$settings=site_settings();$types=content_types();
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        try{
            if(post_string('catalog_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            $config=page_catalog_normalize(['home'=>post_string('catalog_home'),'scope'=>post_string('catalog_scope'),'types'=>$_POST['catalog_types']??[],'labels'=>$_POST['catalog_labels']??[]],$types,true);
            theme_setting_set(database(),'catalog_config',json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
            redirect('admin/pages.php?saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $kind=is_string($_GET['kind']??null)?$_GET['kind']:'home';
    if(!isset($registry[$kind])){$kind='home';}
    $catalogConfig=page_catalog_config($settings,$types);
    $def=$registry[$kind];$options=site_target_options();
    $entries=$def['identity']===null?[['id'=>0,'label'=>$def['label']]]:($options[$kind]??[]);
    if($kind==='section'){
        foreach($entries as &$entry){$entry['material_type']=$entry['label'];$entry['label']=page_catalog_title($entry,$settings,$types);}unset($entry);
    }
    $aliases=database()->query('SELECT id,slug,target_kind,target_id FROM cms_aliases')->fetchAll();$byTarget=[];
    foreach($aliases as $a){$byTarget[$a['target_kind'].':'.$a['target_id']]=$a;}
    $homeKind=$settings['home_kind']??'default';
    $homeId=material_id($settings['home_id']??'');
    $homeSelected=in_array($homeKind,['material','view'],true)&&site_target_path($homeKind,$homeId)!==null;
    $homeSource=$homeSelected?(page_type_labels()[$homeKind]??'').', №'.$homeId:($catalogConfig['home']==='alphabetical'?'Алфавитная выборка':'Последние материалы');
    $counts=[];foreach($registry as $k=>$d){$counts[$k]=$d['identity']===null?1:count($options[$k]??[]);}
    $total=count($entries);$last=max(1,(int)ceil($total/100));
    $page=max(1,min($last,material_id($_GET['page']??'1')));
    $entries=array_slice($entries,($page-1)*100,100);
}catch(Throwable $e){unavailable($e);}
page_start('Страницы',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a></p><h1>Страницы сайта</h1></div><div class="actions"><a href="<?= e(url('admin/page-presentations.php')) ?>">Настройки страниц</a> <a href="<?= e(url('admin/site.php#page-addresses')) ?>">Адреса страниц</a> <a href="<?= e(url('admin/menus.php')) ?>">Меню</a> <a href="<?= e(url('admin/blocks.php')) ?>">Блоки</a></div></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки каталога сохранены.</p><?php endif; ?>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<section class="panel"><h2>Реестр типов страниц</h2><p>Страницы определяются по существующим объектам и системным маршрутам. Создавать копии материалов для реестра не требуется.</p>
<div class="table-wrap"><table><thead><tr><th>Тип страницы</th><th>Источник содержания</th><th>Системный код</th><th>Страниц</th><th>ЧПУ</th><th>Регионы</th><th>Компоновка</th></tr></thead><tbody>
<?php foreach($registry as $k=>$d): ?><tr><td><a href="<?= e(url('admin/pages.php?kind='.$k.'#page-list')) ?>"<?= $kind===$k?' aria-current="page"':'' ?>><?= e($d['label']) ?></a></td><td><?= e($d['source']) ?></td><td><code><?= e($k) ?></code></td><td><?= e($counts[$k]) ?></td><td><?= $d['alias']?'Назначается':'Корень сайта' ?></td><td><a href="<?= e(url('admin/regions.php?scope='.$k)) ?>">Регионы</a></td><td><a href="<?= e(url(page_presentation_url($k))) ?>">Настроить</a> · <?= !empty($settings[layout_key($k,'active')])?'Опубликована':'Штатная' ?></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Компоновки по типам материалов</h2>
<p>Все материалы наследуют компоновку типа страницы, если для их типа или отдельного материала нет собственной опубликованной версии.</p>
<div class="table-wrap"><table><thead><tr><th>Тип материала</th><th>Компоновка</th><th>Действие</th></tr></thead><tbody>
<?php foreach($types as $type): $tid=(int)$type['id']; ?><tr><td><?= e($type['label']) ?></td><td><?= !empty($settings[layout_key('material','active','type',$tid)])?'Собственная':(!empty($settings[layout_key('material','active')])?'Наследуется от страницы материала':'Штатный шаблон') ?></td><td><a href="<?= e(url(page_presentation_url('material','type',$tid))) ?>">Настроить</a></td></tr><?php endforeach; ?>
</tbody></table></div></section>
<section class="panel"><h2>Сохранённые особые компоновки</h2>
<?php $special=layout_configured_targets($settings);if(!$special): ?><p>Индивидуальных компоновок и компоновок типов материалов пока нет.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>К каким страницам применяется</th><th>Тип страницы</th><th>Объект</th><th>Состояние</th><th>Действие</th></tr></thead><tbody>
<?php foreach($special as $target):$name=layout_target_label($target['scope'],$target['level'],$target['id']); ?><tr><td><?= e(layout_level_label($target['level'])) ?></td><td><?= e(page_type_labels()[$target['scope']]) ?></td><td><?= e($name??('Удалённый объект №'.$target['id'])) ?></td><td><?= $target['has_active']?'Опубликована':'Не опубликована' ?><?= $target['has_draft']?' · черновик':'' ?></td><td><a href="<?= e(url(layout_target_url($target['scope'],$target['level'],$target['id']))) ?>"><?= $name===null?'Очистить':'Настроить' ?></a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<section class="panel"><h2>Настройки каталога и главной страницы</h2>
<form method="post"><?= csrf_field() ?>
<label for="catalog_home">Главная страница по умолчанию</label><select id="catalog_home" name="catalog_home"><option value="latest"<?= $catalogConfig['home']==='latest'?' selected':'' ?>>Последние материалы</option><option value="alphabetical"<?= $catalogConfig['home']==='alphabetical'?' selected':'' ?>>Алфавитный каталог</option></select>
<label for="catalog_scope">Состав общего каталога</label><select id="catalog_scope" name="catalog_scope"><option value="all"<?= $catalogConfig['scope']==='all'?' selected':'' ?>>Все типы материалов</option><option value="selected"<?= $catalogConfig['scope']==='selected'?' selected':'' ?>>Только отмеченные типы</option></select>
<div class="table-wrap"><table><thead><tr><th>Включить</th><th>Тип материала</th><th>Название раздела (необязательно)</th></tr></thead><tbody>
<?php foreach($types as $type):$name=$type['machine_name']; ?><tr><td><input type="checkbox" aria-label="<?= e($type['label']) ?>" name="catalog_types[]" value="<?= e($name) ?>"<?= in_array($name,$catalogConfig['types'],true)?' checked':'' ?>></td><td><?= e($type['label']) ?></td><td><input name="catalog_labels[<?= e($name) ?>]" maxlength="160" value="<?= e($catalogConfig['labels'][$name]??'') ?>" placeholder="<?= e($type['label']) ?>"></td></tr><?php endforeach; ?>
</tbody></table></div><input type="hidden" name="catalog_complete" value="1"><button>Сохранить настройки каталога</button></form>
<p class="muted">Настройки не зависят от темы. Назначенный отдельно материал или массив данных сохраняет приоритет на главной. Отдельные разделы доступны независимо от состава общего каталога.</p><p><a href="<?= e(url('admin/site.php')) ?>">Настроить источник главной страницы</a></p></section>
<section class="panel" id="page-list"><h2><?= e($def['label']) ?> — экземпляры (<?= e($total) ?>)</h2>
<form method="get" class="filterbar"><label for="kind">Тип страницы</label><select id="kind" name="kind"><?php foreach(page_type_labels() as $k=>$label): ?><option value="<?= e($k) ?>"<?= $kind===$k?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button>Показать</button></form>
<div class="table-wrap"><table><thead><tr><th>Название страницы</th><th>Тип материала</th><th>Источник содержания</th><th>Системный адрес</th><th>Публичный адрес</th><th>Компоновка</th><th>Действия</th></tr></thead><tbody>
<?php foreach($entries as $entry):
    $id=(int)$entry['id'];$path=page_system_path($kind,$id,$entry['machine_name']??null);if($path===null){continue;}
    $alias=$byTarget[$kind.':'.$id]??null;
    $typeLabel=$entry['material_type']??(in_array($kind,['term','search','view'],true)?'По условиям выборки':($kind==='catalog'||$kind==='home'?'По профилю / источнику':'—'));
    $source=$kind==='home'?$homeSource:$def['source'];
    $edit=$alias?'admin/site.php?alias='.$alias['id'].'#page-addresses':'admin/site.php?kind='.$kind.'&target_id='.$id.'#page-addresses';
?>
<tr><td><?= e($entry['label']) ?></td><td><?= e($typeLabel) ?></td><td><?= e($source) ?></td><td><code><?= e('/'.$path) ?></code></td><td><a href="<?= e(url($path)) ?>"><?= e('/'.public_path($path)) ?></a></td><td><?php if($def['identity']!==null): ?><a href="<?= e(url(page_presentation_url($kind,'page',$id))) ?>"><?= !empty($settings[layout_key($kind,'active','page',$id)])?'Индивидуальная':'Настроить индивидуально' ?></a><?php else: ?><a href="<?= e(url(page_presentation_url($kind))) ?>">Настроить</a><?php endif; ?></td><td><?php if($def['alias']): ?><a href="<?= e(url($edit)) ?>"><?= $alias?'Изменить адрес':'Назначить адрес' ?></a><?php else: ?><a href="<?= e(url('admin/site.php')) ?>">Настроить источник</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if(!$total): ?><p>Нет доступных страниц этого типа.</p><?php endif; ?>
<?php if($last>1): ?><div class="pagination"><?php if($page>1): ?><a href="<?= e(url('admin/pages.php?kind='.$kind.'&page='.($page-1).'#page-list')) ?>">Назад</a><?php endif; ?><span>Страница <?= e($page) ?> из <?= e($last) ?></span><?php if($page<$last): ?><a href="<?= e(url('admin/pages.php?kind='.$kind.'&page='.($page+1).'#page-list')) ?>">Далее</a><?php endif; ?></div><?php endif; ?>
</section>
<?php page_end(); ?>

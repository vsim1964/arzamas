<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $options=site_target_options();$settings=site_settings();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $action=post_string('action');
   if($action==='home'){
    $kind=post_string('kind');$id=material_id(post_string('target_id'));
    if($kind==='default'){$id=0;}
    elseif(!in_array($kind,['material','view'],true)||site_target_path($kind,$id)===null){throw new InvalidArgumentException('Выберите опубликованный материал или включённое представление.');}
    $pdo=database();$pdo->beginTransaction();
    try{theme_setting_set($pdo,'home_kind',$kind);theme_setting_set($pdo,'home_id',(string)$id);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
   }elseif($action==='image_optimization'){
    $quality=filter_var(post_string('quality'),FILTER_VALIDATE_INT,['options'=>['min_range'=>60,'max_range'=>100]]);
    $target=filter_var(post_string('target_kb'),FILTER_VALIDATE_INT,['options'=>['min_range'=>50,'max_range'=>5000]]);
    $side=post_string('max_side');
    if($quality===false||$target===false||!in_array($side,['1600','2400','3200','original'],true)){throw new InvalidArgumentException('Проверьте качество WebP и максимальный размер.');}
    $pdo=database();$pdo->beginTransaction();
    try{
     theme_setting_set($pdo,'image_optimize',post_string('enabled')==='1'?'1':'0');
     theme_setting_set($pdo,'image_quality',(string)$quality);
     theme_setting_set($pdo,'image_target_kb',(string)$target);
     theme_setting_set($pdo,'image_max_side',$side);
     theme_setting_set($pdo,'image_png_lossless',post_string('png')==='1'?'1':'0');
     $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
   }elseif($action==='alias'){
    $slug=trim(post_string('slug'));$kind=post_string('kind');$id=material_id(post_string('target_id'));
    if(!valid_alias($slug)||!isset(page_type_labels(true)[$kind])||site_target_path($kind,$id)===null){throw new InvalidArgumentException('Введите допустимый адрес и выберите доступную страницу.');}
    $aliasId=material_id(post_string('alias_id'));
    if($aliasId){database()->prepare('UPDATE cms_aliases SET slug=?,target_kind=?,target_id=? WHERE id=?')->execute([$slug,$kind,$id,$aliasId]);}
    else{database()->prepare('INSERT INTO cms_aliases(slug,target_kind,target_id) VALUES(?,?,?)')->execute([$slug,$kind,$id]);}
   }elseif($action==='delete_alias'){
    database()->prepare('DELETE FROM cms_aliases WHERE id=?')->execute([material_id(post_string('alias_id'))]);
   }else{throw new InvalidArgumentException('Неизвестное действие.');}
   redirect('admin/site.php?saved=1');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}
  catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062){$error='Адрес или страница уже используется другим псевдонимом.';}else{throw $e;}}
 }
 $aliases=database()->query('SELECT * FROM cms_aliases ORDER BY slug')->fetchAll();
 $editId=material_id($_GET['alias']??'');$edit=null;
 foreach($aliases as $a){if((int)$a['id']===$editId){$edit=$a;break;}}
 $prefillKind=is_string($_GET['kind']??null)?$_GET['kind']:'material';
 if(!isset(page_type_labels(true)[$prefillKind])){$prefillKind='material';}
 $prefillId=material_id($_GET['target_id']??'');
 if(!$edit&&site_target_path($prefillKind,$prefillId)!==null){foreach($aliases as $a){if($a['target_kind']===$prefillKind&&(int)$a['target_id']===$prefillId){$edit=$a;break;}}}
 $formKind=$edit['target_kind']??$prefillKind;$formId=(int)($edit['target_id']??$prefillId);
}catch(Throwable $e){unavailable($e);}
page_start('Настройки сайта',true);
?>
<div class="admin-header"><h1>Настройки сайта</h1><div class="actions"><a href="<?= e(url('admin/analytics.php')) ?>">Веб-аналитика</a> <a href="<?= e(url('admin/seo.php')) ?>">SEO</a> <a href="<?= e(url('admin/geo.php')) ?>">SEO и GEO</a> <a href="<?= e(url('admin/pages.php')) ?>">Страницы</a> <a class="button" href="<?= e(url('admin/menus.php')) ?>">Меню</a></div></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?><?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<section class="panel"><h2>Главная страница</h2><form method="post" data-target-form><?= csrf_field() ?><input type="hidden" name="action" value="home">
<label>Источник<select name="kind" data-target-kind><?php foreach(['default'=>'Каталог по профилю сайта','material'=>'Материал','view'=>'Массив данных'] as $k=>$label): ?><option value="<?= e($k) ?>" <?= ($settings['home_kind']??'default')===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<?php render_target_select($options,(int)($settings['home_id']??0),$settings['home_kind']??'default'); ?><button>Сохранить главную страницу</button></form><small>Если выбранный источник удалён или отключён, отображается главная страница по профилю сайта.</small></section>
<?php $imageOptions=image_optimization_settings($settings); ?>
<section class="panel" id="image-optimization"><h2>Оптимизация изображений</h2>
<?php if(!image_optimizer_available()||!function_exists('exif_read_data')): ?><p class="notice error">Для преобразования JPEG и WebP включите PHP GD с WebP и EXIF. GD/WebP: <?= image_optimizer_available()?'доступно':'нет' ?>; EXIF: <?= function_exists('exif_read_data')?'доступно':'нет' ?>.</p><?php endif; ?>
<?php if(!function_exists('curl_init')): ?><p class="notice error">Для загрузки изображений по URL включите PHP cURL (extension=curl).</p><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="image_optimization">
<label class="checkbox-label"><input type="checkbox" name="enabled" value="1" <?= $imageOptions['enabled']?'checked':'' ?>> Автоматически оптимизировать при загрузке</label>
<label>Качество WebP (60–100)<input type="number" name="quality" min="60" max="100" required value="<?= e($imageOptions['quality']) ?>"></label>
<label>Целевой объём фотографии (КБ, 50–5000)<input type="number" name="target_kb" min="50" max="5000" required value="<?= e($imageOptions['target_kb']) ?>"></label>
<label>Максимальная длинная сторона фотографии<select name="max_side"><?php foreach(['1600'=>'1600 пикселей','2400'=>'2400 пикселей','3200'=>'3200 пикселей','original'=>'Исходное разрешение'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= (string)$key===$imageOptions['max_side']?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label class="checkbox-label"><input type="checkbox" name="png" value="1" <?= $imageOptions['png']?'checked':'' ?>> Оптимизировать PNG без потерь</label>
<p class="muted">PNG сохраняет разрешение и прозрачность. GIF и анимированный WebP сохраняются без перекодирования. Встроенные SVG проходят отдельную проверку. Лимиты: исходник 5 МБ, встроенное изображение 1 МБ и 3000 пикселей, весь HTML 4 МБ. При загрузке можно отказаться от оптимизации отдельного изображения. Целевой объём действует для обычных JPEG и WebP: разрешение уменьшается при необходимости до 320 пикселей, качество сохраняется. При исходном разрешении, анимации, прозрачности, профиле или EXIF в WebP и PNG без потерь предел может быть превышен. Ранее загруженные файлы автоматически не изменяются. Для существующих обложек, дополнительных изображений и блоков отметьте «Оптимизировать текущее изображение» в форме редактирования. Для выборочной офлайн-обработки используйте tools/optimize-existing-images.php (см. docs/IMAGE_OPTIMIZATION.md).</p>
<button>Сохранить настройки изображений</button></form></section>
<section class="panel" id="page-addresses"><h2>Адреса страниц</h2><p>Материалы получают адреса автоматически. Для остальных типов страниц можно назначить короткий адрес вручную. Здесь можно изменить адрес вручную, например на bart. Старые числовые адреса продолжают работать. Для коротких адресов требуется Apache mod_rewrite.</p>
<form method="post" data-target-form><?= csrf_field() ?><input type="hidden" name="action" value="alias"><input type="hidden" name="alias_id" value="<?= e($edit['id']??0) ?>">
<label>Адрес (без начального /)<input name="slug" maxlength="160" required value="<?= e($edit['slug']??'') ?>" placeholder="books"></label>
<label>Тип страницы<select name="kind" data-target-kind><?php foreach(page_type_labels(true) as $k=>$label): ?><option value="<?= e($k) ?>" <?= $formKind===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<?php render_target_select($options,$formId,$formKind); ?><button><?= $edit?'Изменить адрес':'Добавить адрес' ?></button><?php if($edit): ?> <a href="<?= e(url('admin/site.php')) ?>">Отмена</a><?php endif; ?></form>
<?php $bulkForm=bulk_toolbar('aliases',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Публичный адрес</th><th>Тип страницы</th><th>Системный адрес</th><th>Действия</th></tr></thead><tbody><?php foreach($aliases as $a): $path=site_target_path($a['target_kind'],(int)$a['target_id']); ?><tr><?php bulk_checkbox($bulkForm,(int)$a['id'],$a['slug'],true); ?><td><?= e($a['slug']) ?></td><td><?= e(page_type_labels()[$a['target_kind']]??$a['target_kind']) ?></td><td><?= e($path??'Недоступна') ?></td><td class="actions"><?php if($path!==null): ?><a href="<?= e(url($path)) ?>">Открыть</a><?php endif; ?><a href="<?= e(url('admin/site.php?alias='.$a['id'])) ?>">Изменить</a><form class="inline" method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_alias"><input type="hidden" name="alias_id" value="<?= e($a['id']) ?>"><button class="danger">Удалить</button></form></td></tr><?php endforeach; ?></tbody></table></div></section>
<script src="<?= e(url('assets/js/site.js')) ?>" defer></script><?php page_end(); ?>

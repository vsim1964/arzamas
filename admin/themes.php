<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_themes');if(!materials_ready()){redirect('admin/');}
 $themes=theme_registry();$state=theme_public_state();
 $key=$_GET['theme']??$state['key'];
 if(!is_string($key)||!isset($themes[$key])){not_found();}
 $data=theme_config($key);$siteName=$state['site_name'];$logo=$state['logo'];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $action=post_string('action');
  $newLogo=null;
  try{
   if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью. Проверьте ограничения PHP.');}
   if($action==='reset'){
    database()->prepare('DELETE FROM cms_theme_settings WHERE theme_key=?')->execute([$key]);
    redirect('admin/themes.php?theme='.$key.'&saved=1');
   }
   if(!in_array($action,['save','activate'],true)){throw new InvalidArgumentException('Неизвестное действие.');}
   $raw=[];foreach(array_keys(theme_defaults()) as $field){$raw[$field]=post_string($field);}
   $data=array_replace($data,$raw);
   $siteName=trim(post_string('site_name'));
   if(!valid_label($siteName)){throw new InvalidArgumentException('Название сайта: от 1 до 160 символов.');}
   $data=theme_normalize($data);
   $file=$_FILES['logo']??[];
   $newLogo=save_image(is_array($file)?$file:[],true);
   $nextLogo=$newLogo??(post_string('remove_logo')==='1'?'':$logo);
   theme_save($key,$data,$siteName,$nextLogo,$action==='activate');
   if($logo!==$nextLogo&&$logo!==''){remove_image($logo);}
   redirect('admin/themes.php?theme='.$key.'&saved=1');
  }catch(InvalidArgumentException $error){if($newLogo){remove_image($newLogo);}$errorMessage=$error->getMessage();}
  catch(Throwable $error){if($newLogo){remove_image($newLogo);}throw $error;}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Оформление',true);
$colors=['background'=>'Фон страницы','surface'=>'Фон блоков и материалов','text'=>'Цвет текста','accent'=>'Ссылки и акцент','header'=>'Верхняя панель','header_text'=>'Текст верхней панели'];
$fonts=['system'=>'Системный','serif'=>'Georgia / Times New Roman','sans'=>'Arial / Helvetica','mono'=>'Моноширинный'];
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a></p><h1>Оформление</h1></div><a href="<?= e(url()) ?>" target="_blank" rel="noopener">Открыть сайт</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<div class="admin-grid"><?php foreach($themes as $theme): ?><section class="panel"><h2><?= e($theme['label']) ?></h2><p><?= e($theme['description']) ?></p><p class="muted"><?= $theme['key']===$state['key']?'Активная тема':'Неактивная тема' ?><?= $theme['key']===$key?' · Настраивается':'' ?></p><a href="<?= e(url('admin/themes.php?theme='.$theme['key'])) ?>">Настроить</a></section><?php endforeach; ?></div>
<h2>Настройки темы «<?= e($themes[$key]['label']) ?>»</h2>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<section class="panel"><h2>Название и логотип сайта</h2><p>Общие для всех тем.</p>
<label for="site_name">Название</label><input id="site_name" name="site_name" maxlength="160" required value="<?= e($siteName) ?>">
<?php if($logo!==''): ?><img class="image-preview" src="<?= e(url('logo.php')) ?>" alt="Текущий логотип"><label class="checkbox-label"><input type="checkbox" name="remove_logo" value="1"> Удалить логотип</label><?php endif; ?>
<label for="logo">Загрузить логотип</label><input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/gif"><small>PNG, JPEG, WebP, GIF до 5 МБ. Новое изображение заменяет прежнее.</small></section>
<p class="muted">Содержимое страниц, вступительные тексты и изображения настраиваются в <a href="<?= e(url('admin/block-library.php')) ?>">библиотеке блоков</a> и <a href="<?= e(url('admin/page-presentations.php')) ?>">представлениях страниц</a>.</p>
<section class="panel"><h2>Цветовая гамма</h2><div class="theme-color-grid"><?php foreach($colors as $field=>$label): ?><div><label for="<?= e($field) ?>"><?= e($label) ?></label><input type="color" name="<?= e($field) ?>" id="<?= e($field) ?>" value="<?= e(preg_match('/^#[0-9a-fA-F]{6}$/D',(string)$data[$field])?$data[$field]:theme_defaults()[$field]) ?>"></div><?php endforeach; ?></div></section>
<section class="panel"><h2>Типографика и макет</h2>
<?php foreach(['font'=>'Основной шрифт','heading_font'=>'Шрифт заголовков'] as $field=>$label): ?><label for="<?= e($field) ?>"><?= e($label) ?></label><select id="<?= e($field) ?>" name="<?= e($field) ?>"><?php foreach($fonts as $f=>$name): ?><option value="<?= e($f) ?>" <?= $data[$field]===$f?'selected':'' ?>><?= e($name) ?></option><?php endforeach; ?></select><?php endforeach; ?>
<div class="theme-color-grid"><?php foreach(['font_size'=>['Размер шрифта',14,24],'site_width'=>['Максимальная ширина сайта',800,1800],'sidebar_width'=>['Ширина боковых колонок',160,360],'radius'=>['Скругление углов',0,24]] as $field=>$spec): ?><div><label for="<?= e($field) ?>"><?= e($spec[0]) ?> (px)</label><input type="number" required id="<?= e($field) ?>" name="<?= e($field) ?>" min="<?= $spec[1] ?>" max="<?= $spec[2] ?>" value="<?= e($data[$field]) ?>"></div><?php endforeach; ?></div>
</section>
<section class="panel"><h2>Пользовательский CSS</h2><p>Дополнительные правила активной темы. Применяются только на публичных страницах. До 40 КБ.</p><label for="custom_css">CSS</label><textarea class="theme-code" id="custom_css" name="custom_css" rows="12" spellcheck="false"><?= e($data['custom_css']) ?></textarea><small>Например: .public-theme h1 { letter-spacing: 1px; }</small></section>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button name="action" value="save">Сохранить настройки</button><button name="action" value="activate">Сохранить и активировать</button></div></form>
<form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="form_complete" value="1"><button class="secondary" name="action" value="reset">Вернуть настройки темы по умолчанию</button><small>Название и логотип не изменяются.</small></form>
<?php page_end(); ?>

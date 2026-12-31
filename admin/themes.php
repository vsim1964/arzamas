<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/themes/package.php';
require_once CMS_ROOT.'/modules/site/core-update-web.php';
require_installation();
$errorMessage='';$packageInfo=null;
try{
 $operator=require_permission('manage_themes');$canManagePackages=is_superadmin($operator);if(!materials_ready()){redirect('admin/');}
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
   if(in_array($action,['theme_inspect','theme_install','theme_export','theme_delete'],true)){
    if(!$canManagePackages){access_denied();}
    if($action==='theme_export'){
     $target=post_string('package_key');$tmp=tempnam(sys_get_temp_dir(),'arz-theme-');
     if($tmp===false){throw new RuntimeException('Не удалось создать временный файл.');}
     try{
      theme_package_export(CMS_ROOT,$target,$tmp);
      header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="theme-'.$target.'.zip"');
      header('Content-Length: '.filesize($tmp));readfile($tmp);
     }finally{@unlink($tmp);}
     exit;
    }
    if($action==='theme_inspect'||$action==='theme_install'){
     $upload=$_FILES['theme_zip']??null;
     if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||!is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])){
      throw new InvalidArgumentException('Выберите ZIP-пакет темы.');
     }
     $package=theme_package_read($upload['tmp_name'],post_string('theme_sha256'));
     $packageInfo=['key'=>$package['key'],'label'=>$package['label'],'count'=>count($package['files']),'sha256'=>$package['sha256']];
    }
    if($action!=='theme_inspect'){
     if(post_string('theme_trusted')!=='1'){throw new InvalidArgumentException('Подтвердите действие и доверие к источнику темы.');}
     core_update_exclusive();
     core_update_confirm_password(database(),(int)$operator['id'],post_string('theme_password'));
     $active=site_settings()['active_theme']??'modern';
     if($action==='theme_install'){
      theme_package_install($package,CMS_ROOT,$active,post_string('theme_replace')==='1');
      redirect('admin/themes.php?theme='.$package['key'].'&package_saved=installed');
     }
     theme_package_delete(CMS_ROOT,post_string('package_key'),$active);
     redirect('admin/themes.php?package_saved=deleted');
    }
   }elseif($action==='reset'){
    database()->prepare('DELETE FROM cms_theme_settings WHERE theme_key=?')->execute([$key]);
    redirect('admin/themes.php?theme='.$key.'&saved=1');
   }
   elseif(!in_array($action,['save','activate'],true)){throw new InvalidArgumentException('Неизвестное действие.');}
   elseif(in_array($action,['save','activate'],true)){
   $raw=[];foreach(array_keys(theme_defaults()) as $field){$raw[$field]=post_string($field);}
   $data=array_replace($data,$raw);
   $siteName=trim(post_string('site_name'));
   if(!valid_label($siteName)){throw new InvalidArgumentException('Название сайта: от 1 до 160 символов.');}
   $data=theme_normalize($data);
   $file=$_FILES['logo']??[];
   $newLogo=save_image(is_array($file)?$file:[],post_string('logo_original')==='1',$logoReport);
   $nextLogo=$newLogo??(post_string('remove_logo')==='1'?'':$logo);
   theme_save($key,$data,$siteName,$nextLogo,$action==='activate');
   if($logo!==$nextLogo&&$logo!==''){remove_image($logo);}
   if($newLogo){image_report_flash(['Логотип'=>$logoReport]);}
   redirect('admin/themes.php?theme='.$key.'&saved=1');
   }
  }catch(InvalidArgumentException|JsonException $error){if($newLogo){remove_image($newLogo);}$errorMessage=$error->getMessage();}
  catch(Throwable $error){if($newLogo){remove_image($newLogo);}if(str_starts_with($action,'theme_')){error_log('Theme package: '.get_class($error));$errorMessage='Операция с темой не завершена. Проверьте права записи и журнал PHP.';}else{throw $error;}}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Оформление',true);
$colors=['background'=>'Фон страницы','surface'=>'Фон блоков и материалов','text'=>'Цвет текста','accent'=>'Ссылки и акцент','header'=>'Верхняя панель','header_text'=>'Текст верхней панели'];
$fonts=['system'=>'Системный','serif'=>'Georgia / Times New Roman','sans'=>'Arial / Helvetica','mono'=>'Моноширинный'];
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a></p><h1>Оформление</h1></div><a href="<?= e(url()) ?>" target="_blank" rel="noopener">Открыть сайт</a></div>
<?php image_report_render(); ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if(isset($_GET['package_saved'])): ?><p class="notice"><?= $_GET['package_saved']==='deleted'?'Тема удалена. Файлы сохранены в защищённой резервной папке.':'Тема установлена. Активируйте её после проверки настроек.' ?></p><?php endif; ?>
<?php if($canManagePackages): ?>
<section class="panel"><h2>Установить тему из ZIP</h2>
<p>Установите доверенную тему или обновите неактивную пользовательскую тему. Архив может содержать исполняемый PHP-код. Проверка структуры не гарантирует безопасность кода. Настройки темы и материалы не меняются.</p>
<?php if($packageInfo!==null&&$errorMessage===''): ?><p class="notice">Проверена тема «<?= e($packageInfo['label']) ?>» (<?= e($packageInfo['key']) ?>), файлов: <?= e($packageInfo['count']) ?>. SHA-256: <?= e($packageInfo['sha256']) ?>. Для установки повторно выберите архив.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<label for="theme_zip">ZIP темы (до 32 МБ)</label><input id="theme_zip" type="file" name="theme_zip" accept=".zip,application/zip" required>
<label for="theme_sha256">SHA-256 (необязательно)</label><input id="theme_sha256" name="theme_sha256" maxlength="64" value="<?= e(post_string('theme_sha256')) ?>" pattern="[A-Fa-f0-9]{64}">
<label class="checkbox-label"><input type="checkbox" name="theme_replace" value="1"> Обновить ранее установленную неактивную тему</label>
<label class="checkbox-label"><input type="checkbox" name="theme_trusted" value="1"> Доверяю источнику темы и подтверждаю установку</label>
<label for="theme_password">Пароль администратора (для установки)</label><input id="theme_password" type="password" name="theme_password" autocomplete="current-password" maxlength="72">
<small>Установочный ключ не требуется. Доступны HTTP и HTTPS. Рекомендуется HTTPS: по HTTP пароль и данные сеанса не шифруются. При обновлении старые файлы сохраняются в site/config.</small>
<input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button name="action" value="theme_inspect" class="secondary">Проверить ZIP</button><button name="action" value="theme_install">Установить тему</button></div>
</form></section>
<?php endif; ?>
<div class="admin-grid"><?php foreach($themes as $theme): $managed=$canManagePackages&&theme_package_key($theme['key'])&&str_starts_with($theme['asset_path'],'site/themes/'); ?>
<section class="panel"><h2><?= e($theme['label']) ?></h2><p><?= e($theme['description']) ?></p><p class="muted"><?= $theme['key']===$state['key']?'Активная тема':'Неактивная тема' ?><?= $theme['key']===$key?' · Настраивается':'' ?></p>
<a href="<?= e(url('admin/themes.php?theme='.$theme['key'])) ?>">Настроить</a>
<?php if($managed): ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="package_key" value="<?= e($theme['key']) ?>"><input type="hidden" name="form_complete" value="1"><button class="secondary" name="action" value="theme_export">Экспорт ZIP</button></form>
<?php if($theme['key']!==$state['key']): ?><details><summary>Удалить тему</summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="package_key" value="<?= e($theme['key']) ?>">
<label>Пароль администратора <input type="password" name="theme_password" autocomplete="current-password" required maxlength="72"></label>
<label class="checkbox-label"><input type="checkbox" name="theme_trusted" value="1" required> Подтверждаю удаление (файлы останутся в закрытой резервной папке, настройки сохранятся)</label>
<input type="hidden" name="form_complete" value="1"><button class="danger" name="action" value="theme_delete">Удалить тему</button></form></details><?php endif; ?>
<?php endif; ?></section><?php endforeach; ?></div>
<h2>Настройки темы «<?= e($themes[$key]['label']) ?>»</h2>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<section class="panel"><h2>Название и логотип сайта</h2><p>Общие для всех тем.</p>
<label for="site_name">Название</label><input id="site_name" name="site_name" maxlength="160" required value="<?= e($siteName) ?>">
<?php if($logo!==''): ?><img class="image-preview" src="<?= e(url('logo.php')) ?>" alt="Текущий логотип"><label class="checkbox-label"><input type="checkbox" name="remove_logo" value="1"> Удалить логотип</label><?php endif; ?>
<label for="logo">Загрузить логотип</label><input id="logo" name="logo" type="file" accept="image/png,image/jpeg,image/webp,image/gif"><label class="checkbox-label"><input type="checkbox" name="logo_original" value="1"> Загрузить логотип без оптимизации</label><small>PNG, JPEG, WebP, GIF до 5 МБ. Новое изображение заменяет прежнее.</small></section>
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

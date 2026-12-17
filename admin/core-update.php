<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/site/update-package.php';
require_once CMS_ROOT.'/modules/site/core-installer.php';
require_installation();
require_admin();
$error='';$info=null;$hash='';$installedUpdate=null;
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    $hash=post_string('sha256');
    try{
        $upload=$_FILES['package']??null;
        if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||
           !is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])){
            throw new InvalidArgumentException('Выберите ZIP-пакет. Проверьте ограничения загрузки PHP.');
        }
        $info=update_package_inspect($upload['tmp_name'],$hash,CMS_VERSION,schema_version(database()));
        if(post_string('action')==='install'){
            if(!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){throw new InvalidArgumentException('Опытная установка разрешена только локально.');}
            if(post_string('backup')!=='1'){throw new InvalidArgumentException('Сначала сохраните независимую резервную копию базы и папки сайта.');}
            core_update_exclusive();
            $installedUpdate=core_update_install(CMS_ROOT,$upload['tmp_name'],$hash,CMS_VERSION,schema_version(database()));
        }
    }catch(InvalidArgumentException|JsonException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Core update: '.get_class($e));$error='Операция не завершена. Если сайт заблокирован, остановите Apache и выполните tools/recover-core-update.php. См. docs/CORE_UPDATES.md.';}
}
page_start('Обновление ядра',true);
?>
<h1>Обновление ядра CMS</h1>
<p><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a></p>
<section class="panel">
<p>Установленная версия: <?= e(CMS_VERSION) ?>; схема БД: <?= e(schema_version(database())) ?>.</p>
<p class="notice">Испытательная версия: установка разрешена только на локальном сайте и только без изменения схемы БД. Закройте другие вкладки сайта. До установки сохраните независимую копию базы и папки сайта вне htdocs. Используйте только доверенный ZIP и отдельно опубликованный SHA-256.</p>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<label>ZIP-пакет <input type="file" name="package" accept=".zip,application/zip" required></label>
<label>SHA-256 (из доверенного источника, отдельно от ZIP) <input type="text" name="sha256" value="<?= e($hash) ?>" maxlength="64" pattern="[A-Fa-f0-9]{64}" required></label>
<label class="checkbox-label"><input type="checkbox" name="backup" value="1"> Резервные копии базы и файлов созданы; доверяю источнику пакета</label>
<div class="form-actions"><button name="action" value="inspect">Проверить пакет</button><button name="action" value="install">Установить обновление</button></div>
</form>
<?php if($installedUpdate!==null): ?>
<p class="notice">Файлы ядра обновлены до <?= e($installedUpdate['to']) ?>. Схема БД не изменялась. <a href="<?= e(url('admin/')) ?>">Открыть панель и проверить версию</a>.</p>
<?php elseif($info!==null&&$error===''): ?>
<h2>Пакет прошёл проверку</h2>
<dl><dt>Версия</dt><dd><?= e($info['from']) ?> → <?= e($info['to']) ?></dd>
<dt>Схема</dt><dd><?= e($info['from_schema']) ?> → <?= e($info['to_schema']) ?></dd>
<dt>Файлы ядра</dt><dd><?= e($info['files']) ?></dd>
<dt>Запланировано удалений</dt><dd><?= e($info['delete']) ?></dd>
<dt>SHA-256</dt><dd><?= e($info['sha256']) ?></dd></dl>
<p>Установка не производилась.</p>
<?php endif; ?>
</section>
<?php page_end(); ?>

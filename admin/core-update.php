<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/site/update-package.php';
require_once CMS_ROOT.'/modules/site/core-installer.php';
require_once CMS_ROOT.'/modules/site/core-update-web.php';
require_installation();
$admin=require_admin();
$allowed=core_update_web_allowed($_SERVER,config());
if(!$allowed){http_response_code(403);}
$error='';$info=null;$hash='';
// Defaults apply only to a fresh form. An explicit unchecked POST stays unchecked.
$isPost=($_SERVER['REQUEST_METHOD']??'GET')==='POST';
$backupChecked=!$isPost||post_string('backup')==='1';
$externalChecked=!$isPost||post_string('external_backup')==='1';
if($isPost){
    if(!$allowed){exit('Обновление ядра недоступно. Проверьте настройки site/config/local.php.');}
    verify_csrf();
    $hash=post_string('sha256');
    try{
        $action=post_string('action');
        if(!in_array($action,['inspect','install'],true)){throw new InvalidArgumentException('Неизвестная операция.');}
        $upload=$_FILES['package']??null;
        if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||
           !is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])){
            throw new InvalidArgumentException('Выберите ZIP-пакет. Проверьте ограничения загрузки PHP.');
        }
        $info=update_package_inspect($upload['tmp_name'],$hash,CMS_VERSION,schema_version(database()),true);
        core_update_preflight_files(CMS_ROOT,$info['manifest']);
        $zip=new ZipArchive();
        if($zip->open($upload['tmp_name'],ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('ZIP недоступен.');}
        try{$plans=core_migration_package($zip,$info['manifest']);core_migration_preflight(database(),$plans,$info['from_schema']);}
        finally{$zip->close();}
        $requiresInternal=$info['from_schema']!==$info['to_schema']||$plans;
        if($requiresInternal){$externalChecked=false;}
        if($action==='install'){
            if(post_string('backup')!=='1'){throw new InvalidArgumentException('Сначала сохраните независимую резервную копию базы и папки сайта.');}
            $external=post_string('external_backup')==='1';
            if($external&&$requiresInternal){
                throw new InvalidArgumentException('При миграции схемы БД требуется встроенная проверенная резервная копия.');
            }
            core_update_exclusive();
            core_update_confirm_password(database(),(int)$admin['id'],post_string('current_password'));
            // Continue rollback/installation if the browser disconnects. Host
            // process time limits still apply; the durable marker handles interruption.
            ignore_user_abort(true);
            $result=core_update_install(CMS_ROOT,$upload['tmp_name'],$hash,CMS_VERSION,schema_version(database()),null,database(),$external ? null : (fn()=>backup_create()));
            $_SESSION['core_update_backup']=$result['backup'];
            $_SESSION['core_update_success']=$info['to'];
            redirect('admin/core-update.php');
        }
    }catch(InvalidArgumentException|JsonException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Core update: '.get_class($e));$error='Операция не завершена. Проверьте журнал PHP и docs/CORE_UPDATES.md.';if(file_exists(CMS_ROOT.'/site/config/.core-update-pending')){http_response_code(503);exit('Обновление прервано. Остановите доступ к сайту и выполните tools/recover-core-update.php через PHP CLI либо восстановите независимую копию через панель хостинга.');}}
}
$success=$_SESSION['core_update_success']??null;$savedBackup=$_SESSION['core_update_backup']??null;unset($_SESSION['core_update_success'],$_SESSION['core_update_backup']);
page_start('Обновление ядра',true);
?>
<h1>Обновление ядра CMS</h1>
<p><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a></p>
<section class="panel">
<p>Установленная версия: <?= e(CMS_VERSION) ?>; схема БД: <?= e(schema_version(database())) ?>.</p>
<p class="notice">Установка доступна по HTTP и HTTPS. По умолчанию выбрана ранее созданная внешняя копия базы и файлов, поэтому встроенный снимок данных (до 32 МБ) не создаётся. Чтобы использовать встроенный снимок, снимите вторую галочку. При миграции схемы БД он обязателен. HTTPS рекомендуется: по HTTP пароль передаётся без шифрования. Закройте другие вкладки сайта и остановите фоновые задания. До установки сохраните независимую копию базы и всей папки сайта вне веб-каталога. Используйте только доверенный ZIP и отдельно опубликованный SHA-256.</p>
<?php if(is_string($success)&&$success===CMS_VERSION): ?><p class="notice">Ядро успешно обновлено до версии <?= e($success) ?>. Проверьте сайт и административную панель.</p><?php if(is_string($savedBackup)): ?><p>Резервная копия до обновления: <code>site/config/<?= e($savedBackup) ?></code>. Скачайте через файловый менеджер хостинга.</p><?php endif; ?><?php endif; ?>
<?php if(!$allowed): ?><p class="notice error">Обновление недоступно: проверьте настройки доступа. См. раздел «Доступ» в docs/CORE_UPDATES.md.</p><?php else: ?>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<label>ZIP-пакет <input type="file" name="package" accept=".zip,application/zip" required></label>
<label>SHA-256 (из доверенного источника, отдельно от ZIP) <input type="text" name="sha256" value="<?= e($hash) ?>" maxlength="64" pattern="[A-Fa-f0-9]{64}" required></label>
<p class="notice">Обе галочки предварительно отмечены. CMS не проверяет наличие внешней копии. Устанавливайте обновление только после фактического создания свежих копий базы и файлов; без них восстановление может быть невозможно.</p>
<label class="checkbox-label"><input type="checkbox" name="backup" value="1"<?= $backupChecked?' checked':'' ?>> Резервные копии базы и файлов созданы; доверяю источнику пакета</label>
<label class="checkbox-label"><input type="checkbox" name="external_backup" value="1"<?= $externalChecked?' checked':'' ?>> Использовать внешнюю резервную копию хостинга вместо встроенной (только без миграции схемы БД)</label>
<label>Текущий пароль администратора (только для установки) <input type="password" name="current_password" maxlength="72" autocomplete="current-password"></label>
<div class="form-actions"><button name="action" value="inspect">Проверить пакет</button><button name="action" value="install">Установить обновление</button></div>
</form>
<?php if($info!==null&&$error===''): ?>
<h2>Пакет прошёл проверку</h2>
<dl><dt>Версия</dt><dd><?= e($info['from']) ?> → <?= e($info['to']) ?></dd>
<dt>Схема</dt><dd><?= e($info['from_schema']) ?> → <?= e($info['to_schema']) ?></dd>
<dt>Файлы ядра</dt><dd><?= e($info['files']) ?></dd>
<dt>Запланировано удалений</dt><dd><?= e($info['delete']) ?></dd>
<dt>SHA-256</dt><dd><?= e($info['sha256']) ?></dd></dl>
<?php if($info['to_schema']!==$info['from_schema']): ?><p class="notice">Этот пакет меняет схему БД. Требуется встроенная резервная копия; галочка внешней копии снята.</p><?php endif; ?>
<p>Установка не производилась.</p>
<?php endif; ?>
<?php endif; ?>
</section>
<?php page_end(); ?>

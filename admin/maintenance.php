<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            $action=post_string('action');
            if($action==='maintenance'){
                theme_setting_set(database(),'maintenance',post_string('enabled')==='1'?'1':'0');redirect('admin/maintenance.php?saved=1');
            }
            if($action==='backup'){
                $snapshot=backup_create();
                header('Content-Type: application/json; charset=UTF-8');
                header('Content-Disposition: attachment; filename="cms-backup-'.gmdate('Ymd-His').'.json"');
                header('Cache-Control: no-store');header('Content-Length: '.strlen($snapshot));echo $snapshot;exit;
            }
            throw new InvalidArgumentException('Неизвестное действие.');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $settings=site_settings();$actual=database()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing=array_diff(backup_tables(),$actual);
    $logFile=ini_get('error_log');$log='';
    if(is_string($logFile)&&$logFile!==''&&is_file($logFile)&&is_readable($logFile)){
        $handle=fopen($logFile,'rb');
        if($handle){$size=filesize($logFile);if($size>32768){fseek($handle,-32768,SEEK_END);} $log=(string)stream_get_contents($handle,32768);fclose($handle);}
    }
}catch(Throwable $e){unavailable($e);}
page_start('Обслуживание',true);
?>
<h1>Обслуживание CMS «<?= e(CMS_NAME) ?>»</h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?><?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<section class="panel"><h2>Техническое обслуживание</h2><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="maintenance"><label class="checkbox-label"><input type="checkbox" name="enabled" value="1" <?= ($settings['maintenance']??'0')==='1'?'checked':'' ?>> Закрыть публичные страницы (HTTP 503)</label><button>Сохранить</button></form><p>Панель управления остаётся доступной. Режим не блокирует изменения другими редакторами и прямую выдачу уже загруженных публичных изображений.</p></section>
<section class="panel"><h2>Резервное копирование и экспорт</h2><p>Перенос старой локальной конфигурации и изображений в site/: см. <code>docs/STORAGE.md</code>. Выполняется отдельно из командной строки при остановленном Apache.</p><p>Снимок всех таблиц CMS, включая пользователей, материалы, структуру, настройки и ссылки, и используемых растровых изображений (до 32 МБ в JSON). Не включает пароли подключения к БД, исходный код и файлы собственных тем. Перед экспортом прекратите параллельное редактирование.</p><p class="notice">Копия содержит закрытые материалы и хеши паролей. Храните её вне веб-каталога и Git, не передавайте посторонним.</p><form method="post"><?= csrf_field() ?><button name="action" value="backup">Скачать резервную копию</button></form>
<h3>Восстановление / импорт</h3><p>Создайте отдельную пустую базу в phpMyAdmin и чистый клон CMS той же версии. Не запускайте установщик в новом клоне. Из рабочей папки CMS выполните команду в Git Bash, подставив свои пути:</p><pre class="theme-code">/c/xampp/php/php.exe tools/restore.php "/c/Backups/CMS/backup.json" cms_copy "/c/xampp/htdocs/CMS-copy"</pre><p>Восстановление не заменяет существующую установку. Пользователи сохраняются, сеансы аннулируются. Собственные темы перенесите отдельно. Подробности в docs/TESTING.md.</p></section>
<section class="panel"><h2>Обновление ядра</h2><p>Проверка и установка доверенных ZIP-пакетов ядра (испытательный режим).</p><a class="button" href="<?= e(url('admin/core-update.php')) ?>">Обновление CMS из ZIP</a></section>
<section class="panel"><h2>Диагностика</h2><dl><dt>Версия CMS</dt><dd><?= e(CMS_NAME . ' ' . CMS_DISPLAY_VERSION) ?></dd><dt>Схема</dt><dd><?= e(schema_version(database())) ?></dd><dt>Таблицы CMS</dt><dd><?= e(count(backup_tables())-count($missing)) ?> из <?= e(count(backup_tables())) ?></dd><dt>Отсутствуют</dt><dd><?= e(implode(', ',$missing)?:'Нет') ?></dd><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd><dt>База данных</dt><dd><?= e(database()->getAttribute(PDO::ATTR_SERVER_VERSION)) ?></dd><dt>Локальная конфигурация</dt><dd><?= storage_config_path(CMS_ROOT)===CMS_CONFIG?'site/config/local.php':'config/local.php (прежний путь)' ?></dd><dt>Хранилище изображений</dt><dd>site/uploads — <?= storage_protected_directory(storage_upload_directory(CMS_ROOT))&&is_writable(storage_upload_directory(CMS_ROOT))?'Доступна запись':'Проверьте права и защиту каталога' ?></dd><dt>Прежнее хранилище</dt><dd><?= is_dir(CMS_ROOT.'/uploads')?count(array_filter(scandir(CMS_ROOT.'/uploads')?:[],'storage_image_name')):0 ?> изображений</dd><dt>mod_rewrite</dt><dd><?= function_exists('apache_get_modules')?(in_array('mod_rewrite',apache_get_modules(),true)?'Загружен':'Не загружен'):'Не удалось определить' ?></dd></dl></section>
<section class="panel"><h2>Журнал PHP (последние 32 КБ)</h2><p class="muted">Журнал может содержать чувствительные сведения. Только для администратора.</p><?php if($log!==''): ?><pre class="site-log"><?= e($log) ?></pre><?php else: ?><p>Доступный файл журнала PHP не найден. Проверьте настройки error_log и журнал Apache.</p><?php endif; ?></section><?php page_end(); ?>

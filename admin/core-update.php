<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/site/update-package.php';
require_installation();
require_admin();
$error='';$info=null;$hash='';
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
    }catch(InvalidArgumentException|JsonException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Package inspection: '.get_class($e));$error='Не удалось проверить пакет.';}
}
page_start('Обновление ядра',true);
?>
<h1>Обновление ядра CMS</h1>
<p><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a></p>
<section class="panel">
<p>Установленная версия: <?= e(CMS_VERSION) ?>; схема БД: <?= e(schema_version(database())) ?>.</p>
<p class="notice">Экспериментальный этап: доступна проверка пакета, без установки. Файлы и база данных не изменяются. ZIP должен происходить из доверенного релиза «Арзамаса».</p>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<label>ZIP-пакет <input type="file" name="package" accept=".zip,application/zip" required></label>
<label>SHA-256 (из доверенного источника, отдельно от ZIP) <input type="text" name="sha256" value="<?= e($hash) ?>" maxlength="64" pattern="[A-Fa-f0-9]{64}" required></label>
<button>Проверить пакет обновления</button>
</form>
<?php if($info!==null): ?>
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

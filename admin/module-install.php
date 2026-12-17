<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/site/module-package.php';
require_installation();require_admin();
if(!materials_ready()){redirect('admin/');}
$error='';$info=null;
if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
    verify_csrf();
    try{
        $upload=$_FILES['package']??null;
        if(!is_array($upload)||($upload['error']??null)!==UPLOAD_ERR_OK||
           !is_string($upload['tmp_name']??null)||!is_uploaded_file($upload['tmp_name'])){
            throw new InvalidArgumentException('Выберите ZIP-пакет модуля.');
        }
        $package=module_package_read($upload['tmp_name'],post_string('sha256'));
        $info=['id'=>$package['id'],'name'=>$package['name'],'version'=>$package['version']];
        if(post_string('action')==='install'){
            if(post_string('trusted')!=='1'){throw new InvalidArgumentException('Подтвердите доверие к источнику исполняемого кода.');}
            module_package_install($package,CMS_ROOT,site_settings());
            redirect('admin/modules.php?saved=1');
        }
    }catch(InvalidArgumentException|JsonException $e){$error=$e->getMessage();}
    catch(Throwable $e){error_log('Module installation: '.get_class($e));$error='Установка не завершена. Проверьте права записи и журнал PHP.';}
}
page_start('Установка модуля',true);
?>
<div class="admin-header"><h1>Установить модуль из ZIP</h1><a href="<?= e(url('admin/modules.php')) ?>">К модулям</a></div>
<section class="panel">
<p>Пакет содержит исполняемый PHP-код. Используйте только доверенный источник и отдельно опубликованную контрольную сумму. Установка не включает модуль автоматически и не заменяет существующие модули.</p>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if($info!==null&&$error===''): ?><p class="notice">Проверен модуль <?= e($info['name']) ?> (<?= e($info['id']) ?>), версия <?= e($info['version']) ?>. Для установки повторно выберите этот же архив.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<label>ZIP-пакет <input type="file" name="package" accept=".zip,application/zip" required></label>
<label>SHA-256 <input name="sha256" required maxlength="64" pattern="[A-Fa-f0-9]{64}" value="<?= e(post_string('sha256')) ?>"></label>
<label class="checkbox-label"><input type="checkbox" name="trusted" value="1"> Доверяю источнику PHP-кода</label>
<div class="form-actions"><button name="action" value="inspect">Проверить пакет</button><button name="action" value="install">Установить модуль</button></div>
</form>
</section>
<?php page_end(); ?>

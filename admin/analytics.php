<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_admin();
$error='';
try{
    if(!materials_ready()){redirect('admin/');}
    $settings=array_replace(analytics_defaults(),array_intersect_key(site_settings(),analytics_defaults()));
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        $input=[];
        foreach(analytics_defaults() as $key=>$default){$input[$key]=$_POST[$key]??$default;}
        try{analytics_save(database(),$input);redirect('admin/analytics.php?saved=1');}
        catch(InvalidArgumentException $e){$error=$e->getMessage();foreach($input as $k=>$v){if(is_string($v)){$settings[$k]=$v;}}}
    }
}catch(Throwable $error){unavailable($error);}
page_start('Веб-аналитика',true);
?>
<div class="admin-header"><h1>Веб-аналитика</h1><a href="<?= e(url('admin/site.php')) ?>">Настройки сайта</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<section class="panel">
<form method="post"><?= csrf_field() ?>
<label for="analytics_host">Домен публичного сайта</label>
<input id="analytics_host" name="analytics_host" maxlength="253" placeholder="example.org" value="<?= e($settings['analytics_host']) ?>">
<small>Без https:// и пути. Счётчики работают только на указанном домене, не на локальной или тестовой копии.</small>
<h2>Google Analytics 4</h2>
<label for="analytics_ga_id">Идентификатор потока данных</label>
<input id="analytics_ga_id" name="analytics_ga_id" maxlength="34" placeholder="G-XXXXXXXXXX" value="<?= e($settings['analytics_ga_id']) ?>">
<label class="checkbox-label"><input type="checkbox" name="analytics_ga_enabled" value="1" <?= $settings['analytics_ga_enabled']==='1'?'checked':'' ?>> Включить Google Analytics</label>
<h2>Яндекс Метрика</h2>
<label for="analytics_ym_id">Номер счётчика</label>
<input id="analytics_ym_id" name="analytics_ym_id" inputmode="numeric" maxlength="15" placeholder="12345678" value="<?= e($settings['analytics_ym_id']) ?>">
<label class="checkbox-label"><input type="checkbox" name="analytics_ym_enabled" value="1" <?= $settings['analytics_ym_enabled']==='1'?'checked':'' ?>> Включить Яндекс Метрику</label>
<p>Счётчики независимы. Отключение сохраняет идентификатор. Статистика собирается на публичных страницах; административная панель и предпросмотр исключены.</p>
<p>Перед включением проверьте требования к уведомлению посетителей и согласию на передачу данных. Вебвизор и рекламные функции по умолчанию не подключаются.</p>
<button>Сохранить</button>
</form>
</section>
<?php page_end(); ?>

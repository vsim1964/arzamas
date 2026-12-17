<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
    require_admin();
    if(!materials_ready()){redirect('admin/');}
    $registry=extension_registry();$settings=site_settings();
    $selected=is_string($_GET['module']??null)?$_GET['module']:'';
    if($selected!==''&&!isset($registry[$selected])){not_found();}
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        $id=post_string('module');$action=post_string('action');
        try{
            if(post_string('form_complete')!=='1'||!isset($registry[$id])){throw new InvalidArgumentException('Неверная или неполная форма.');}
            $state=extension_state($id,$settings);
            if($action==='enable'){extension_load($id);extension_save($id,true,$state['config']);}
            elseif($action==='disable'){extension_save($id,false,$state['config']);}
            elseif($action==='settings'){
                $callbacks=extension_load($id);
                if(!isset($callbacks['settings_save'])){throw new InvalidArgumentException('У модуля нет настроек.');}
                $config=$callbacks['settings_save']($_POST,$state['config']);
                if(!is_array($config)){throw new RuntimeException('Некорректные настройки модуля.');}
                extension_save($id,$state['enabled'],$config);
            }else{throw new InvalidArgumentException('Неизвестное действие.');}
            redirect('admin/modules.php?module='.rawurlencode($id).'&saved=1');
        }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
        catch(Throwable $error){error_log('CMS module settings: '.get_class($error));$errorMessage='Не удалось выполнить действие. Проверьте файлы модуля и журнал PHP.';}
    }
}catch(Throwable $error){unavailable($error);}
page_start('Модули',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a></p><h1>Модули</h1></div><a class="button" href="<?= e(url('admin/module-install.php')) ?>">Установить модуль из ZIP</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($errorMessage!==''): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<p>Дополнительный модуль устанавливается из доверенного ZIP-пакета в <code>site/extensions/</code> (старый каталог <code>extensions/</code> также поддерживается). Используйте только доверенные пакеты. Модуль не активируется автоматически.</p>
<?php if(!$registry): ?><section class="panel"><h2>Нет установленных модулей</h2><p>После установки файлов расширения обновите эту страницу.</p></section><?php endif; ?>
<div class="admin-grid">
<?php foreach($registry as $id=>$module): $state=extension_state($id,$settings); ?>
<section class="panel">
<h2><?= e($module['name']) ?> <small><?= e($module['version']) ?></small></h2>
<p><?= e($module['description']) ?></p>
<p><strong><?= $state['enabled']?'Включён':'Отключён' ?></strong></p>
<form method="post" action="<?= e(url('admin/modules.php?module='.$id)) ?>">
<?= csrf_field() ?><input type="hidden" name="module" value="<?= e($id) ?>"><input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button name="action" value="<?= $state['enabled']?'disable':'enable' ?>"><?= $state['enabled']?'Отключить':'Включить' ?></button><a href="<?= e(url('admin/modules.php?module='.$id)) ?>">Настройки</a></div>
</form>
</section>
<?php endforeach; ?>
</div>
<?php if($selected!==''): ?>
<section class="panel"><h2>Настройки: <?= e($registry[$selected]['name']) ?></h2>
<?php try{
    $callbacks=extension_load($selected);
    if(isset($callbacks['settings_form'],$callbacks['settings_save'])){
        $config=extension_state($selected,$settings)['config'];
        ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="module" value="<?= e($selected) ?>">
        <?php $callbacks['settings_form']($config); ?>
        <input type="hidden" name="form_complete" value="1"><button name="action" value="settings">Сохранить настройки</button></form>
        <?php
    }else{echo '<p>У этого модуля нет дополнительных настроек.</p>';}
}catch(Throwable $error){error_log('CMS extension form: '.get_class($error));echo '<p class="notice error">Не удалось открыть настройки модуля.</p>';} ?>
</section>
<?php endif; ?>
<?php page_end(); ?>

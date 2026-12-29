<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['type']??'');$type=content_type($id);if(!$type){not_found();}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();$pdo=database();$pdo->beginTransaction();
        try{
            field_structure_lock($pdo);$key=post_string('key');$entry=common_field_catalog()[$key]??null;
            if(!$entry||$entry['conflict']){throw new InvalidArgumentException('Общее поле недоступно.');}
            common_field_store($pdo,$key,$entry['definition']);
            common_field_attach_locked($pdo,$key,$entry['definition'],$id);$pdo->commit();
            redirect('admin/type-fields.php?id='.$id.'&saved=1');
        }catch(InvalidArgumentException $e){if($pdo->inTransaction()){$pdo->rollBack();}$error=$e->getMessage();}
        catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
    }
    $catalog=common_field_catalog();
}catch(Throwable $e){unavailable($e);}
page_start('Подключить общее поле',true);
?>
<p><a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Поля: <?= e($type['label']) ?></a></p>
<section class="panel"><h1>Общие поля для типа «<?= e($type['label']) ?>»</h1>
<p>Выберите общее поле. Оно появится в редакторе. При повторном подключении прежние значения и ID сохранятся.</p>
<p><a class="button secondary" href="<?= e(url('admin/common-field.php')) ?>">Создать общее поле</a></p>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if(!$catalog): ?><p>Общие поля ещё не созданы. Можно преобразовать существующее поле в общее через реестр полей.</p><?php endif; ?>
<?php foreach($catalog as $key=>$entry):$f=$entry['attachments'][$id]??null; ?>
<div class="form-actions"><strong><?= e($entry['definition']['label']) ?></strong> <code><?= e($entry['definition']['machine_name']) ?></code>
<?php if($f&&$f['attached']): ?><span>Подключено</span><a href="<?= e(url('admin/common-field.php?key='.$key)) ?>">Настроить или отключить</a><?php elseif(!$entry['conflict']): ?>
<form method="post"><?= csrf_field() ?><button name="key" value="<?= e($key) ?>"><?= $f?'Подключить снова':'Подключить' ?></button></form><?php else: ?><span>Конфликт определений</span><?php endif; ?></div>
<?php endforeach; ?></section><?php page_end(); ?>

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
            field_structure_lock($pdo);
            if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            $key=post_string('key');$selected=$key!==''?[$key]:($_POST['common_fields']??[]);
            if(!common_fields_attach_selected_locked($pdo,$id,$selected)){throw new InvalidArgumentException('Отметьте хотя бы одно поле.');}
            $pdo->commit();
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
<form method="post"><?= csrf_field() ?>
<div class="table-wrap"><table><thead><tr><th>Выбрать</th><th>Поле</th><th>Вид</th><th>Действия</th></tr></thead><tbody>
<?php foreach($catalog as $key=>$entry):$f=$entry['attachments'][$id]??null;$d=$entry['definition']; ?>
<tr><td><?php if(!$entry['conflict']&&(!$f||!$f['attached'])): ?><input type="checkbox" name="common_fields[]" value="<?= e($key) ?>" aria-label="<?= e($d['label']) ?>"><?php endif; ?></td>
<td><strong><?= e($d['label']) ?></strong> <code><?= e($d['machine_name']) ?></code></td><td><?= e(field_types()[$d['field_type']]??$d['field_type']) ?></td><td>
<?php if($entry['conflict']): ?><span>Конфликт определений</span>
<?php elseif($f&&$f['attached']): ?><span>Подключено</span> · <a href="<?= e(url('admin/common-field.php?key='.$key.'#attachments')) ?>">Настроить или отключить</a>
<?php else: ?><button name="key" class="secondary" value="<?= e($key) ?>"><?= $f?'Подключить снова':'Подключить' ?></button><?php endif; ?>
</td></tr><?php endforeach; ?></tbody></table></div>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button>Подключить выбранные</button><a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Назад к полям типа</a></div></form></section><?php page_end(); ?>

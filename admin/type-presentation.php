<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';
try{
    require_permission('manage_types');
    if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}
    $back='admin/type-presentation.php?id='.$id;
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        try{
            if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            $pdo=database();$pdo->beginTransaction();
            try{
                field_structure_lock($pdo);
                if(!content_type($id)){throw new InvalidArgumentException('Тип материала удалён.');}
                if(post_string('action')==='metadata'){
                    type_metadata_save($pdo,$id,post_string('show_type')==='1',post_string('show_date')==='1');
                }elseif(post_string('action')==='field'){
                    $fieldId=material_id(post_string('field_id'));
                    $position=post_string('display_position');
                    $weight=filter_var(post_string('weight'),FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
                    if(!content_field($id,$fieldId)||!isset(field_display_positions()[$position])||$weight===false){
                        throw new InvalidArgumentException('Проверьте поле, место отображения и порядок.');
                    }
                    $pdo->prepare('UPDATE cms_content_fields SET public_flag=?,weight=? WHERE id=? AND type_id=?')->execute([post_string('public_flag')==='1'?1:0,$weight,$fieldId,$id]);
                    field_display_save($pdo,$fieldId,$position);
                }else{throw new InvalidArgumentException('Неизвестная операция.');}
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            redirect($back.'&saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $settings=site_settings();$fields=content_fields($id);$display=type_metadata_options($settings,$id);
}catch(Throwable $e){unavailable($e);}
page_start('Настройка группового вывода полей',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Настройка группового вывода полей: <?= e($type['label']) ?></h1></div></div>
<?php render_type_navigation($id,'presentation'); ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<p>Здесь задаются общие правила вывода полей материалов этого типа: видимость, место и порядок. Поле, скрытое на сайте, недоступно и для отдельных блоков и массивов. Размещение и оформление отдельного блока задаются в компоновке страницы.</p>
<section class="panel"><h2>Стандартные поля</h2>
<form method="post"><?= csrf_field() ?>
<label class="checkbox-label"><input type="checkbox" name="show_type" value="1"<?= $display['show_type']?' checked':'' ?>> Показывать название типа под заголовком</label>
<label class="checkbox-label"><input type="checkbox" name="show_date" value="1"<?= $display['show_date']?' checked':'' ?>> Показывать дату материала под заголовком</label>
<input type="hidden" name="form_complete" value="1"><button name="action" value="metadata">Сохранить</button></form>
<p>Заголовок, текст, изображения и другие стандартные поля выводятся штатным шаблоном или блоками. <?php if(is_superadmin(current_user())): ?><a href="<?= e(url(layout_target_url('material','type',$id))) ?>">Настроить компоновку страницы</a>.<?php endif; ?></p></section>
<section class="panel"><h2>Дополнительные поля</h2>
<p>Изменения вступают в силу сразу. Порядок действует внутри позиции и также используется в редакторе. Режим «Штатный вывод или блоки» сохраняет прежний способ вывода. В компоновке группа отображаемых полей может выводить такие поля. Явная автоматическая позиция исключает повторный вывод через обычные блоки. Для отдельных ручных блоков без автоматической позиции исключайте поле из группы, если оно повторяется. Настройки общих полей здесь относятся только к этому типу.</p>
<?php if(!$fields): ?><p>Дополнительных полей пока нет. <a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Добавить новое поле</a>.</p><?php else: ?>
<div class="table-wrap"><table><thead><tr><th>Поле</th><th>На сайте</th><th>Автоматическое отображение</th><th>Порядок</th><th>Действие</th></tr></thead><tbody>
<?php foreach($fields as $field): $fid=(int)$field['id'];$form='field-display-'.$fid; ?>
<tr><td><?= e($field['label']) ?> <small><?= e($field['machine_name']) ?></small></td>
<td><input type="checkbox" form="<?= e($form) ?>" name="public_flag" value="1" aria-label="<?= e('Показывать: '.$field['label']) ?>"<?= $field['public_flag']?' checked':'' ?>></td>
<td><select form="<?= e($form) ?>" name="display_position" aria-label="<?= e('Место: '.$field['label']) ?>"><?php foreach(field_display_positions() as $key=>$label): ?><option value="<?= e($key) ?>"<?= field_display_position($settings,$fid)===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></td>
<td><input form="<?= e($form) ?>" type="number" name="weight" min="-10000" max="10000" required value="<?= e($field['weight']) ?>" aria-label="<?= e('Порядок: '.$field['label']) ?>"></td>
<td><form method="post" id="<?= e($form) ?>"><?= csrf_field() ?><input type="hidden" name="field_id" value="<?= e($fid) ?>"><input type="hidden" name="form_complete" value="1"><button name="action" value="field">Сохранить</button></form></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<?php page_end(); ?>

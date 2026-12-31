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
                if(post_string('action')==='group'){
                    $legacy=$pdo->prepare('SELECT 1 FROM cms_material_sidebar s JOIN cms_material_type_map m ON m.material_id=s.material_id WHERE m.type_id=? LIMIT 1');
                    $legacy->execute([$id]);
                    $standard=type_group_standard_form_selection(site_settings(),$id,$_POST['standard']??[],(bool)$legacy->fetchColumn());
                    $selection=type_group_selection(content_fields($id),$_POST['group_fields']??[],post_string('group_revision'));
                    type_group_standard_save($pdo,$id,$standard);
                    foreach($selection as $fieldId=>$included){field_group_save($pdo,$fieldId,$included);}
                }elseif(post_string('action')==='metadata'){
                    $chosen=type_group_standard_config(site_settings(),$id);
                    if($chosen===null){type_metadata_save($pdo,$id,post_string('show_type')==='1',post_string('show_date')==='1');}
                    else{
                        $chosen=array_values(array_diff($chosen,['type_label','material_date']));
                        if(post_string('show_type')==='1'){$chosen[]='type_label';}
                        if(post_string('show_date')==='1'){$chosen[]='material_date';}
                        type_group_standard_save($pdo,$id,$chosen);
                    }
                }elseif(post_string('action')==='field'){
                    $fieldId=material_id(post_string('field_id'));
                    $position=post_string('display_position');
                    $weight=filter_var(post_string('weight'),FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
                    if(!($oldField=content_field($id,$fieldId))||!isset(layout_field_position_options()[$position])||$weight===false){
                        throw new InvalidArgumentException('Проверьте поле, место отображения и порядок.');
                    }
                    $pdo->prepare('UPDATE cms_content_fields SET public_flag=?,weight=? WHERE id=? AND type_id=?')->execute([post_string('public_flag')==='1'?1:0,$weight,$fieldId,$id]);
                    layout_field_type_position_save($pdo,$oldField,$position,$weight);
                }else{throw new InvalidArgumentException('Неизвестная операция.');}
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            redirect($back.'&saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $settings=site_settings();$fields=content_fields($id);$display=type_group_standard_options($settings,$id);
    $publicIds=type_group_public_ids($fields);sort($publicIds);
    $revision=hash('sha256',json_encode($publicIds,JSON_THROW_ON_ERROR));
}catch(Throwable $e){unavailable($e);}
page_start('Настройка группового вывода полей',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><h1>Настройка группового вывода полей: <?= e($type['label']) ?></h1></div></div>
<?php render_type_navigation($id,'presentation'); ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<p>Выберите поля для обычного группового вывода. Исключённое из группы публичное поле можно по-прежнему вывести самостоятельным блоком или в массиве данных. Флажок «На сайте» — отдельное разрешение публичного доступа к полю. Чтобы скрыть поле при создании и редактировании материала, перейдите в <a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Поля</a>.</p>
<form id="type-group-form" method="post"><?= csrf_field() ?><input type="hidden" name="group_revision" value="<?= e($revision) ?>"></form>
<section class="panel" data-field-group="standard"><h2>Стандартные поля</h2>
<p>Во встроенной компоновке действует выбранный состав. В настроенной компоновке отдельные блоки остаются самостоятельными; общая группа без собственного состава может дополнять их выбранными полями.</p>
<div class="form-actions"><button type="button" class="secondary" data-group-choice="all">Выбрать все</button><button type="button" class="secondary" data-group-choice="none">Снять все</button></div>
<div class="table-wrap"><table><thead><tr><th>Поле</th><th>В группе</th></tr></thead><tbody>
<?php foreach(standard_field_registry() as $field):$key=substr($field['key'],2); ?>
<tr><td><?= e($field['label']) ?></td><td><input type="checkbox" form="type-group-form" name="standard[]" value="<?= e($key) ?>" aria-label="<?= e('В группе: '.$field['label']) ?>"<?= $display[$key]?' checked':'' ?>></td></tr>
<?php endforeach; ?>
<tr><td>Название типа материала</td><td><input type="checkbox" form="type-group-form" name="standard[]" value="type_label" aria-label="В группе: название типа материала"<?= $display['type_label']?' checked':'' ?>></td></tr>
</tbody></table></div>
</section>
<section class="panel" data-field-group="additional"><h2>Подключённые общие поля и поля этого типа</h2>
<p>Публичные поля можно включать и исключать из группы. Поля с запрещённым публичным выводом недоступны читателю. Порядок и место сохраняются отдельной кнопкой в строке; состав группы — общей кнопкой ниже. Самостоятельный блок в действующей компоновке имеет приоритет: его поле не повторяется автоматически или в групповых блоках, в том числе с собственным составом. Сохранённые настройки группы не меняются.</p>
<?php if(!$fields): ?><p>Подключённых общих полей и полей этого типа пока нет. <a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Добавить новое поле</a>.</p><?php else: ?>
<div class="form-actions"><button type="button" class="secondary" data-group-choice="all">Выбрать все публичные</button><button type="button" class="secondary" data-group-choice="none">Снять все</button></div>
<div class="table-wrap"><table><thead><tr><th>Поле</th><th>В группе</th><th>На сайте</th><th>Место отображения</th><th>Порядок</th><th>Действие</th></tr></thead><tbody>
<?php foreach($fields as $field): $fid=(int)$field['id'];$form='field-display-'.$fid; ?>
<tr><td><?= e($field['label']) ?> <small><?= e($field['machine_name']) ?></small></td>
<td><input type="checkbox" form="type-group-form" name="group_fields[]" value="<?= e($fid) ?>" aria-label="<?= e('В группе: '.$field['label']) ?>"<?= $field['public_flag']&&field_group_included($settings,$fid)?' checked':'' ?><?= !$field['public_flag']?' disabled':'' ?>></td>
<td><input type="checkbox" form="<?= e($form) ?>" name="public_flag" value="1" aria-label="<?= e('Публичное поле: '.$field['label']) ?>"<?= $field['public_flag']?' checked':'' ?>></td>
<td><select form="<?= e($form) ?>" name="display_position" aria-label="<?= e('Место: '.$field['label']) ?>"><?php foreach(layout_field_position_options() as $key=>$label): ?><option value="<?= e($key) ?>"<?= layout_field_type_position($settings,$field)===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></td>
<td><input form="<?= e($form) ?>" type="number" name="weight" min="-10000" max="10000" required value="<?= e($field['weight']) ?>" aria-label="<?= e('Порядок: '.$field['label']) ?>"></td>
<td><form method="post" id="<?= e($form) ?>"><?= csrf_field() ?><input type="hidden" name="field_id" value="<?= e($fid) ?>"><input type="hidden" name="form_complete" value="1"><button name="action" value="field">Сохранить строку</button></form></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<input type="hidden" form="type-group-form" name="form_complete" value="1">
<div class="form-actions"><button form="type-group-form" name="action" value="group">Сохранить состав группы</button></div>
<script src="<?= e(url('assets/js/type-presentation.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

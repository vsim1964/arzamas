<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    $key=is_string($_GET['key']??null)?$_GET['key']:'';
    $source=material_id($_GET['source']??'');$catalog=common_field_catalog();
    $entry=$key!==''?($catalog[$key]??null):null;
    if($key!==''&&!$entry){not_found();}
    $types=content_types();$typeIds=array_map('intval',array_column($types,'id'));sort($typeIds);
    $revision=hash('sha256',json_encode($typeIds,JSON_THROW_ON_ERROR));
    $vocabs=vocabularies();$kinds=field_types();
    $data=$entry['definition']??['machine_name'=>'','label'=>'','field_type'=>'text','options'=>[],'help_text'=>'','target_type'=>null,'multiple'=>false,'required'=>false,'public'=>true,'weight'=>10,'display_position'=>'after','group_included'=>true,'auto_attach'=>false];
    $kindChoices=$entry?field_structure_kind_choices($data['field_type']):$kinds;
    $selected=[];foreach($entry['attachments']??[] as $tid=>$f){if($f['attached']){$selected[]=$tid;}}
    $sourceField=null;
    if($source&&!$entry){
        $q=database()->prepare('SELECT f.*,t.label AS type_label FROM cms_content_fields f JOIN cms_content_types t ON t.id=f.type_id WHERE f.id=?');$q->execute([$source]);$sourceField=$q->fetch();if(!$sourceField){not_found();}
        $existing=field_shared_key(site_settings(),$source);if($existing!==''){redirect('admin/common-field.php?key='.$existing);}
    }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            $action=post_string('action');
            if($action==='delete'&&$entry&&post_string('confirm_delete')==='1'){common_field_delete(database(),$key);redirect('admin/fields.php?type=common&saved=1');}
            if($action==='promote'&&$sourceField){
                $key=common_field_promote(database(),$source);
                redirect('admin/common-field.php?key='.$key.'&saved=1');
            }
            if($action!=='save'||$sourceField||post_string('form_complete')!=='1'||!hash_equals($revision,post_string('revision'))){throw new InvalidArgumentException('Форма неполна или список типов изменился. Откройте её снова.');}
            $raw=$_POST['types']??[];if(!is_array($raw)||!array_is_list($raw)){throw new InvalidArgumentException('Некорректный выбор типов.');}
            $selected=[];foreach($raw as $v){$tid=material_id($v);if(!$tid||!in_array($tid,$typeIds,true)){throw new InvalidArgumentException('Некорректный тип материала.');}$selected[$tid]=$tid;}$selected=array_values($selected);
            if($entry&&post_string('original_kind')!==$entry['definition']['field_type']){throw new InvalidArgumentException('Вид общего поля изменился. Откройте форму заново.');}
            $data['label']=trim(post_string('label'));$data['help_text']=trim(post_string('help_text'));
            $data['public']=post_string('public')==='1';$data['required']=post_string('required')==='1';
            $data['auto_attach']=post_string('auto_attach')==='1';$data['group_included']=post_string('group_included')==='1';
            $data['display_position']=post_string('display_position');
            $weight=filter_var(post_string('weight'),FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
            if($weight===false){throw new InvalidArgumentException('Проверьте порядок поля.');}$data['weight']=$weight;
            if($entry&&count($kindChoices)>1){$data['field_type']=post_string('field_type');if(!isset($kindChoices[$data['field_type']])){throw new InvalidArgumentException('Этот вид поля недоступен.');}}
            if(!$entry){
                $data['machine_name']=trim(post_string('machine_name'));$data['field_type']=post_string('field_type');
                $data['options']=match($data['field_type']){'select'=>parse_field_options(post_string('options')),'term_reference'=>[post_string('term_vocabulary')],default=>[]};
                $data['target_type']=$data['field_type']==='entity_reference'?post_string('target_type'):null;
                $data['multiple']=$data['field_type']==='entity_reference'&&post_string('multiple')==='1';
            }
            $key=common_field_save(database(),$key,$data,$selected,$typeIds,$entry?post_string('original_kind'):null);
            redirect('admin/common-field.php?key='.$key.'&saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
        catch(PDOException $e){if(($e->errorInfo[1]??null)==1062){$error='Конфликт системного имени. Изменения не сохранены.';}else{throw $e;}}
    }
}catch(Throwable $e){unavailable($e);}
page_start('Общее поле',true);
?>
<p><a href="<?= e(url('admin/fields.php?type=common')) ?>">Общие поля</a></p>
<section class="panel">
<h1><?= $sourceField?'Преобразовать поле в общее':($entry?'Общее поле: '.e($data['label']):'Создать общее поле') ?></h1>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if($sourceField): ?><p>Поле «<?= e($sourceField['label']) ?>» типа «<?= e($sourceField['type_label']) ?>» станет общим. Его значения, системное имя, ID, блоки, массивы данных и настройки типа сохранятся. Другие поля с таким же именем не объединяются автоматически.</p>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button name="action" value="promote">Сделать общим</button><a href="<?= e(url('admin/fields.php')) ?>">Отмена</a></div></form>
<?php elseif($entry&&$entry['conflict']): ?><p class="notice error">Копии прежнего общего поля имеют несовместимые определения. Автоматическое изменение запрещено, чтобы не повредить данные.</p>
<?php else: ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="revision" value="<?= e($revision) ?>">
<h2>Единое определение</h2>
<?php if($entry): ?><input type="hidden" name="original_kind" value="<?= e($entry['definition']['field_type']) ?>"><?php endif; ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required pattern="[a-z][a-z0-9_]{0,63}" maxlength="64" value="<?= e($data['machine_name']) ?>" <?= $entry?'readonly':'' ?>>
<label for="field_type">Вид поля</label><select id="field_type" name="field_type" <?= $entry&&count($kindChoices)===1?'disabled':'' ?>><?php foreach($kindChoices as $kind=>$label): ?><option value="<?= e($kind) ?>" <?= $data['field_type']===$kind?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<?php if(!$entry||$data['field_type']==='select'): ?><label for="options">Варианты списка (один на строку)</label><textarea id="options" name="options" rows="4" <?= $entry?'readonly':'' ?>><?= e(implode("\n",$data['options'])) ?></textarea><?php endif; ?>
<?php if(!$entry||$data['field_type']==='entity_reference'): ?><fieldset data-reference-settings <?= $data['field_type']!=='entity_reference'?'hidden':'' ?>><legend>Настройки связи</legend>
<label for="target_type">Тип связанного материала</label><select id="target_type" name="target_type" <?= $entry?'disabled':'' ?>><option value="">— Выберите тип —</option><?php foreach($types as $t): ?><option value="<?= e($t['machine_name']) ?>" <?= $data['target_type']===$t['machine_name']?'selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select>
<label class="checkbox-label"><input type="checkbox" name="multiple" value="1" <?= $data['multiple']?'checked':'' ?> <?= $entry?'disabled':'' ?>> Несколько ссылок</label></fieldset><?php endif; ?>
<?php if(!$entry||$data['field_type']==='term_reference'): ?><fieldset data-term-reference-settings <?= $data['field_type']!=='term_reference'?'hidden':'' ?>><legend>Словарь</legend><label for="term_vocabulary">Источник терминов</label><select id="term_vocabulary" name="term_vocabulary" <?= $entry?'disabled':'' ?>><option value="">— Выберите —</option><?php foreach($vocabs as $v): ?><option value="<?= e($v['machine_name']) ?>" <?= ($data['options'][0]??'')===$v['machine_name']?'selected':'' ?>><?= e($v['label']) ?></option><?php endforeach; ?></select></fieldset><?php endif; ?>
<label for="help_text">Подсказка</label><textarea id="help_text" name="help_text" rows="3"><?= e($data['help_text']) ?></textarea>
<p class="muted">Название и подсказка меняются во всех подключениях. Совместимое изменение вида проверяется по значениям всех типов, включая отключённые подключения, и сохраняется одновременно. Системное имя, словарь и настройки связи неизменны.</p>
<h2>Настройки новых подключений</h2>
<label class="checkbox-label"><input type="checkbox" name="public" value="1" <?= $data['public']?'checked':'' ?>> Показывать читателям по умолчанию</label>
<label class="checkbox-label"><input type="checkbox" name="required" value="1" <?= $data['required']?'checked':'' ?>> Обязательное по умолчанию для пустого типа</label>
<label class="checkbox-label"><input type="checkbox" name="group_included" value="1" <?= $data['group_included']?'checked':'' ?>> Включать в групповой вывод</label>
<label for="display_position">Автоматическое отображение</label><select id="display_position" name="display_position"><?php foreach(field_display_positions() as $p=>$label): ?><option value="<?= e($p) ?>" <?= $data['display_position']===$p?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<label for="weight">Порядок поля</label><input type="number" id="weight" name="weight" min="-10000" max="10000" required value="<?= e($data['weight']) ?>">
<p class="muted">Настройки уже подключённых типов можно изменить в их разделе «Поля». Для типа с материалами новое поле подключается необязательным.</p>
<h2 id="attachments">Подключение к типам материалов</h2>
<p>Отметьте типы, в которых поле должно использоваться. Снятие отметки скрывает поле из редактора и публичного вывода; значения и ID остаются. При повторном подключении значения возвращаются. При повторном подключении обязательность снимается, если существуют материалы без значения.</p>
<div class="table-wrap"><table><thead><tr><th>Подключить</th><th>Тип материала</th><th>Состояние</th><th>Настройки</th></tr></thead><tbody>
<?php foreach($types as $t):$tid=(int)$t['id'];$f=$entry['attachments'][$tid]??null; ?>
<tr><td><input type="checkbox" name="types[]" value="<?= e($tid) ?>" aria-label="<?= e($t['label']) ?>" <?= in_array($tid,$selected,true)?'checked':'' ?>></td><td><?= e($t['label']) ?></td><td><?= !$f?'Не подключено':($f['attached']?'Подключено':'Отключено, значения сохранены') ?></td><td><?php if($f&&$f['attached']): ?><a href="<?= e(url('admin/field-edit.php?type='.$tid.'&id='.$f['id'])) ?>">Настроить для типа</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<label class="checkbox-label"><input type="checkbox" name="auto_attach" value="1" <?= $data['auto_attach']?'checked':'' ?>> Подключать к новым типам, создаваемым вручную</label>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button name="action" value="save">Сохранить общее поле</button><a href="<?= e(url('admin/fields.php?type=common')) ?>">Отмена</a></div>
</form>
<?php if($entry&&is_superadmin(current_user())): ?><p><a class="button secondary" href="<?= e(url('admin/field-clear.php?key='.$key)) ?>">Очистить все значения поля</a></p><?php endif; ?>
<?php if($entry): $attached=array_filter($entry['attachments'],static fn($f)=>$f['attached']); ?><section id="delete-field"><h2>Удалить общее поле</h2>
<?php if($attached): ?><p>Сначала <a href="#attachments">снимите отметки со всех подключённых типов</a> и сохраните общее поле. Отключение не удаляет значения.</p>
<?php else: ?><form method="post"><?= csrf_field() ?><p>Удаление возможно только без сохранённых значений и зависимостей.</p><label class="checkbox-label"><input type="checkbox" name="confirm_delete" value="1" required> Подтверждаю удаление общего поля</label><button class="danger" name="action" value="delete">Удалить общее поле</button></form><?php endif; ?></section><?php endif; ?>
<?php endif; ?></section><script src="<?= e(url('assets/js/references.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

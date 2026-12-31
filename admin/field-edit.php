<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $typeId=material_id($_GET['type']??'');$type=content_type($typeId);if(!$type){not_found();}
 $id=material_id($_GET['id']??'');$field=$id?content_field($typeId,$id):null;if(isset($_GET['id'])&&!$field){not_found();}
 $back=($_GET['return']??'')==='fields'?'admin/fields.php':'admin/type-fields.php?id='.$typeId;
 $kinds=field_types();
 $sharedKey=$id?field_shared_key(site_settings(),$id):'';
 $kindChoices=$field?($sharedKey!==''?[$field['field_type']=>$kinds[$field['field_type']]]:field_structure_kind_choices($field['field_type'])):$kinds;
 $nextWeight=0;foreach(content_fields($typeId) as $existing){$nextWeight=max($nextWeight,(int)$existing['weight']);}
 $nextWeight=min(10000,$nextWeight+10);
 $data=$field??['machine_name'=>'','label'=>'','field_type'=>'text','required_flag'=>0,'public_flag'=>1,'weight'=>$nextWeight,'options_json'=>'[]','help_text'=>''];
 $position=$id?layout_field_type_position(site_settings(),$field):'after';
 $optionsText=implode("\n",field_options($data));
 $types=content_types();$vocabs=vocabularies();$termVocab=$field&&$field['field_type']==='term_reference'?(field_options($field)[0]??''):'';
 $reference=$field&&$field['field_type']==='entity_reference'?reference_settings($id):null;
 $targetId=(int)($reference['target_type_id']??0);$multiple=(bool)($reference['multiple_flag']??false);
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $data=['machine_name'=>$field['machine_name']??trim(post_string('machine_name')),'label'=>trim(post_string('label')),'field_type'=>$field&&count($kindChoices)===1?$field['field_type']:post_string('field_type'),'required_flag'=>post_string('required_flag')==='1'?1:0,'public_flag'=>post_string('public_flag')==='1'?1:0,'weight'=>post_string('weight'),'options_json'=>$field['options_json']??'[]','help_text'=>trim(post_string('help_text'))];
  if(!$field){$termVocab=post_string('term_vocabulary');$targetId=material_id(post_string('target_type'));$multiple=post_string('multiple_flag')==='1';}
  $optionsText=$field?implode("\n",field_options($field)):post_string('options');
  $position=isset($_POST['display_position'])?post_string('display_position'):$position;
  try{
   if($field&&post_string('original_kind')!==$field['field_type']){throw new InvalidArgumentException('Вид поля изменился. Откройте форму заново.');}
   if(!isset(layout_field_position_options()[$position])){throw new InvalidArgumentException('Выберите допустимое место отображения поля.');}
   if(!valid_machine_name($data['machine_name'])||!valid_label($data['label'])||!isset($kindChoices[$data['field_type']])||filter_var($data['weight'],FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]])===false||strlen($data['help_text'])>10000||preg_match('//u',$data['help_text'])!==1){throw new InvalidArgumentException('Проверьте имя, вид поля, порядок и подсказку.');}
   if(!$field&&$data['field_type']==='select'){$data['options_json']=json_encode(parse_field_options($optionsText),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);}
   $pdo=database();$pdo->beginTransaction();
   try{
    field_structure_lock($pdo);
    if(!$field&&$data['field_type']==='term_reference'){$data['options_json']=json_encode([$termVocab],JSON_THROW_ON_ERROR);if(!field_term_vocabulary($data)){throw new InvalidArgumentException('Выберите словарь.');}}
    if($id){
     $locked=content_field($typeId,$id);
     if(!$locked||$locked['field_type']!==$field['field_type']||$locked['options_json']!==$field['options_json']){throw new InvalidArgumentException('Структура поля изменилась. Откройте форму заново.');}
     if(field_shared_key(site_settings(),$id)!==$sharedKey){throw new InvalidArgumentException('Принадлежность поля изменилась. Откройте форму заново.');}
     field_structure_validate_kind_change($pdo,$locked['field_type'],$data['field_type'],[$id]);
     if($data['required_flag']&&!$locked['required_flag']&&field_structure_missing($pdo,$locked)>0){throw new InvalidArgumentException('Есть материалы без значения этого поля. Сначала заполните их.');}
     $pdo->prepare('UPDATE cms_content_fields SET label=?,field_type=?,required_flag=?,public_flag=?,weight=?,help_text=? WHERE id=? AND type_id=?')->execute([$data['label'],$data['field_type'],$data['required_flag'],$data['public_flag'],$data['weight'],$data['help_text'],$id,$typeId]);
     if($data['required_flag']){field_editor_save($pdo,$id,true);}
     field_shared_update($pdo,$id,$data['label'],$data['help_text']);
     $newId=$id;
    }else{
     if($data['field_type']==='entity_reference'&&!content_type($targetId)){throw new InvalidArgumentException('Выберите допустимый тип связанных материалов.');}
     $pdo->prepare('INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,public_flag,weight,options_json,help_text) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$typeId,$data['machine_name'],$data['label'],$data['field_type'],$data['required_flag'],$data['public_flag'],$data['weight'],$data['options_json'],$data['help_text']]);
     $newId=(int)$pdo->lastInsertId();
     if($data['field_type']==='entity_reference'){$pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,?)')->execute([$newId,$targetId,(int)$multiple]);}
    }
    if($id){layout_field_type_position_save($pdo,$field,$position,(int)$data['weight']);}
    else{
     field_display_save($pdo,$newId,isset(field_display_positions()[$position])?$position:'legacy');
     if(!isset(field_display_positions()[$position])){layout_field_type_position_save($pdo,['id'=>$newId,'type_id'=>$typeId,'weight'=>(int)$data['weight']],$position);}
    }
    $pdo->commit();
   }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
   redirect($back.(str_contains($back,'?')?'&':'?').'saved=1');
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
  catch(PDOException $error){if(($error->errorInfo[1]??null)==1062){$errorMessage='Поле с таким системным именем уже существует.';}else{throw $error;}}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Настройка поля',true);
?>
<p><a href="<?= e(url($back)) ?>"><?= ($_GET['return']??'')==='fields'?'Все поля':e($type['label']).' — поля' ?></a></p><section class="panel narrow"><h1><?= $id?'Редактирование поля':'Добавление нового поля' ?></h1>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<?php if($field): ?><input type="hidden" name="original_kind" value="<?= e($field['field_type']) ?>"><?php endif; ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required maxlength="64" pattern="[a-z][a-z0-9_]{0,63}" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>>
<label for="field_type">Вид поля</label><select id="field_type" name="field_type" <?= $id&&count($kindChoices)===1?'disabled':'' ?>><?php foreach($kindChoices as $key=>$label): ?><option value="<?= e($key) ?>" <?= $data['field_type']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<?php if($id&&!$sharedKey&&count($kindChoices)>1): ?><small>Можно изменить вид без удаления поля. Все сохранённые значения и условия массивов проверяются; несовместимые изменения отклоняются.</small><?php endif; ?>
<?php if(!$id||$data['field_type']==='select'): ?><label for="options">Варианты списка (только для вида «Список значений»)</label><textarea id="options" name="options" rows="4" <?= $id?'readonly':'' ?>><?= e($optionsText) ?></textarea><small>Один вариант на строку. Системное имя и варианты списка после создания не меняются.</small><?php endif; ?>
<?php if(!$id||$data['field_type']==='entity_reference'): ?><fieldset data-reference-settings <?= $data['field_type']!=='entity_reference'?'hidden':'' ?>><legend>Настройки связи</legend>
<label for="target_type">Тип связанного материала</label><select id="target_type" name="target_type" <?= $id?'disabled':'' ?>><option value="">— Выберите тип —</option><?php foreach($types as $target): ?><option value="<?= e($target['id']) ?>" <?= $targetId===(int)$target['id']?'selected':'' ?>><?= e($target['label']) ?></option><?php endforeach; ?></select>
<label class="checkbox-label"><input type="checkbox" name="multiple_flag" value="1" <?= $multiple?'checked':'' ?> <?= $id?'disabled':'' ?>> Разрешить несколько связанных материалов</label><small>Тип назначения и множественность после создания не меняются.</small></fieldset><?php endif; ?>
<?php if(!$id||$data['field_type']==='term_reference'): ?><fieldset data-term-reference-settings <?= $data['field_type']!=='term_reference'?'hidden':'' ?>><legend>Источник значений</legend>
<label for="term_vocabulary">Словарь</label><select id="term_vocabulary" name="term_vocabulary" <?= $id?'disabled':'' ?>><option value="">— Выберите словарь —</option><?php foreach($vocabs as $v): ?><option value="<?= e($v['machine_name']) ?>" <?= $termVocab===$v['machine_name']?'selected':'' ?>><?= e($v['label']) ?></option><?php endforeach; ?></select><small>Один термин из словаря. Сам словарь отдельно подключать к типу не нужно. <a href="<?= e(url('admin/taxonomy.php')) ?>">Управление словарями</a>.</small></fieldset><?php endif; ?>
<?php if($id&&field_shared_key(site_settings(),$id)): ?><p class="notice">Общее поле: название и подсказка изменятся во всех подключённых типах. Вид меняется в едином определении общего поля. Обязательность, видимость и место вывода настраиваются отдельно. <a href="<?= e(url('admin/common-field.php?key='.field_shared_key(site_settings(),$id))) ?>">Настроить общее поле и подключения</a>.</p><?php endif; ?>
<label class="checkbox-label"><input type="checkbox" name="required_flag" value="1" <?= $data['required_flag']?'checked':'' ?>> Обязательное поле</label>
<label class="checkbox-label"><input type="checkbox" name="public_flag" value="1" <?= $data['public_flag']?'checked':'' ?>> Показывать на публичной странице</label>
<label for="display_position">Место отображения на странице и в компоновке</label><select id="display_position" name="display_position"><?php foreach(layout_field_position_options() as $key=>$label): ?><option value="<?= e($key) ?>" <?= $position===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<small>Поле автоматически появляется в редакторе материалов типа «<?= e($type['label']) ?>». Выбранное место выводит заполненное публичное поле автоматически, без создания блока. При выборе «Как раньше» сохраняется обычный вывод шаблона или ручных блоков. Изменение сразу отражается в компоновке типа. «Не размещено» сохраняет все значения поля, но скрывает его на сайте.</small>
<label for="weight">Порядок (меньшее число — выше)</label><input id="weight" name="weight" type="number" min="-10000" max="10000" required value="<?= e($data['weight']) ?>"><small>Для нового поля автоматически предлагается следующий номер с шагом 10. Можно изменить.</small>
<label for="help_text">Подсказка при заполнении</label><textarea id="help_text" name="help_text" rows="3"><?= e($data['help_text']) ?></textarea>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form><?php if($id&&!$sharedKey): ?><p><a class="button danger" href="<?= e(url('admin/field-delete.php?type='.$typeId.'&id='.$id.(($_GET['return']??'')==='fields'?'&return=fields':''))) ?>">Удалить поле</a></p><?php elseif($sharedKey): ?><p><a class="button secondary" href="<?= e(url('admin/common-field.php?key='.$sharedKey.'#attachments')) ?>">Отключить общее поле от типа</a> · <a href="<?= e(url('admin/common-field.php?key='.$sharedKey.'#delete-field')) ?>">Удаление общего поля</a></p><?php endif; ?><?php if($id&&is_superadmin(current_user())): ?><p><a class="button secondary" href="<?= e(url('admin/field-clear.php?type='.$typeId.'&id='.$id)) ?>">Очистить все значения поля в этом типе</a></p><?php endif; ?></section><script src="<?= e(url('assets/js/references.js')) ?>" defer></script><?php page_end(); ?>

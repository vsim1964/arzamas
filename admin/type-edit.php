<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try {
    require_permission('manage_types');
    if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');
    $type=$id?content_type($id):null;
    if(isset($_GET['id'])&&!$type){not_found();}
    $taxonomyVisible=type_taxonomy_editor_visible(site_settings(),$id);
    $commonCatalog=$id?[]:common_field_catalog();
    $selectedCommon=[];foreach($commonCatalog as $key=>$entry){if(!$entry['conflict']&&!empty($entry['definition']['auto_attach'])){$selectedCommon[]=$key;}}
    $data=$type??['machine_name'=>'','label'=>'','description'=>''];
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        if(!$id){$selectedCommon=is_array($_POST['common_fields']??null)?$_POST['common_fields']:[];}
        $data=['machine_name'=>$type['machine_name']??trim(post_string('machine_name')),'label'=>trim(post_string('label')),'description'=>trim(post_string('description'))];
        $mode=post_string('taxonomy_editor');
        if(in_array($mode,['0','1'],true)){$taxonomyVisible=$mode==='1';}
        if(!$id&&post_string('common_form_complete')!=='1'){$errorMessage='Форма общих полей передана не полностью.';}
        elseif(!in_array($mode,['0','1'],true)){$errorMessage='Выберите режим таксономии.';}
        elseif(!valid_machine_name($data['machine_name'])||!valid_label($data['label'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){
            $errorMessage='Проверьте название, системное имя и описание.';
        }else{
            try{
                $pdo=database();$pdo->beginTransaction();
                try{
                    field_structure_lock($pdo);
                    if($id){$pdo->prepare('UPDATE cms_content_types SET label=?,description=? WHERE id=?')->execute([$data['label'],$data['description'],$id]);$savedId=$id;}
                    else{$pdo->prepare('INSERT INTO cms_content_types(machine_name,label,description) VALUES(?,?,?)')->execute([$data['machine_name'],$data['label'],$data['description']]);$savedId=(int)$pdo->lastInsertId();common_fields_attach_selected_locked($pdo,$savedId,$_POST['common_fields']??[]);}
                    type_taxonomy_editor_save($pdo,$savedId,$taxonomyVisible);
                    $pdo->commit();
                }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
                redirect('admin/type-fields.php?id='.$savedId.'&saved=1');
            }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
            catch(PDOException $error){if(($error->errorInfo[1]??null)==1062){$errorMessage='Такое системное имя уже существует.';}else{throw $error;}}
        }
    }
}catch(Throwable $error){unavailable($error);}
page_start($id?'Редактирование типа':'Новый тип',true);
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><?php if($id){render_type_navigation($id,'settings');} ?><section class="panel narrow"><h1><?= $id?'Редактирование типа':'Новый тип материала' ?></h1>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required pattern="[a-z][a-z0-9_]{0,63}" maxlength="64" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>>
<small>Латинские строчные буквы, цифры и подчёркивания; первый символ — буква. После создания не изменяется.</small>
<label for="description">Описание</label><textarea id="description" name="description" rows="4"><?= e($data['description']) ?></textarea>
<label for="taxonomy_editor">Раздел «Таксономия» в редакторе</label>
<select id="taxonomy_editor" name="taxonomy_editor"><option value="1" <?= $taxonomyVisible?'selected':'' ?>>Показывать</option><option value="0" <?= !$taxonomyVisible?'selected':'' ?>>Не показывать</option></select>
<small>Настройка касается только редактора материалов этого типа. Словари, сохранённые рубрики, фильтры сайта и дополнительные поля не изменяются.</small>
<?php if(!$id): ?><fieldset><legend>Подключить существующие общие поля</legend><p>Отметьте нужные поля. Поля с автоматическим подключением отмечены заранее; выбор можно изменить.</p>
<?php if(!$commonCatalog): ?><p>Общих полей пока нет.</p><?php endif; ?>
<?php foreach($commonCatalog as $key=>$entry): ?><label class="checkbox-label"><input type="checkbox" name="common_fields[]" value="<?= e($key) ?>"<?= $entry['conflict']?' disabled':'' ?><?= in_array($key,$selectedCommon,true)?' checked':'' ?>> <?= e($entry['definition']['label']) ?> · <?= e(field_types()[$entry['definition']['field_type']]??$entry['definition']['field_type']) ?><?= $entry['conflict']?' (конфликт определений)':'' ?></label><?php endforeach; ?>
<input type="hidden" name="common_form_complete" value="1"></fieldset><?php endif; ?>
<?php if($id): ?><p><a href="<?= e(url('admin/type-presentation.php?id='.$id)) ?>">Настройка группового вывода полей</a></p><?php endif; ?>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form></section>
<?php page_end(); ?>

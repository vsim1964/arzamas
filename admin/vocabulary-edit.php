<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=$id?vocabulary($id):null;if(isset($_GET['id'])&&!$row){not_found();}
 $data=$row??['label'=>'','machine_name'=>'','description'=>''];
 $free=free_tag_config(site_settings(),$id);$roles=role_list();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $data=['label'=>trim(post_string('label')),'machine_name'=>$row['machine_name']??trim(post_string('machine_name')),'description'=>trim(post_string('description'))];
  $free=['enabled'=>post_string('free_enabled')==='1','moderate'=>post_string('free_moderate')==='1','autocomplete'=>post_string('free_autocomplete')==='1','multiple'=>post_string('free_multiple')==='1','roles'=>[]];
  $roleIds=array_map('intval',array_column($roles,'id'));
  foreach(is_array($_POST['free_roles']??null)?$_POST['free_roles']:[] as $r){$rid=material_id($r);if(in_array($rid,$roleIds,true)){$free['roles'][]=$rid;}}
  $free['roles']=array_values(array_unique($free['roles']));
  if(!valid_label($data['label'])||!valid_machine_name($data['machine_name'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){$errorMessage='Проверьте название, системное имя и описание.';}
  else{
   try{
    $pdo=database();$pdo->beginTransaction();field_structure_lock($pdo);
    if($id&&$free['enabled']&&!free_tag_eligible($id,free_tag_lock_vocab($pdo,$id),taxonomy_dependency_rules($pdo))){throw new InvalidArgumentException('Свободный ввод доступен только в плоском независимом словаре.');}
    if($id){database()->prepare('UPDATE cms_vocabularies SET label=?,description=? WHERE id=?')->execute([$data['label'],$data['description'],$id]);}
    else{database()->prepare('INSERT INTO cms_vocabularies(label,machine_name,description) VALUES(?,?,?)')->execute([$data['label'],$data['machine_name'],$data['description']]);$id=(int)database()->lastInsertId();}
    theme_setting_set($pdo,'free_tags_'.$id,json_encode($free,JSON_THROW_ON_ERROR));$pdo->commit();
    redirect('admin/terms.php?vocab='.$id.'&saved=1');
   }catch(InvalidArgumentException $error){if($pdo->inTransaction()){$pdo->rollBack();}$errorMessage=$error->getMessage();}catch(PDOException $error){if($pdo->inTransaction()){$pdo->rollBack();}if((int)($error->errorInfo[1]??0)===1062){$errorMessage='Словарь с таким системным именем уже существует.';}else{throw $error;}}
  }
 }
}catch(Throwable $error){unavailable($error);}
page_start('Настройка словаря',true);
?>
<p><a href="<?= e(url('admin/taxonomy.php')) ?>">Таксономия</a></p><section class="panel narrow"><h1><?= $id?'Редактирование словаря':'Новый словарь' ?></h1>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required pattern="[a-z][a-z0-9_]{0,63}" maxlength="64" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>>
<small>Латинские строчные буквы, цифры, подчёркивания. После создания не меняется.</small>
<label for="description">Описание</label><textarea id="description" name="description" rows="4"><?= e($data['description']) ?></textarea>
<h2>Свободная таксономия</h2>
<label class="checkbox-label"><input type="checkbox" name="free_enabled" value="1" <?= $free['enabled']?'checked':'' ?>> Разрешить создание терминов в редакторе материала</label>
<label class="checkbox-label"><input type="checkbox" name="free_autocomplete" value="1" <?= $free['autocomplete']?'checked':'' ?>> Автодополнение по существующим терминам</label>
<label class="checkbox-label"><input type="checkbox" name="free_multiple" value="1" <?= $free['multiple']?'checked':'' ?>> Ввод нескольких тегов через запятую</label>
<label class="checkbox-label"><input type="checkbox" name="free_moderate" value="1" <?= $free['moderate']?'checked':'' ?>> Требовать утверждения новых терминов</label>
<p class="muted">Создание дубликатов при свободном вводе запрещено. Администратор всегда может создавать теги; остальные пользователи — только с выбранной ролью и правом редактировать материал.</p>
<label>Роли, которым разрешён свободный ввод</label>
<?php foreach($roles as $role): ?><label class="checkbox-label"><input type="checkbox" name="free_roles[]" value="<?= e($role['id']) ?>" <?= in_array((int)$role['id'],$free['roles'],true)?'checked':'' ?>> <?= e($role['label']) ?></label><?php endforeach; ?>
<?php if($id): ?><p><a href="<?= e(url('admin/taxonomy-dependency.php?id='.$id)) ?>">Настроить доступность словаря</a></p><?php endif; ?>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/taxonomy.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=$id?vocabulary($id):null;if(isset($_GET['id'])&&!$row){not_found();}
 $data=$row??['label'=>'','machine_name'=>'','description'=>''];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $data=['label'=>trim(post_string('label')),'machine_name'=>$row['machine_name']??trim(post_string('machine_name')),'description'=>trim(post_string('description'))];
  if(!valid_label($data['label'])||!valid_machine_name($data['machine_name'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){$errorMessage='Проверьте название, системное имя и описание.';}
  else{
   try{
    if($id){database()->prepare('UPDATE cms_vocabularies SET label=?,description=? WHERE id=?')->execute([$data['label'],$data['description'],$id]);}
    else{database()->prepare('INSERT INTO cms_vocabularies(label,machine_name,description) VALUES(?,?,?)')->execute([$data['label'],$data['machine_name'],$data['description']]);$id=(int)database()->lastInsertId();}
    redirect('admin/terms.php?vocab='.$id.'&saved=1');
   }catch(PDOException $error){if((int)($error->errorInfo[1]??0)===1062){$errorMessage='Словарь с таким системным именем уже существует.';}else{throw $error;}}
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
<?php if($id): ?><p><a href="<?= e(url('admin/taxonomy-dependency.php?id='.$id)) ?>">Настроить доступность словаря</a></p><?php endif; ?>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/taxonomy.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=$id?user_find($id):null;
 if(isset($_GET['id'])&&!$row){not_found();}
 if($row&&is_superadmin($row)){access_denied();}
 $roles=role_list();$name=$row['username']??'';$blocked=(bool)($row['blocked']??false);$selected=$id?user_role_ids($id):[];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();$name=trim(post_string('username'));$blocked=post_string('blocked')==='1';
  try{
   if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
   $raw=$_POST['roles']??[];if(!is_array($raw)){throw new InvalidArgumentException('Некорректные роли.');}
   $known=array_map('intval',array_column($roles,'id'));$selected=[];
   foreach($raw as $value){$rid=material_id($value);if(!$rid||!in_array($rid,$known,true)){throw new InvalidArgumentException('Роль не найдена.');}$selected[$rid]=$rid;}
   $selected=array_values($selected);
   $password=post_string('password');
   if($password!==post_string('confirm_password')){throw new InvalidArgumentException('Пароли не совпадают.');}
   user_save($id,$name,$password,$blocked,$selected);redirect('admin/users.php?saved=1');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}
  catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062){$error='Имя пользователя уже занято.';}else{throw $e;}}
 }
}catch(Throwable $e){unavailable($e);}
page_start($id?'Настройка пользователя':'Новый пользователь',true);
?>
<p><a href="<?= e(url('admin/users.php')) ?>">Пользователи</a></p><section class="panel narrow"><h1><?= $id?'Настройка пользователя':'Новый пользователь' ?></h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="username">Имя пользователя</label><input id="username" name="username" required minlength="3" maxlength="64" pattern="[A-Za-z0-9_.-]{3,64}" value="<?= e($name) ?>" autocomplete="off">
<label for="password"><?= $id?'Новый пароль (необязательно)':'Пароль' ?></label><input id="password" name="password" type="password" autocomplete="new-password" <?= $id?'':'required' ?>>
<label for="confirm_password">Повторите пароль</label><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" <?= $id?'':'required' ?>><small>12–72 байта. При редактировании оставьте оба поля пустыми, если пароль не меняется.</small>
<label class="checkbox-label"><input type="checkbox" name="blocked" value="1" <?= $blocked?'checked':'' ?>> Заблокировать вход</label>
<h2 class="field-heading">Роли</h2><?php foreach($roles as $role): ?><label class="checkbox-label"><input type="checkbox" name="roles[]" value="<?= e($role['id']) ?>" <?= in_array((int)$role['id'],$selected,true)?'checked':'' ?>> <?= e($role['label']) ?></label><?php endforeach; ?>
<small>Разрешения выбранных ролей объединяются. Без ролей пользователь может войти и изменить пароль, но не управлять содержимым. Сохранение завершает прежние сеансы пользователя.</small>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/users.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 $user=require_user();if(!materials_ready()){redirect('admin/');}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $old=post_string('old_password');$new=post_string('password');
   if($new!==post_string('confirm_password')){throw new InvalidArgumentException('Новые пароли не совпадают.');}
   change_own_password($user,$old,$new);logout();redirect('admin/login.php');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}
 }
}catch(Throwable $e){unavailable($e);}
page_start('Смена пароля',true);
?>
<p><a href="<?= e(url('admin/')) ?>">Управление</a></p><section class="panel narrow"><h1>Смена пароля</h1><p><?= e($user['username']) ?></p><?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="old_password">Текущий пароль</label><input id="old_password" type="password" name="old_password" autocomplete="current-password" required>
<label for="password">Новый пароль</label><input id="password" type="password" name="password" autocomplete="new-password" required>
<label for="confirm_password">Повторите новый пароль</label><input id="confirm_password" type="password" name="confirm_password" autocomplete="new-password" required>
<small>12–72 байта. После сохранения необходимо войти заново.</small><div class="form-actions"><button>Изменить пароль</button><a href="<?= e(url('admin/')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

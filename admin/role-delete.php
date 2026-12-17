<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$role=role_find($id);if(!$role){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{database()->prepare('DELETE FROM cms_roles WHERE id=?')->execute([$id]);redirect('admin/roles.php?saved=1');}
  catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1451){$error='Роль назначена пользователям. Сначала снимите её у всех пользователей.';}else{throw $e;}}
 }
}catch(Throwable $e){unavailable($e);}
page_start('Удаление роли',true);
?>
<section class="panel narrow"><h1>Удалить «<?= e($role['label']) ?>»?</h1><p>Удаление возможно, если роль не назначена ни одному пользователю.</p><?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?><form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger">Удалить</button><a href="<?= e(url('admin/roles.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

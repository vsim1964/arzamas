<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{require_admin();if(!materials_ready()){redirect('admin/');}$roles=role_list();}catch(Throwable $e){unavailable($e);}
page_start('Роли и разрешения',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / <a href="<?= e(url('admin/users.php')) ?>">Пользователи</a></p><h1>Роли и разрешения</h1></div><a class="button" href="<?= e(url('admin/role-edit.php')) ?>">Создать роль</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><h2>Администратор (защищённый)</h2><p>Все полномочия. Системная учётная запись, созданная при установке, не может быть заблокирована, удалена или лишена полномочий через CMS. Управление ролями, пользователями и обновлением базы закреплено за ней.</p></section>
<section class="panel"><?php $bulkForm=bulk_toolbar('roles',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Системное имя</th><th>Описание</th><th>Действия</th></tr></thead><tbody>
<?php foreach($roles as $role): ?><tr><?php bulk_checkbox($bulkForm,(int)$role['id'],$role['label'],true); ?><td><?= e($role['label']) ?></td><td><?= e($role['machine_name']) ?></td><td><?= e($role['description']) ?></td><td class="actions"><a href="<?= e(url('admin/role-edit.php?id='.$role['id'])) ?>">Разрешения</a><a class="danger-link" href="<?= e(url('admin/role-delete.php?id='.$role['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div></section><?php page_end(); ?>

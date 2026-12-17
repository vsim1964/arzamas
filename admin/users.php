<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{require_admin();if(!materials_ready()){redirect('admin/');}$users=user_list();}catch(Throwable $e){unavailable($e);}
page_start('Пользователи',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / <a href="<?= e(url('admin/roles.php')) ?>">Роли</a></p><h1>Пользователи</h1></div><a class="button" href="<?= e(url('admin/user-edit.php')) ?>">Создать пользователя</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><?php $bulkForm=bulk_toolbar('users',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Имя</th><th>Роли</th><th>Статус</th><th>Действия</th></tr></thead><tbody>
<?php foreach($users as $u): ?><tr><?php bulk_checkbox($bulkForm,(int)$u['id'],$u['username'],!is_superadmin($u)); ?><td><?= e($u['username']) ?></td><td><?= e(is_superadmin($u)?'Администратор (защищённый)':(implode(', ',user_role_labels((int)$u['id']))?:'Нет ролей')) ?></td><td><?= $u['blocked']?'Заблокирован':'Активен' ?></td><td><?php if(is_superadmin($u)): ?>Защищённая запись<?php else: ?><a href="<?= e(url('admin/user-edit.php?id='.$u['id'])) ?>">Настроить</a><?php endif; ?></td></tr><?php endforeach; ?>
</tbody></table></div></section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{require_admin();if(!materials_ready()){redirect('admin/');}$menus=menu_list();}catch(Throwable $e){unavailable($e);}
page_start('Меню',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/site.php')) ?>">Настройки сайта</a></p><h1>Меню</h1></div><a class="button" href="<?= e(url('admin/menu-edit.php')) ?>">Создать меню</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel"><?php $bulkForm=bulk_toolbar('menus',0); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Название</th><th>Регион</th><th>Отображение</th><th>Порядок</th><th>Статус</th><th>Действия</th></tr></thead><tbody><?php foreach($menus as $m): ?><tr><?php bulk_checkbox($bulkForm,(int)$m['id'],$m['label'],true); ?><td><?= e($m['label']) ?></td><td><?= e((block_regions()+['manual'=>'Только через блок'])[$m['region']]??$m['region']) ?></td><td><?= e(menu_modes()[menu_mode(site_settings(),(int)$m['id'])]) ?></td><td><?= e($m['weight']) ?></td><td><?= $m['enabled']?'Включено':'Отключено' ?></td><td class="actions"><a href="<?= e(url('admin/menu-edit.php?id='.$m['id'])) ?>">Настроить</a><a href="<?= e(url('admin/menu-items.php?menu='.$m['id'])) ?>">Пункты</a></td></tr><?php endforeach; ?></tbody></table></div></section><?php page_end(); ?>

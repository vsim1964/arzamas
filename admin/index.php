<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
 $user=require_user();$settings=site_settings();$schema=schema_version(database());$serverVersion=database()->getAttribute(PDO::ATTR_SERVER_VERSION);
 $ready=$schema===CMS_SCHEMA_VERSION;
 $tableCount=0;$expectedTables=0;$missingTables=[];
 if(is_superadmin($user)){
     $actualTables=database()->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
     $expected=backup_tables();$expectedTables=count($expected);
     $missingTables=array_diff($expected,$actualTables);$tableCount=$expectedTables-count($missingTables);
 }
 $roleNames=is_superadmin($user)?['Администратор (защищённый)']:($ready?user_role_labels((int)$user['id']):[]);
 $counts=$ready&&is_superadmin($user)?database()->query('SELECT status,COUNT(*) FROM cms_materials GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR):[];
}catch(Throwable $error){unavailable($error);}
page_start('Панель управления',true);
?>
<div class="admin-header"><div><div class="eyebrow">Управление сайтом</div><h1>Панель управления</h1><p><?= e($settings['site_name']??'') ?></p></div><form class="inline" method="post" action="<?= e(url('admin/logout.php')) ?>"><?= csrf_field() ?><button class="secondary">Выйти</button></form></div>
<?php if($schema<CMS_SCHEMA_VERSION): ?><section class="panel"><h2>Обновление базы данных</h2><p>Необходимо обновить структуру данных.</p><?php if(is_superadmin($user)): ?><form method="post" action="<?= e(url('admin/update.php')) ?>"><?= csrf_field() ?><button>Обновить базу данных</button></form><?php endif; ?></section><?php elseif($schema>CMS_SCHEMA_VERSION): ?><p class="notice error">Версия базы новее программы.</p><?php endif; ?>
<div class="admin-grid">
<?php if($ready): ?>
<?php if(any_content_permission($user)): ?><section class="panel"><h2>Материалы</h2><?php if(is_superadmin($user)): ?><dl><dt>Опубликовано</dt><dd><?= e((int)($counts['published']??0)) ?></dd><dt>Черновики</dt><dd><?= e((int)($counts['draft']??0)) ?></dd><dt>Редактура</dt><dd><?= e((int)($counts['review']??0)) ?></dd></dl><?php endif; ?><p class="form-actions"><a class="button" href="<?= e(url('admin/materials.php')) ?>">Управление материалами</a><?php if(any_content_permission($user,'create')): ?><a href="<?= e(url('admin/material-create.php')) ?>">Создать</a><?php endif; ?></p></section><?php endif; ?>
<?php foreach(['manage_types'=>['Типы материалов','Создание типов и настройка полей','types.php'],'manage_taxonomy'=>['Таксономия','Словари и термины','taxonomy.php'],'manage_views'=>['Представления данных (Views)','Выборки, фильтры и формы вывода','views.php'],'manage_blocks'=>['Блоки и регионы','Размещение блоков','blocks.php'],'manage_themes'=>['Оформление','Темы и настройки','themes.php']] as $permission=>$item): if(!has_permission($user,$permission)){continue;} ?><section class="panel"><h2><?= e($item[0]) ?></h2><p><?= e($item[1]) ?></p><a class="button" href="<?= e(url('admin/'.$item[2])) ?>">Настроить</a></section><?php if($permission==='manage_types'): ?><section class="panel"><h2>Поля</h2><p>Общий реестр полей и их использование</p><a class="button" href="<?= e(url('admin/fields.php')) ?>">Настроить</a></section><?php endif; ?><?php endforeach; ?>
<?php if(is_superadmin($user)): ?><section class="panel"><h2>Модули</h2><p>Дополнительные расширения, их состояние и настройки.</p><a class="button" href="<?= e(url('admin/modules.php')) ?>">Управление модулями</a></section><?php endif; ?>
<?php if(is_superadmin($user)): ?><section class="panel"><h2>Пользователи и роли</h2><p>Учётные записи, блокировки и разрешения.</p><div class="form-actions"><a class="button" href="<?= e(url('admin/users.php')) ?>">Пользователи</a><a href="<?= e(url('admin/roles.php')) ?>">Роли</a></div></section><?php endif; ?>
<?php endif; ?>
<?php if($ready&&is_superadmin($user)): ?><section class="panel"><h2>Страницы и настройки сайта</h2><p>Реестр страниц, адреса, меню, главная страница, резервные копии.</p><div class="form-actions"><a class="button" href="<?= e(url('admin/pages.php')) ?>">Страницы</a><a class="button" href="<?= e(url('admin/page-presentations.php')) ?>">Представления страниц</a><a class="button" href="<?= e(url('admin/menus.php')) ?>">Меню и навигация</a><a class="button" href="<?= e(url('admin/site.php')) ?>">Настройки сайта</a><a href="<?= e(url('admin/site.php#image-optimization')) ?>">Изображения</a><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a></div></section><?php endif; ?>
<?php if(is_superadmin($user)): ?><section class="panel"><h2>Состояние системы</h2><dl><dt>CMS</dt><dd><?= e(CMS_NAME . ' ' . CMS_DISPLAY_VERSION) ?></dd><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd><dt>База данных</dt><dd><?= e($serverVersion) ?></dd><dt>Схема БД</dt><dd><?= e($schema) ?></dd><dt>Таблицы CMS</dt><dd><?= e($tableCount) ?> из <?= e($expectedTables) ?><?php if($missingTables): ?> (не хватает <?= e(count($missingTables)) ?>)<?php endif; ?></dd><dt>Подключение</dt><dd>Работает</dd></dl></section><?php endif; ?>
<section class="panel"><h2>Словарик</h2><p>Основные понятия CMS, их различия и примеры использования.</p><a class="button" href="<?= e(url('admin/glossary.php')) ?>">Открыть словарик</a></section>
<section class="panel"><h2>Учётная запись</h2><dl><dt>Имя</dt><dd><?= e($user['username']) ?></dd><dt>Роли</dt><dd><?= e(implode(', ',$roleNames)?:'Нет назначенных ролей') ?></dd></dl><?php if($ready): ?><p><a href="<?= e(url('admin/profile.php')) ?>">Изменить пароль</a></p><?php endif; ?><p><a href="<?= e(url()) ?>">Открыть сайт</a></p></section>
</div><?php page_end(); ?>

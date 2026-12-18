<?php
declare(strict_types=1);
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — <?= e($state['site_name']) ?></title>
<?php if(installed()){render_site_favicon($themed?$state['logo']:theme_public_state()['logo']);} ?>
<link rel="stylesheet" href="<?= e(url('assets/css/main.css?v='.CMS_VERSION)) ?>">
<?php if($themed): ?><link rel="stylesheet" href="<?= e(url('themes/base/style.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url(theme_stylesheet_versioned_path($state['key']))) ?>">
<link rel="stylesheet" href="<?= e(url('theme-css.php')) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(url('assets/css/rich-editor.css?v='.CMS_VERSION)) ?>">
<?php if($themed){render_extension_assets();} ?>
<script src="<?= e(url('assets/js/taxonomy-map.js?v='.substr(hash_file('sha256',CMS_ROOT.'/assets/js/taxonomy-map.js'),0,16))) ?>" defer></script>
<?php render_block_styles(); ?>
</head>
<body class="<?= $themed?'public-theme theme-'.e($state['key']):($admin?'admin-theme'.(($context['scope']??'')==='material_catalog'?' admin-material-catalog':''):'') ?>">
<header class="topbar"><div class="wrap topbar-inner">
<a class="brand" href="<?= e(url()) ?>"><?php if($themed&&$state['logo']!==''): ?><img class="site-logo" src="<?= e(url('logo.php')) ?>" alt=""><?php endif; ?><?= e($state['site_name']) ?><?php if(!$themed): ?> <span><?= e(CMS_DISPLAY_VERSION) ?></span><?php endif; ?></a>
<nav><a href="<?= e(url()) ?>">Сайт</a><a href="<?= e(url('taxonomy.php')) ?>">Рубрики</a><a href="<?= e(url('views.php')) ?>">Представления</a><a href="<?= e(url('search.php')) ?>">Поиск</a><a href="<?= e(url('admin/')) ?>">Управление</a><?php if($admin&&$navUser): ?>
<?php if(any_content_permission($navUser)): ?><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a><?php endif; ?>
<?php foreach(['manage_types'=>['Типы материалов','types.php'],'manage_taxonomy'=>['Таксономия','taxonomy.php'],'manage_views'=>['Views','views.php'],'manage_blocks'=>['Блоки','blocks.php'],'manage_themes'=>['Оформление','themes.php']] as $permission=>$item): if(has_permission($navUser,$permission)): ?><a href="<?= e(url('admin/'.$item[1])) ?>"><?= e($item[0]) ?></a><?php if($permission==='manage_types'): ?><a href="<?= e(url('admin/fields.php')) ?>">Поля</a><?php endif; ?><?php endif;endforeach; ?>
<?php if(is_superadmin($navUser)): ?><a href="<?= e(url('admin/modules.php')) ?>">Модули</a><a href="<?= e(url('admin/users.php')) ?>">Пользователи</a><a href="<?= e(url('admin/roles.php')) ?>">Роли</a><a href="<?= e(url('admin/pages.php')) ?>">Страницы</a><a href="<?= e(url('admin/page-presentations.php')) ?>">Представления страниц</a><a href="<?= e(url('admin/site.php')) ?>">Настройки сайта</a><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a><?php endif; ?>
<a href="<?= e(url('admin/glossary.php')) ?>">Словарик</a>
<?php endif; ?></nav>
</div></header>
<?php render_page_region($regions,'header','wrap region-header'); ?>
<?php render_page_region($regions,'navigation','wrap region-navigation'); ?>
<?php render_page_region($regions,'page_header','wrap region-page-header'); ?>
<?php if($columns): ?><div class="wrap site-layout<?= e($columns) ?>"><?php if(!empty($regions['left'])): ?><aside class="region-left" data-region="left" aria-label="Левая колонка"><?= $regions['left'] ?></aside><?php endif; ?><main class="site-main"><?php else: ?><main class="wrap <?= $admin?'admin':'' ?>"><?php endif; ?>
<?php render_page_region($regions,'content','region-content'); ?>

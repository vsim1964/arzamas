<?php
declare(strict_types=1);
?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php seo_head($seo); ?>
<?php if(installed()){render_site_favicon($themed?$state['logo']:theme_public_state()['logo']);} ?>
<link rel="stylesheet" href="<?= e(url('assets/css/main.css?v='.CMS_VERSION)) ?>">
<?php if($themed): ?><link rel="stylesheet" href="<?= e(url('themes/base/style.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url(theme_stylesheet_versioned_path($state['key']))) ?>">
<link rel="stylesheet" href="<?= e(url('theme-css.php')) ?>"><?php endif; ?>
<link rel="stylesheet" href="<?= e(url('assets/css/rich-editor.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/longread.css?v='.CMS_VERSION)) ?>">
<?php if($themed): ?><link rel="stylesheet" href="<?= e(url('assets/css/layout-appearance.css?v='.CMS_VERSION)) ?>"><?php render_extension_assets(); endif; ?>
<script src="<?= e(url('assets/js/public-menu.js?v='.CMS_VERSION)) ?>" defer></script>
<script src="<?= e(url('assets/js/taxonomy-map.js?v='.substr(hash_file('sha256',CMS_ROOT.'/assets/js/taxonomy-map.js'),0,16))) ?>" defer></script>
<?php if($admin&&$navUser): ?><script src="<?= e(url('assets/js/admin-navigation.js?v='.CMS_VERSION)) ?>" defer></script><?php endif; ?>
<?php render_block_styles(); ?>
</head>
<body class="<?= $themed?'public-theme theme-'.e($state['key']):($admin?'admin-theme'.(($context['scope']??'')==='material_catalog'?' admin-material-catalog':''):'') ?>">
<header class="topbar"><div class="wrap topbar-inner">
<a class="brand" href="<?= e(url()) ?>"><?php if($themed&&$state['logo']!==''): ?><img class="site-logo" src="<?= e(url('logo.php')) ?>" alt=""><?php endif; ?><?= e($state['site_name']) ?><?php if(!$themed): ?> <span><?= e(CMS_DISPLAY_VERSION) ?></span><?php endif; ?></a>
<?php if($admin&&$navUser): $current=basename((string)($_SERVER['SCRIPT_NAME']??'')); ?>
<nav class="admin-nav" aria-label="Меню управления" data-admin-nav>
<a href="<?= e(url()) ?>">Сайт</a><a href="<?= e(url('admin/')) ?>"<?= $current==='index.php'?' aria-current="page"':'' ?>>Управление</a>
<?php foreach(admin_navigation_groups($navUser) as $group=>$items): ?>
<details class="admin-nav-group"><summary><?= e($group) ?></summary>
<ul class="admin-nav-items">
<?php foreach($items as [$name,$path]): ?><li><a href="<?= e(url($path)) ?>"<?= $current===basename($path)?' aria-current="page"':'' ?>><?= e($name) ?></a></li><?php endforeach; ?>
</ul></details>
<?php endforeach; ?>
</nav>
<?php else: ?>
<nav><a href="<?= e(url()) ?>">Сайт</a><a href="<?= e(url('taxonomy.php')) ?>">Рубрики</a><a href="<?= e(url('views.php')) ?>">Массивы данных</a><a href="<?= e(url('search.php')) ?>">Поиск</a><a href="<?= e(url('admin/')) ?>">Управление</a></nav>
<?php endif; ?>
</div></header>
<?php render_page_region($regions,'header','wrap region-header'); ?>
<?php render_page_region($regions,'navigation','wrap region-navigation'); ?>
<?php render_page_region($regions,'page_header','wrap region-page-header'); ?>
<?php if($columns): ?><div class="wrap site-layout<?= e($columns) ?>"><?php if(!empty($regions['left'])): ?><aside class="region-left" data-region="left" aria-label="Левая колонка"><?= $regions['left'] ?></aside><?php endif; ?><main class="site-main"><?php else: ?><main class="wrap <?= $admin?'admin':'' ?>"><?php endif; ?>
<?php render_page_region($regions,'content','region-content'); ?>

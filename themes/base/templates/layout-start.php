<?php
declare(strict_types=1);
$appearance=$context['layout_appearance']??'theme';
?><!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<?php seo_head($seo); ?>
<?php render_site_favicon($state['logo']); ?>
<link rel="stylesheet" href="<?= e(url('assets/css/main.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url('themes/base/style.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url(theme_stylesheet_versioned_path($state['key']))) ?>">
<link rel="stylesheet" href="<?= e(url('theme-css.php')) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/rich-editor.css?v='.CMS_VERSION)) ?>">
<link rel="stylesheet" href="<?= e(url('assets/css/longread.css?v='.CMS_VERSION)) ?>">
<?php // Shared sidebar rules must also load for the ordinary theme layout. ?>
<link rel="stylesheet" href="<?= e(url('assets/css/layout-appearance.css?v='.CMS_VERSION)) ?>">
<?php render_extension_assets(); ?>
<script src="<?= e(url('assets/js/public-menu.js?v='.CMS_VERSION)) ?>" defer></script>
<script src="<?= e(url('assets/js/taxonomy-map.js?v='.substr(hash_file('sha256',CMS_ROOT.'/assets/js/taxonomy-map.js'),0,16))) ?>" defer></script>
<?php render_block_styles(); ?>
</head><body class="public-theme theme-<?= e($state['key']) ?> composed-page" data-page-scope="<?= e($context['scope']??'') ?>"<?= $appearance!=='theme'?' data-layout-appearance="'.e($appearance).'"':'' ?>>
<?php if(page_presentation_is_preview()): $preview=$GLOBALS['cms_presentation_preview']; ?><div class="wrap notice" role="status">Предпросмотр черновика. Публичная версия не изменена. <a href="<?= e(url(page_presentation_url($preview['scope'],$preview['level'],$preview['id']))) ?>">Вернуться к представлению</a></div><?php endif; ?>
<a class="layout-skip" href="#layout-main">Перейти к содержанию</a>
<?php if(!empty($regions['header'])||!empty($regions['navigation'])): ?><header class="composed-header-shell">
<?php render_page_region($regions,'header','wrap composed-header'); ?>
<?php render_page_region($regions,'navigation','wrap composed-navigation'); ?>
</header><?php endif; ?>
<?php require layout_body_template('start',$appearance); ?>

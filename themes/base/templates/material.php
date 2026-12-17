<?php
declare(strict_types=1);
$articleRegions=$GLOBALS['cms_page_layout']['regions']??[];
$additionalImage=material_sidebar_image((int)$row['id']);
$hasSidebar=!empty($articleRegions['material_sidebar']);
?>
<article class="panel article material-article">
<header class="material-region-header"><h1><?= e($row['title']) ?></h1>
<?php $display=type_metadata_options(site_settings(),(int)($type['id']??0)); $showType=$display['show_type']&&!empty($type['label']); ?>
<?php if($showType||$display['show_date']): ?><p class="muted"><?php if($showType): ?><?= e($type['label']) ?><?php endif; ?><?php if($showType&&$display['show_date']): ?> · <?php endif; ?><?php if($display['show_date']): ?><time datetime="<?= e($row['material_date']) ?>"><?= e($row['material_date']) ?></time><?php endif; ?></p><?php endif; ?>
<?= $articleRegions['material_header']??'' ?>
</header>
<div class="material-layout<?= $hasSidebar?' has-material-sidebar':'' ?>">
<div class="material-region-body">
<?php if(trim((string)($row['summary']??''))!==''): ?><p class="excerpt"><?= e($row['summary']) ?></p><?php endif; ?>
<?php if($row['image_name']): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'])) ?>" alt=""><?php endif; ?>
<?php render_article_body($row); ?>
<?php if($additionalImage!==null): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'].'&slot=sidebar')) ?>" alt=""><?php endif; ?>
<?php render_public_fields($fields,theme_render_option('field_paragraphs')); ?>
<?= $articleRegions['material_body']??'' ?>
</div>
<?php if($hasSidebar): ?><aside class="material-region-sidebar"><?= $articleRegions['material_sidebar'] ?></aside><?php endif; ?>
</div>
<?php render_material_terms($terms);render_reverse_references($related,(int)$row['id'],$relatedPage); ?>
<?= $articleRegions['material_related']??'' ?>
</article>

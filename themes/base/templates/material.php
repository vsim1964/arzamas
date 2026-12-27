<?php
declare(strict_types=1);
$articleRegions=$GLOBALS['cms_page_layout']['regions']??[];
$additionalImage=material_sidebar_image((int)$row['id']);
$fieldSettings=site_settings();
$fieldGroups=field_display_groups($fields,$fieldSettings);
$hasSidebar=!empty($articleRegions['material_sidebar'])||!empty($fieldGroups['sidebar']);
$fieldParagraphs=theme_render_option('field_paragraphs');
?>
<article class="panel article material-article">
<header class="material-region-header"><h1><?= e($row['title']) ?></h1>
<?php $display=type_metadata_options($fieldSettings,(int)($type['id']??0)); $showType=$display['show_type']&&!empty($type['label']); ?>
<?php if($showType||$display['show_date']): ?><p class="muted"><?php if($showType): ?><?= e($type['label']) ?><?php endif; ?><?php if($showType&&$display['show_date']): ?> · <?php endif; ?><?php if($display['show_date']): ?><time datetime="<?= e($row['material_date']) ?>"><?= e($row['material_date']) ?></time><?php endif; ?></p><?php endif; ?>
<?php render_positioned_fields($fieldGroups['header'],'header',$fieldParagraphs); ?>
<?= $articleRegions['material_header']??'' ?>
</header>
<div class="material-layout<?= $hasSidebar?' has-material-sidebar':'' ?>">
<div class="material-region-body">
<?php if(trim((string)($row['summary']??''))!==''): ?><p class="excerpt"><?= e($row['summary']) ?></p><?php endif; ?>
<?php if($row['image_name']): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'])) ?>" alt=""><?php endif; ?>
<?php render_positioned_fields($fieldGroups['before'],'before',$fieldParagraphs); ?>
<?php render_article_body($row); ?>
<?php render_positioned_fields($fieldGroups['after'],'after',$fieldParagraphs); ?>
<?php if($additionalImage!==null): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'].'&slot=sidebar')) ?>" alt=""><?php endif; ?>
<?php render_public_fields($fieldGroups['legacy'],$fieldParagraphs); ?>
<?= $articleRegions['material_body']??'' ?>
</div>
<?php if($hasSidebar): ?><aside class="material-region-sidebar"><?php render_positioned_fields($fieldGroups['sidebar'],'sidebar',$fieldParagraphs); ?><?= $articleRegions['material_sidebar']??'' ?></aside><?php endif; ?>
</div>
<?php render_material_terms($terms);render_reverse_references($related,(int)$row['id'],$relatedPage); ?>
<?= $articleRegions['material_related']??'' ?>
</article>

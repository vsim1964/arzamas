<?php
declare(strict_types=1);
$articleRegions=$GLOBALS['cms_page_layout']['regions']??[];
$articleParts=$GLOBALS['cms_page_layout']['region_parts']??[];
$additionalImage=material_sidebar_image((int)$row['id']);
$fieldSettings=site_settings();
$placedFieldIds=$context['material_explicit_field_ids']??$GLOBALS['cms_page_layout']['material_explicit_field_ids']??[];
$fieldGroups=field_display_groups(field_group_filter(field_exclude_placed($fields,$placedFieldIds),$fieldSettings),$fieldSettings);
$rendered=$GLOBALS['cms_page_layout']['rendered_kinds']??[];
$overrides=$GLOBALS['cms_page_layout']['context']['material_field_overrides']??[];
$standard=type_group_standard_options($fieldSettings,(int)($type['id']??0));
if(isset($GLOBALS['cms_page_layout']['layout_mode'])){
    $rendered=$GLOBALS['cms_page_layout']['rendered_kinds']??[];
    $standard=layout_standard_exclude_rendered($standard,$rendered);
    if(!empty($rendered['material_metadata'])){
        $metadata=type_metadata_options($fieldSettings,(int)($type['id']??0));
        if($metadata['show_type']){$standard['type_label']=false;}
        if($metadata['show_date']){$standard['material_date']=false;}
    }
}
foreach(layout_standard_field_map() as $key=>$kind){
    $override=$overrides['s_'.$key]??null;
    if($override&&($override['mode']==='hidden'||!empty($rendered[$kind]))){$standard[$key]=false;}
}
$hasSidebar=!empty($articleRegions['material_sidebar'])||!empty($fieldGroups['sidebar']);
$fieldParagraphs=theme_render_option('field_paragraphs');
?>
<article class="panel article material-article">
<header class="material-region-header"><?php if($standard['title']): ?><h1><?= e($row['title']) ?></h1><?php endif; ?>
<?php $showType=$standard['type_label']&&!empty($type['label']); ?>
<?php if($showType||$standard['material_date']): ?><p class="muted"><?php if($showType): ?><?= e($type['label']) ?><?php endif; ?><?php if($showType&&$standard['material_date']): ?> · <?php endif; ?><?php if($standard['material_date']): ?><time datetime="<?= e($row['material_date']) ?>"><?= e($row['material_date']) ?></time><?php endif; ?></p><?php endif; ?>
<?php if($standard['author_id']): $q=database()->prepare('SELECT username FROM cms_users WHERE id=?');$q->execute([(int)$row['author_id']]);$publisher=$q->fetchColumn();if($publisher!==false): ?><p class="muted">Публикатор: <?= e($publisher) ?></p><?php endif;endif; ?>
<?php if($standard['updated_at']&&!empty($row['updated_at'])): ?><p class="muted">Дата изменения: <time><?= e($row['updated_at']) ?></time></p><?php endif; ?>
<?php if($standard['status']): ?><p class="muted">Статус: <?= e(material_statuses()[$row['status']]??'') ?></p><?php endif; ?>
<?php render_positioned_region($fieldGroups['header'],'header',$fieldParagraphs,$articleRegions['material_header']??'',$articleParts['material_header']??[]); ?>
</header>
<div class="material-layout<?= $hasSidebar?' has-material-sidebar':'' ?>">
<div class="material-region-body">
<?php if($standard['summary']&&trim((string)($row['summary']??''))!==''): ?><p class="excerpt"><?= e($row['summary']) ?></p><?php endif; ?>
<?php if($standard['image_name']&&$row['image_name']): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'])) ?>" alt=""><?php endif; ?>
<?php render_positioned_fields($fieldGroups['before'],'before',$fieldParagraphs); ?>
<?php if(($standard['body']||!empty($rendered['material_text']))&&$standard['toc']&&empty($GLOBALS['cms_page_layout']['rendered_kinds']['material_toc'])): ?>
<?php ob_start();render_material_toc($row);$tocHtml=(string)ob_get_clean();if($tocHtml!==''): ?><section class="material-toc-inline"><h2>Оглавление</h2><?= $tocHtml ?></section><?php endif; ?>
<?php endif; ?>
<?php if($standard['body']){render_article_body($row);} ?>
<?php render_positioned_fields($fieldGroups['after'],'after',$fieldParagraphs); ?>
<?php if($standard['sidebar_image']&&$additionalImage!==null): ?><img class="article-image" src="<?= e(url('image.php?id='.$row['id'].'&slot=sidebar')) ?>" alt=""><?php endif; ?>
<?php render_public_fields($fieldGroups['legacy'],$fieldParagraphs); ?>
<?= $articleRegions['material_body']??'' ?>
</div>
<?php if($hasSidebar): ?><aside class="material-region-sidebar"><?php render_positioned_region($fieldGroups['sidebar'],'sidebar',$fieldParagraphs,$articleRegions['material_sidebar']??'',$articleParts['material_sidebar']??[]); ?></aside><?php endif; ?>
</div>
<?php if(empty($rendered['material_terms'])){render_material_terms($terms,material_classification_heading($fieldSettings,layout_chain('material',(int)$row['id'],(int)($type['id']??0))));}render_reverse_references($related,(int)$row['id'],$relatedPage); ?>
<?= $articleRegions['material_related']??'' ?>
</article>

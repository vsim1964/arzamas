<?php
declare(strict_types=1);
// Navigation remains outside the article; retain a leading alphabetical index.
$headerHtml=$regions['page_header']??'';
$headerParts=$regionParts['page_header']??[];
if($headerParts&&($headerParts[0]['kind']??'')==='alphabet'){
    $alphabet=array_shift($headerParts);
    echo '<div class="cms-composition-alphabet"><div class="wrap">'.$alphabet['html'].'</div></div>';
    $headerHtml=implode('',array_column($headerParts,'html'));
}
$hasLeft=!empty($regions['left']);$hasRight=!empty($regions['right']);
?>
<main id="layout-main" class="wrap cms-composition-main" tabindex="-1">
<div class="panel cms-composition-surface">
<?php if(trim($headerHtml)!==''): ?><header class="cms-composition-header" data-region="page_header"><?= $headerHtml ?></header><?php endif; ?>
<div class="cms-composition-columns<?= $hasLeft?' has-left':'' ?><?= $hasRight?' has-right':'' ?>">
<?php if($hasLeft): ?><aside class="cms-composition-side cms-composition-left" data-region="left" aria-label="Левая колонка"><?= $regions['left'] ?></aside><?php endif; ?>
<div class="cms-composition-content" data-region="content"><?= $regions['content']??'' ?>

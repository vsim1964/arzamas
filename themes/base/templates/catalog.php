<?php
declare(strict_types=1);
?>
<section class="panel catalog-results"><h1 class="catalog-heading"><?= e($sectionTitle) ?><?= $letter!==''?' · '.e($letter==='latin'?'A–Z':($letter==='other'?'#':$letter)):'' ?></h1>
<?php if(empty($context['layout_has_alphabet'])): ?><nav aria-label="Алфавитный указатель" class="pagination"><a href="<?= e(page_catalog_url('',$typeFilter)) ?>">Все</a><?php foreach(page_catalog_letters() as $l): ?><a href="<?= e(page_catalog_url($l,$typeFilter)) ?>"<?= $letter===$l?' aria-current="page"':'' ?>><?= e($l==='latin'?'A–Z':($l==='other'?'#':$l)) ?></a><?php endforeach; ?></nav><?php endif; ?>
<?php if(!$items): ?><p>Нет опубликованных материалов.</p><?php else: ?><?php render_index_list(array_slice($items,0,100),'material',!$typeFilter); ?><?php endif; ?>
<div class="pagination"><?php if($page>1): ?><a href="<?= e(page_catalog_url($letter,$typeFilter,$page-1)) ?>">Назад</a><?php endif; ?><?php if(count($items)>100&&$page<100000): ?><a href="<?= e(page_catalog_url($letter,$typeFilter,$page+1)) ?>">Далее</a><?php endif; ?></div></section>

<?php
declare(strict_types=1);
?><ul class="catalog-list index-list" data-index-kind="<?= e($kind) ?>">
<?php foreach($rows as $item): ?>
<li class="catalog-entry"><a href="<?= e(url($kind.'.php?id='.(int)$item['id'])) ?>"><?= e($kind==='material'?$item['title']:str_repeat('— ',min(20,max(0,(int)($item['depth']??0)))).$item['label']) ?></a><?php if($kind==='material'&&$showType&&!empty($item['type_label'])): ?> <small class="catalog-entry-type"><?= e($item['type_label']) ?></small><?php elseif($kind==='vocabulary'&&!empty($item['description'])): ?> <small class="catalog-entry-type"><?= e($item['description']) ?></small><?php endif; ?></li>
<?php endforeach; ?>
</ul>

<?php
declare(strict_types=1);
?>
<p><a href="<?= e(url('taxonomy.php')) ?>">Рубрики</a></p><section class="panel"><h1><?= e($row['label']) ?></h1><p><?= e($row['description']) ?></p>
<?php if(!$terms): ?><p>Терминов пока нет.</p><?php else: ?><ul class="taxonomy-tree"><?php foreach($terms as $term): ?><li><?= e(str_repeat('— ',min(20,$term['depth']))) ?><a href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a></li><?php endforeach; ?></ul><?php endif; ?></section>

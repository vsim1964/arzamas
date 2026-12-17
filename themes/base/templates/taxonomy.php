<?php
declare(strict_types=1);
?>
<h1>Рубрики</h1><div class="admin-grid"><?php foreach($rows as $row): ?><section class="panel"><h2><a href="<?= e(url('vocabulary.php?id='.$row['id'])) ?>"><?= e($row['label']) ?></a></h2><p><?= e($row['description']) ?></p></section><?php endforeach; ?></div>
<?php if(!$rows): ?><p>Словарей пока нет.</p><?php endif; ?>

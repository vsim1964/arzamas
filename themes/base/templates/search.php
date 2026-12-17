<?php
declare(strict_types=1);
?>
<h1>Поиск по сайту</h1><form class="panel" method="get" action="<?= e(base_path().'search.php') ?>">
<label for="q">Поисковый запрос</label><input id="q" name="q" type="search" maxlength="200" required value="<?= e($q) ?>">
<label for="type">Тип материала</label><select id="type" name="type"><option value="0">Все типы</option><?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>" <?= (int)$t['id']===$type?'selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select><button>Найти</button></form>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php elseif($q!==''&&!$rows): ?><p>Материалы не найдены.</p><?php elseif($rows): ?>
<div class="material-list"><?php foreach(array_slice($rows,0,20) as $row): ?><article class="panel"><p class="muted"><?= e($row['type_label']) ?> · <?= e($row['material_date']) ?></p><h2><a href="<?= e(url(public_path('material.php?id='.$row['id']))) ?>"><?= e($row['title']) ?></a></h2><p class="excerpt"><?= e($row['excerpt']) ?></p></article><?php endforeach; ?></div>
<div class="pagination"><?php if($page>1): ?><a href="<?= e(url('search.php?'.http_build_query(['q'=>$q,'type'=>$type,'page'=>$page-1]))) ?>">Назад</a><?php endif; ?><?php if(count($rows)>20&&$page<100000): ?><a href="<?= e(url('search.php?'.http_build_query(['q'=>$q,'type'=>$type,'page'=>$page+1]))) ?>">Далее</a><?php endif; ?></div><?php endif; ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $registry=block_registry();
}catch(Throwable $e){unavailable($e);}
page_start('Создание нового блока',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/block-library.php')) ?>">Библиотека блоков</a></p><h1>Создание нового блока</h1></div></div>
<section class="panel"><h2>Выберите тип нового блока</h2><p>Каждая кнопка открывает форму создания нового блока. Само создание не меняет публичные страницы. Блок начинает отображаться после назначения размещения.</p>
<?php foreach(block_categories() as $category): ?><h3><?= e($category) ?></h3><div class="actions"><?php foreach($registry as $kind=>$def): if($def['category']!==$category){continue;} ?><a class="button secondary" href="<?= e(url('admin/block-edit.php?kind='.$kind)) ?>"><?= e($def['label']) ?></a><?php endforeach; ?></div><?php endforeach; ?>
</section>
<p>Чтобы изменить уже созданный блок, <a href="<?= e(url('admin/block-library.php')) ?>">вернитесь в библиотеку</a> и нажмите «Настроить».</p>
<?php page_end(); ?>

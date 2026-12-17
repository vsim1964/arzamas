<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{$user=require_material_access();if(!materials_ready()){redirect('admin/');}if(!any_content_permission($user,'create')){access_denied();}$types=array_filter(content_types(),fn($t)=>has_permission($user,'create',(int)$t['id']));}catch(Throwable $error){unavailable($error);}
page_start('Выбор типа материала',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a></p><h1>Создание материала</h1><p>Выберите тип материала.</p>
<div class="admin-grid"><?php foreach($types as $type): ?><section class="panel"><h2><?= e($type['label']) ?></h2><p><?= e($type['description']) ?></p><a class="button" href="<?= e(url('admin/material-edit.php?type='.$type['id'])) ?>">Создать</a></section><?php endforeach; ?></div>
<?php page_end(); ?>

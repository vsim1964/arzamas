<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
$errorMessage='';
try {
    $user=require_material_access();
    if (!materials_ready()) {
        redirect('admin/');
    }
    $id = material_id($_GET['id'] ?? '');
    $row = material_find($id);
    if (!$row) {
        not_found();
    }
    $type=content_type_for_material($id);if(!$type||!material_permission($user,'delete',$row,(int)$type['id'])){access_denied();}
    $incoming=material_incoming_references(database(),[$id]);
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        try{
            $image=delete_managed_material($id);
            remove_image($image);
            redirect('admin/materials.php?deleted=1');
        }catch(InvalidArgumentException $error){access_denied();}catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)===1451){$errorMessage='Материал используется другим защищённым объектом. Удаление отменено; изменения не сохранены.';}else{throw $error;}
        }
    }
} catch (Throwable $error) {
    unavailable($error);
}
page_start('Удаление материала', true);
?>
<section class="panel narrow"><h1>Удалить материал?</h1><p>«<?= e($row['title']) ?>» будет удалён без возможности восстановления через CMS.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php render_material_deletion_references($incoming,$user); ?>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger"><?= $incoming?'Удалить материал и связанные ссылки':'Удалить' ?></button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section>
<?php page_end(); ?>

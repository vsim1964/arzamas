<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
    require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$type=content_type($id);if(!$type){not_found();}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        if($type['machine_name']==='material'){$errorMessage='Базовый тип удалить нельзя.';}
        else{
            try{$pdo=database();$pdo->beginTransaction();try{field_structure_lock($pdo);common_field_require_target_deletable($type['machine_name']);$pdo->prepare('DELETE FROM cms_content_types WHERE id=?')->execute([$id]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}redirect('admin/types.php?deleted=1');}
            catch(InvalidArgumentException $e){$errorMessage=$e->getMessage();}
            catch(PDOException $error){if(($error->errorInfo[1]??null)==1451){$errorMessage='Тип используется материалами, содержит поля, выбран как тип назначения ссылки или используется в настройках блока. Сначала устраните зависимости.';}else{throw $error;}}
        }
    }
}catch(Throwable $error){unavailable($error);}
page_start('Удаление типа',true);
?>
<section class="panel narrow"><h1>Удалить тип «<?= e($type['label']) ?>»?</h1><p>Можно удалить только пустой тип без полей и материалов. Базовый тип защищён.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger">Удалить</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form></section><?php page_end(); ?>

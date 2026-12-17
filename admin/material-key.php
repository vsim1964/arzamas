<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
$errorMessage='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$row=material_find($id);if(!$row){not_found();}
    $key=material_exchange_key($id);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{material_assign_key($id,trim(post_string('machine_name')));redirect('admin/material-key.php?id='.$id);}
        catch(InvalidArgumentException $e){$errorMessage=$e->getMessage();}
        catch(PDOException $e){if((int)($e->errorInfo[1]??0)!==1062){throw $e;}$errorMessage='Такой ключ уже используется.';}
    }
}catch(Throwable $e){unavailable($e);}
page_start('Системное имя материала',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a></p><section class="panel narrow"><h1>Системное имя</h1><h2><?= e($row['title']) ?></h2>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($key!==null): ?><p><code><?= e($key) ?></code></p><p>Постоянный ключ, используется для обмена и связей.</p><a class="button" href="<?= e(url('admin/materials-export.php?id='.$id)) ?>">Экспорт JSON</a>
<?php else: ?><form method="post"><?= csrf_field() ?><label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required maxlength="64" pattern="[a-z][a-z0-9_]{0,63}"><small>Первый символ — латинская строчная буква, далее латинские строчные буквы, цифры, подчёркивания. Ключ не изменяется после назначения.</small><div class="form-actions"><button>Назначить ключ</button></div></form><?php endif; ?>
</section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$error='';$preview=null;$result=null;$back='admin/';$incoming=[];$returnType=0;
try{
    require_user();if(!materials_ready()){redirect('admin/');}
    if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);header('Allow: POST');exit;}
    verify_csrf();start_session();
    if(post_string('stage')==='preview'&&post_string('section')==='materials'&&post_string('operation')==='field_edit'){
        require __DIR__.'/materials-field-edit.php';exit;
    }
    if(post_string('stage')==='preview'&&post_string('section')==='materials'&&isset(bulk_term_actions()[post_string('operation')])){
        require __DIR__.'/materials-term-edit.php';exit;
    }
    if(post_string('stage')==='preview'&&post_string('section')==='fields'&&in_array(post_string('operation'),field_structure_actions(),true)){require __DIR__.'/field-structure.php';exit;}
    try{
        if(post_string('stage')==='preview'){
            unset($_SESSION['bulk_preview']);
            $section=post_string('section');$c=bulk_config($section);$user=bulk_authorize($c);
            $scope=material_id(post_string('scope'));bulk_scope($section,$scope);
            $back=$c[1].(str_ends_with($c[1],'=')?$scope:($section==='blocks'&&$scope?'?type='.$scope:''));
            $action=post_string('operation');if(!in_array($action,$c[5],true)){throw new InvalidArgumentException('Недопустимая операция.');}
            $ids=bulk_ids(post_string('ids'));$preview=bulk_preview($section,$c,$scope,$action,$ids,$user);
            if($section==='materials'&&$action==='delete'&&!in_array(false,array_column($preview,'allowed'),true)){$incoming=material_incoming_references(database(),$ids);}
            $returnType=$section==='materials'&&$action==='delete'&&is_superadmin($user)?material_id(post_string('return_type')):0;
            $typeTokens=[];if($section==='types'&&$action==='delete'){foreach($preview as $row){if($row['allowed']&&isset($row['plan'])){$typeTokens[$row['id']]=$row['plan']['token'];}}}
            $token=bin2hex(random_bytes(32));
            $_SESSION['bulk_preview']=['section'=>$section,'scope'=>$scope,'action'=>$action,'ids'=>$ids,'user'=>(int)$user['id'],'time'=>time(),'token'=>$token,'typeTokens'=>$typeTokens,'returnType'=>$returnType];
        }elseif(post_string('stage')==='apply'){
            $saved=$_SESSION['bulk_preview']??null;unset($_SESSION['bulk_preview']);
            if(!is_array($saved)||time()-$saved['time']>1800||!hash_equals($saved['token'],post_string('token'))){throw new InvalidArgumentException('Подтверждение устарело. Выберите строки снова.');}
            $section=$saved['section'];$c=bulk_config($section);$user=bulk_authorize($c);
            if((int)$user['id']!==$saved['user']){throw new InvalidArgumentException('Сеанс изменился.');}
            $returnType=is_superadmin($user)?(int)($saved['returnType']??0):0;
            $scope=$saved['scope'];bulk_scope($section,$scope);$back=$c[1].(str_ends_with($c[1],'=')?$scope:($section==='blocks'&&$scope?'?type='.$scope:''));$action=$saved['action'];
            if(!in_array($action,$c[5],true)){throw new InvalidArgumentException('Недопустимая операция.');}
            $result=bulk_execute($section,$c,$scope,$action,$saved['ids'],$user,$saved['typeTokens']??[]);
        }else{throw new InvalidArgumentException('Неизвестное действие.');}
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
}catch(Throwable $e){unavailable($e);}
page_start('Массовая операция',true);
?>
<p><a href="<?= e(url($back)) ?>">Вернуться к списку</a></p>
<section class="panel"><h1>Массовая операция</h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if($preview!==null): ?>
<h2><?= e(bulk_actions()[$action]) ?> — <?= e($c[0]) ?></h2>
<p>Выбрано: <?= e(count($preview)) ?>. Проверьте список. <?php if($action==='delete'): ?>Удаление необратимо. <?php if($section==='blocks'): ?>Будут удалены блоки и все их размещения.<?php elseif($section==='block_placements'): ?>Будут удалены только выбранные размещения; блоки останутся в библиотеке.<?php elseif($section!=='materials'): ?>Используемые записи защищены.<?php endif; ?><?php endif; ?></p>
<?php if($section==='blocks'&&$scope): ?><p>Операция относится к общим блокам и затронет все их размещения, в том числе на страницах других типов.</p><?php endif; ?>
<ul><?php foreach($preview as $row): ?><li><?= e($row['label']) ?><?php if(!$row['allowed']): ?> — недоступно для этой операции<?php endif; ?></li><?php endforeach; ?></ul>
<?php if($section==='types'&&$action==='delete'): ?><p>Удаляются только типы без блокирующих зависимостей. Для каждого типа план проверяется повторно.</p><?php foreach($preview as $row): if(!isset($row['plan'])){continue;} ?><details><summary><?= e($row['label']) ?> — <?= $row['allowed']?'готов к удалению':'заблокирован' ?></summary><p><a href="<?= e(url('admin/type-delete.php?id='.$row['id'])) ?>">Открыть управление зависимостями</a></p><h3>Блокирующие зависимости</h3><?php render_type_deletion_rows($row['plan']['blockers']); ?><h3>Очистка при удалении</h3><?php render_type_deletion_rows($row['plan']['changes']); ?></details><?php endforeach; ?><?php endif; ?>
<?php if($section==='materials'&&$action==='delete'): ?><p>Все выбранные материалы удаляются одной транзакцией. Ссылки на них в полях других материалов удаляются автоматически.</p><?php render_material_deletion_references($incoming,$user); ?><?php else: ?><p>Операции выполняются по записям. При ошибке остальные могут быть обработаны; результат будет указан в отчёте.</p><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="stage" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>"><div class="form-actions"><button <?= $action==='delete'?'class="danger"':'' ?>><?= $section==='materials'&&$action==='delete'&&$incoming?'Удалить материалы и связанные ссылки':'Подтвердить' ?></button><a href="<?= e(url($back)) ?>">Отмена</a></div></form>
<?php endif; ?>
<?php if($result!==null): ?><p class="notice">Обработано: <?= e(count($result['done'])) ?>; не выполнено: <?= e(count($result['failed'])) ?>.</p>
<?php if($result['failed']): ?><ul><?php foreach($result['failed'] as $id=>$message): ?><li>№<?= e($id) ?> — <?= e($message) ?></li><?php endforeach; ?></ul><?php endif; ?><?php endif; ?>
<?php if($returnType&&content_type($returnType)): ?><p><a href="<?= e(url('admin/type-delete.php?id='.$returnType)) ?>">Вернуться к проверке удаления типа</a></p><?php endif; ?>
<p><a href="<?= e(url($back)) ?>">К списку</a></p></section>
<?php page_end(); ?>

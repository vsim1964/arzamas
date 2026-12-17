<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
$errorMessage='';$preview=null;$result=null;
try{
    $user=require_admin();if(!materials_ready()){redirect('admin/');}
    start_session();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            if(post_string('action')==='preview'){
                unset($_SESSION['materials_json_preview']);
                $file=$_FILES['materials_json']??null;
                if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||
                    !is_uploaded_file($file['tmp_name'])||($file['size']??0)>MATERIAL_JSON_BYTES){throw new InvalidArgumentException('Выберите JSON-файл до 4 МиБ. Проверьте лимит PHP.');}
                $raw=file_get_contents($file['tmp_name'],false,null,0,MATERIAL_JSON_BYTES+1);
                if($raw===false){throw new InvalidArgumentException('Не удалось прочитать файл.');}
                $input=material_json_decode($raw,date('Y-m-d'));$preview=material_json_preview(database(),$input);
                $token=bin2hex(random_bytes(32));
                $_SESSION['materials_json_preview']=['input'=>$input,'hash'=>$preview['hash'],'token'=>$token,'time'=>time(),'user'=>(int)$user['id']];
            }elseif(post_string('action')==='apply'){
                $saved=$_SESSION['materials_json_preview']??null;unset($_SESSION['materials_json_preview']);
                if(!is_array($saved)||$saved['user']!==(int)$user['id']||time()-$saved['time']>1800||!hash_equals($saved['token'],post_string('token'))){throw new InvalidArgumentException('Предпросмотр устарел. Загрузите файл снова.');}
                $result=material_json_apply(database(),$saved['input'],$saved['hash'],(int)$user['id']);
            }else{throw new InvalidArgumentException('Неизвестное действие.');}
        }catch(InvalidArgumentException $e){$errorMessage=$e->getMessage();}
        catch(PDOException $e){error_log('CMS material import: '.$e->getCode());$errorMessage='Ошибка базы данных. Импорт отменён, изменения не сохранены.';}
    }
}catch(Throwable $e){unavailable($e);}
page_start('Импорт материалов',true);
function material_import_summary(array $r): string {
    return 'Новые материалы: '.$r['new'].'; существующие (пропустить): '.$r['skipped'].'; заполненные поля: '.$r['fields'].'; назначения терминов: '.$r['terms'].'; ссылки: '.$r['references'].'.';
}
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a></p>
<section class="panel"><h1>Импорт JSON</h1><p>Новые материалы сохраняются как черновики. Существующие ключи пропускаются без перезаписи. Типы, поля и словари должны быть настроены заранее. Все ссылки должны вести на существующие материалы с ключами или материалы этого пакета.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($result!==null): ?><p class="notice">Импорт завершён. <?= e(material_import_summary($result)) ?> <a href="<?= e(url('admin/materials.php?status=draft')) ?>">Перейти к черновикам</a></p><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
<label for="materials_json">JSON-файл (до 4 МиБ)</label><input type="file" id="materials_json" name="materials_json" accept=".json,application/json" required>
<div class="form-actions"><button>Предварительный просмотр</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section>
<?php if($preview!==null): ?><section class="panel"><h2>Предварительный просмотр</h2><p><?= e(material_import_summary($preview)) ?></p>
<?php foreach($input as $key=>$r): $p=$preview['rows'][$key]; ?>
<h3><?= e($r['data']['title']) ?></h3><p><code><?= e($key) ?></code> · <?= e($r['type']) ?> · <?= $p['existing']===null?'Создать черновик':'Пропустить существующий материал' ?></p>
<?php if($p['existing']===null): ?><p>Дата: <?= e($r['data']['material_date']) ?>; поля: <?= e(count($p['values'])+count($p['refs'])) ?>; термины: <?= e(count($p['terms'])) ?>; ссылки: <?= e(array_sum(array_map('count',$p['refs']))) ?>.</p>
<details><summary>Текст материала</summary><div class="article-body"><?= e($r['data']['body']) ?></div></details><?php endif; ?>
<?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>"><div class="form-actions"><button>Подтвердить импорт</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section><?php endif; ?>
<?php page_end(); ?>

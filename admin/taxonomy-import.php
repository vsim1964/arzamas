<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/taxonomy/exchange.php';
$errorMessage='';$preview=null;$result=null;
try{
    require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
    start_session();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            $action=post_string('action');
            if($action==='preview'){
                unset($_SESSION['taxonomy_json_preview']);
                $file=$_FILES['taxonomy_json']??null;
                if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||
                   !is_uploaded_file($file['tmp_name'])||($file['size']??0)>TAXONOMY_JSON_BYTES){
                    throw new InvalidArgumentException('Выберите JSON-файл размером до 2 МБ. Проверьте также лимит загрузки PHP.');
                }
                $raw=file_get_contents($file['tmp_name'],false,null,0,TAXONOMY_JSON_BYTES+1);
                if($raw===false){throw new InvalidArgumentException('Не удалось прочитать файл.');}
                $input=taxonomy_json_decode($raw);
                $preview=taxonomy_json_plan(database(),$input);
                $token=bin2hex(random_bytes(32));
                $_SESSION['taxonomy_json_preview']=['input'=>$input,'hash'=>$preview['hash'],'token'=>$token,'time'=>time()];
            }elseif($action==='apply'){
                $saved=$_SESSION['taxonomy_json_preview']??null;
                unset($_SESSION['taxonomy_json_preview']);
                if(!is_array($saved)||time()-$saved['time']>1800||!hash_equals($saved['token'],post_string('token'))){
                    throw new InvalidArgumentException('Предпросмотр устарел. Загрузите файл повторно.');
                }
                $result=taxonomy_json_apply(database(),$saved['input'],$saved['hash']);
            }else{throw new InvalidArgumentException('Неизвестное действие.');}
        }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
        catch(PDOException $error){error_log('CMS taxonomy import: '.$error->getCode());$errorMessage='Импорт отменён из-за ошибки базы данных. Изменения не сохранены.';}
    }
}catch(Throwable $error){unavailable($error);}
page_start('Импорт таксономии',true);
?>
<p><a href="<?= e(url('admin/taxonomy.php')) ?>">Таксономия</a></p>
<section class="panel"><h1>Импорт JSON</h1>
<p>Новые словари и термины будут добавлены. Существующие названия, описания, порядок, иерархия и связи не изменяются. Словари сопоставляются по системному имени, термины — по названию среди соседних терминов.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($result!==null): ?><p class="notice">Импорт завершён. Создано словарей: <?= e($result['new_vocabularies']) ?>; терминов: <?= e($result['new_terms']) ?>. Пропущено существующих словарей: <?= e($result['kept_vocabularies']) ?>; терминов: <?= e($result['kept_terms']) ?>. Различий в существующих данных: <?= e($result['differences']) ?>.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?>
<input type="hidden" name="action" value="preview">
<label for="taxonomy_json">Файл JSON (до 2 МБ)</label>
<input type="file" id="taxonomy_json" name="taxonomy_json" accept=".json,application/json" required>
<div class="form-actions"><button>Предварительный просмотр</button><a href="<?= e(url('admin/taxonomy.php')) ?>">Отмена</a></div></form>
</section>
<?php if($preview!==null): $counts=taxonomy_json_counts($preview); ?>
<section class="panel"><h2>Предварительный просмотр</h2>
<p>Будет создано словарей: <?= e($counts['new_vocabularies']) ?>; терминов: <?= e($counts['new_terms']) ?>. Уже существуют словари: <?= e($counts['kept_vocabularies']) ?>; термины: <?= e($counts['kept_terms']) ?>. Различий в существующих данных: <?= e($counts['differences']) ?> (сохраняются прежние значения).</p>
<?php foreach($preview['vocabularies'] as $v): ?>
<h3><?= e($v['name']) ?> (<?= e($v['slug']) ?>)</h3>
<p><?= $v['id']===null?'Создать словарь':($v['different']?'Сохранить существующий словарь — есть различия':'Сохранить существующий словарь') ?></p>
<?php if($v['terms']): ?><div class="table-wrap"><table><thead><tr><th>Термин</th><th>Порядок</th><th>Действие</th></tr></thead><tbody>
<?php foreach($v['terms'] as $t): ?><tr><td><?= e(str_repeat('— ',$t['depth']).$t['name']) ?></td><td><?= e($t['weight']) ?></td><td><?= $t['id']===null?'Создать':($t['different']?'Пропустить — есть различия':'Пропустить — уже существует') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
<?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>">
<div class="form-actions"><button>Подтвердить импорт</button><a href="<?= e(url('admin/taxonomy.php')) ?>">Отмена</a></div></form>
</section><?php endif; ?>
<?php page_end(); ?>

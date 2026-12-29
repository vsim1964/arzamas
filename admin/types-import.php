<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/types/exchange.php';
$errorMessage='';$preview=null;$result=null;
try{
    require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
    start_session();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            $action=post_string('action');
            if($action==='preview'){
                unset($_SESSION['types_json_preview']);
                $file=$_FILES['types_json']??null;
                if(!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||
                   !is_uploaded_file($file['tmp_name'])||($file['size']??0)>TYPE_JSON_BYTES){
                    throw new InvalidArgumentException('Выберите JSON-файл до 2 МиБ. Проверьте лимит загрузки PHP.');
                }
                $raw=file_get_contents($file['tmp_name'],false,null,0,TYPE_JSON_BYTES+1);
                if($raw===false){throw new InvalidArgumentException('Не удалось прочитать файл.');}
                $input=type_json_decode($raw);
                $preview=type_json_preview(database(),$input);
                $token=bin2hex(random_bytes(32));
                $_SESSION['types_json_preview']=['input'=>$input,'hash'=>$preview['hash'],'token'=>$token,'time'=>time()];
            }elseif($action==='apply'){
                $saved=$_SESSION['types_json_preview']??null;unset($_SESSION['types_json_preview']);
                if(!is_array($saved)||time()-$saved['time']>1800||!hash_equals($saved['token'],post_string('token'))){
                    throw new InvalidArgumentException('Предпросмотр устарел. Загрузите файл повторно.');
                }
                $result=type_json_apply(database(),$saved['input'],$saved['hash']);
            }else{throw new InvalidArgumentException('Неизвестное действие.');}
        }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
        catch(PDOException $error){error_log('CMS type import: '.$error->getCode());$errorMessage='Импорт отменён из-за ошибки базы данных. Изменения не сохранены.';}
    }
}catch(Throwable $error){unavailable($error);}
page_start('Импорт типов материалов',true);
function type_import_summary(array $c): string {
    return 'Новые типы: '.$c['types_new'].'; существующие: '.$c['types_kept'].'; новые поля: '.$c['fields_new'].'; существующие: '.$c['fields_kept'].'; новые подключения словарей: '.$c['bindings_new'].'; существующие: '.$c['bindings_kept'].'; различия настроек: '.$c['differences'].'.';
}
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p>
<section class="panel"><h1>Импорт JSON</h1>
<p>Сопоставление по системным именам. Создаются отсутствующие типы, поля и подключения словарей; существующие настройки и материалы не перезаписываются. Словари должны быть предварительно импортированы.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($result!==null): ?><p class="notice">Импорт завершён. <?= e(type_import_summary($result)) ?></p><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
<label for="types_json">Файл JSON (до 2 МиБ)</label><input type="file" id="types_json" name="types_json" accept=".json,application/json" required>
<div class="form-actions"><button>Предварительный просмотр</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form></section>
<?php if($preview!==null): ?>
<section class="panel"><h2>Предварительный просмотр</h2><p><?= e(type_import_summary($preview['counts'])) ?></p>
<p>Различия в изменяемых настройках не перезаписываются. Новые обязательные поля могут потребовать заполнения при следующем редактировании старого материала.</p>
<?php if(!empty($input['@common'])): ?><h3>Общие поля</h3><ul><?php foreach($input['@common'] as $key=>$d): ?><li><?= e($d['label']) ?> — <?= $preview['common'][$key]?'Создать':'Сохранить существующее' ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php foreach($input as $name=>$row): if($name==='@common'){continue;}$p=$preview['types'][$name]; ?>
<h3><?= e($row['label']) ?> (<?= e($name) ?>)</h3>
<p><?= $p['id']===null?'Создать тип':($p['different']?'Сохранить существующий тип — есть различия':'Сохранить существующий тип') ?></p>
<?php if($row['fields']): ?><div class="table-wrap"><table><thead><tr><th>Поле</th><th>Системное имя</th><th>Вид / связь</th><th>Обязательное</th><th>Порядок</th><th>Действие</th></tr></thead><tbody>
<?php foreach($row['fields'] as $key=>$f): $state=$p['fields'][$key]; ?>
<tr><td><?= e($f['label']) ?></td><td><code><?= e($key) ?></code></td><td><?= e(field_types()[$f['field_type']]) ?><?= $f['target_type']!==null?' → '.e($f['target_type']).($f['multiple']?' (несколько)':' (одна)'):'' ?></td><td><?= $f['required']?'Да':'Нет' ?></td><td><?= e($f['weight']) ?></td><td><?= $state['new']?'Создать':($state['different']?'Сохранить прежнее — есть различия':'Уже существует') ?></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
<?php if($p['vocabularies']): ?><p>Словари: <?php foreach($p['vocabularies'] as $v=>$new): ?><?= e($v) ?> (<?= $new?'подключить':'уже подключён' ?>); <?php endforeach; ?></p><?php endif; ?>
<?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>"><div class="form-actions"><button>Подтвердить импорт</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form></section><?php endif; ?>
<?php page_end(); ?>

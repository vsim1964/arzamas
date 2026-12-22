<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
$errorMessage='';$preview=null;$result=null;$fileReport=[];
try{
    $user=require_admin();if(!materials_ready()){redirect('admin/');}
    start_session();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        try{
            if(!$_POST&&!$_FILES){throw new InvalidArgumentException('Пакет не получен. Проверьте ограничение PHP post_max_size.');}
            verify_csrf();
            if(post_string('action')==='preview'){
                unset($_SESSION['materials_json_preview']);
                $expected=post_string('file_count','1');
                if(!ctype_digit($expected)){throw new InvalidArgumentException('Некорректное количество файлов.');}
                $upload=$_FILES['materials_json']??null;
                $names=$upload['name']??[];
                if(is_array($names)&&count($names)===1&&str_ends_with(strtolower((string)$names[0]),'.zip')){
                    $file=$upload['tmp_name'][0]??'';
                    if((int)$expected!==1||($upload['error'][0]??null)!==UPLOAD_ERR_OK||!is_string($file)||!is_uploaded_file($file)||
                       ($upload['size'][0]??0)<1||($upload['size'][0]??0)>MATERIAL_JSON_BYTES+MATERIAL_MEDIA_BYTES+1048576){
                        throw new InvalidArgumentException('Не удалось загрузить ZIP материалов. Проверьте ограничения PHP.');
                    }
                    $batch=material_archive_read($file,date('Y-m-d'));
                }else{
                $uploads=material_json_upload_list($_FILES['materials_json']??null,(int)$expected);
                $files=[];
                foreach($uploads as $i=>$file){
                    if(!is_uploaded_file($file['tmp_name'])){throw new InvalidArgumentException('Файл №'.($i+1).': не удалось получить загруженный файл.');}
                    $raw=file_get_contents($file['tmp_name'],false,null,0,MATERIAL_JSON_BYTES+1);
                    if($raw===false||strlen($raw)!==$file['size']){throw new InvalidArgumentException('Файл №'.($i+1).': не удалось прочитать файл полностью.');}
                    $files[]=['name'=>$file['name'],'raw'=>$raw];
                }
                $batch=material_json_batch($files,date('Y-m-d'));unset($files,$raw);
                }
                $input=$batch['input'];
                $preview=material_json_preview(database(),$input,$batch['sources']);
                $fileReport=material_json_batch_report($batch['files'],$preview);
                $token=bin2hex(random_bytes(32));
                $_SESSION['materials_json_preview']=['batch'=>$batch,'hash'=>$preview['hash'],'token'=>$token,'time'=>time(),'user'=>(int)$user['id']];
            }elseif(post_string('action')==='apply'){
                $saved=$_SESSION['materials_json_preview']??null;unset($_SESSION['materials_json_preview']);
                if(!is_array($saved)||!isset($saved['batch'])||$saved['user']!==(int)$user['id']||time()-$saved['time']>1800||!hash_equals($saved['token'],post_string('token'))){throw new InvalidArgumentException('Предпросмотр устарел. Загрузите файл снова.');}
                $batch=$saved['batch'];
                $result=material_json_apply(database(),$batch['input'],$saved['hash'],(int)$user['id'],$batch['sources']);
                $fileReport=material_json_batch_report($batch['files'],$result);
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
<section class="panel"><h1>Импорт JSON и ZIP</h1><p>ZIP материалов восстанавливает обложки, боковые и встроенные изображения. JSON со ссылками сохраняет гиперссылки без скачивания. Новые материалы сохраняются как черновики. Существующие ключи пропускаются без перезаписи. Типы, поля и словари должны быть настроены заранее. Все выбранные файлы составляют единый пакет: связи могут вести на материалы из любого файла. При ошибке весь импорт отменяется.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($result!==null): ?><p class="notice">Импорт завершён. <?= e(material_import_summary($result)) ?> <a href="<?= e(url('admin/materials.php?status=draft')) ?>">Перейти к черновикам</a></p><?php endif; ?>
<form method="post" enctype="multipart/form-data"><?= csrf_field() ?><input type="hidden" name="action" value="preview">
<label for="materials_json">JSON (до 10 файлов, каждый до 16 МиБ; всего до 32 МиБ и 5000 материалов) или один ZIP (до 49 МиБ)</label>
<input type="file" id="materials_json" name="materials_json[]" accept=".json,.zip,application/json,application/zip" multiple required>
<input type="hidden" name="file_count" id="materials_file_count" value="1">
<p id="materials_file_status" aria-live="polite">Выберите один или несколько файлов. Для выбора нескольких файлов используйте Ctrl или Shift.</p>
<noscript><p>Для выбора нескольких файлов требуется JavaScript. Одиночный импорт доступен без него.</p></noscript>
<div class="form-actions"><button>Предварительный просмотр</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section>
<?php if($fileReport): ?><section class="panel"><h2><?= $result!==null?'Итог по файлам':'Проверка файлов' ?></h2>
<p>Файлов: <?= e(count($fileReport)) ?>.</p>
<?php foreach($fileReport as $file): ?><h3><?= e($file['label']) ?></h3><p><?= e(material_import_summary($file)) ?></p><?php endforeach; ?>
</section><?php endif; ?>
<?php if($preview!==null): ?><section class="panel"><h2>Предварительный просмотр</h2><p><?= e(material_import_summary($preview)) ?></p>
<?php foreach($input as $key=>$r): $p=$preview['rows'][$key]; ?>
<h3><?= e($r['data']['title']) ?></h3><p><code><?= e($key) ?></code> · <?= e($batch['sources'][$key]) ?> · <?= e($r['type']) ?> · <?= $p['existing']===null?'Создать черновик':'Пропустить существующий материал' ?></p>
<?php if($p['existing']===null): ?><p>Дата: <?= e($r['data']['material_date']) ?>; поля: <?= e(count($p['values'])+count($p['refs'])) ?>; термины: <?= e(count($p['terms'])) ?>; ссылки: <?= e(array_sum(array_map('count',$p['refs']))) ?>; файлов изображений: <?= e(count($r['media']??[])) ?>.</p>
<details><summary>Текст материала</summary><div class="article-body"><?= e($r['data']['body']) ?></div></details><?php endif; ?>
<?php endforeach; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="apply"><input type="hidden" name="token" value="<?= e($token) ?>"><div class="form-actions"><button>Подтвердить импорт</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section><?php endif; ?>
<script src="<?= e(url('assets/js/materials-import.js')) ?>" defer></script>
<?php page_end(); ?>

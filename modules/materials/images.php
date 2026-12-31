<?php
declare(strict_types=1);

require_once __DIR__.'/../../core/storage.php';

function image_path(string $name): ?string
{
    return storage_image_path(CMS_ROOT,$name);
}

function save_image(array $file,bool $original=false,?array &$report=null): ?string
{
    $image=image_uploaded_raster($file);
    if($image===null){return null;}
    $options=image_optimization_settings(site_settings());
    if($original){$options['enabled']=false;}
    $result=image_optimized_raster($image,$options);
    $report=['originalBytes'=>strlen($image['raw']),'bytes'=>strlen($result['raw']),'notice'=>$result['notice']];
    return image_store_raster($result);
}

function image_store_raster(array $result): string
{
    $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'];
    $name=bin2hex(random_bytes(16)).'.'.$types[$result['mime']];
    if(!storage_protected_directory(storage_upload_directory(CMS_ROOT))){throw new InvalidArgumentException('Не найден защищённый каталог site/uploads.');}
    if(file_exists(CMS_ROOT.'/uploads/'.$name)||is_link(CMS_ROOT.'/uploads/'.$name)){throw new RuntimeException('Совпадение имён изображений. Повторите загрузку.');}
    $path=storage_upload_directory(CMS_ROOT).'/'.$name;
    $stream=@fopen($path,'xb');
    if(!$stream){throw new InvalidArgumentException('Не удалось сохранить изображение. Проверьте папку site/uploads.');}
    try{
        if(fwrite($stream,$result['raw'])!==strlen($result['raw'])){throw new InvalidArgumentException('Не удалось записать изображение.');}
    }catch(Throwable $error){fclose($stream);@unlink($path);throw $error;}
    fclose($stream);
    return $name;
}

function remove_image(?string $name): void
{
    $path = $name === null ? null : image_path($name);
    if($path&&is_file($path)&&function_exists('installed')&&installed()){
        // Images adopted by a reusable block must not disappear when an old owner is edited.
        try{
            if(materials_ready()){
                $q=database()->prepare("SELECT 1 FROM cms_blocks WHERE kind='image_block' AND body=? LIMIT 1");$q->execute([$name]);
                if($q->fetchColumn()){return;}
            }
        }catch(Throwable $e){error_log('CMS: could not verify image references');return;}
    }
    if ($path && is_file($path) && !@unlink($path)) {
        error_log('CMS: could not remove unused image');
    }
}

function material_sidebar_image(int $id): ?string
{
    if(!$id){return null;}
    $q=database()->prepare('SELECT image_name FROM cms_material_sidebar WHERE material_id=?');
    $q->execute([$id]);$name=$q->fetchColumn();
    return $name===false?null:(string)$name;
}
function material_sidebar_save(PDO $pdo,int $id,?string $name): void
{
    if($name===null){$pdo->prepare('DELETE FROM cms_material_sidebar WHERE material_id=?')->execute([$id]);return;}
    if(!image_path($name)){throw new InvalidArgumentException('Недопустимое боковое изображение.');}
    $pdo->prepare('INSERT INTO cms_material_sidebar(material_id,image_name) VALUES(?,?) ON DUPLICATE KEY UPDATE image_name=VALUES(image_name)')->execute([$id,$name]);
}

function image_report_flash(array $reports): void
{
    $messages=[];
    foreach($reports as $label=>$r){
        if(!is_array($r)){continue;}
        $messages[]=$label.': '.ceil($r['originalBytes']/1024).' КБ → '.ceil($r['bytes']/1024).' КБ. '.$r['notice'];
    }
    if($messages){start_session();$_SESSION['image_report']=$messages;}
}
function image_report_render(): void
{
    if(session_status()!==PHP_SESSION_ACTIVE){return;}
    $messages=$_SESSION['image_report']??[];unset($_SESSION['image_report']);
    foreach($messages as $message){echo '<p class="notice">'.e($message).'</p>';}
}

// Explicit editor operation: generate a new file and leave the original intact.
function reoptimize_existing_image(string $name,?array &$report): ?string
{
    $path=image_path($name);
    if(!$path||!is_file($path)||is_link($path)||!storage_protected_directory(dirname($path))){throw new InvalidArgumentException('Исходное изображение отсутствует или не защищено.');}
    $size=filesize($path);
    if(!$size||$size>5*1024*1024){throw new InvalidArgumentException('Исходный файл превышает допустимый размер.');}
    $raw=file_get_contents($path);$info=is_string($raw)?@getimagesizefromstring($raw):false;
    $expected=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'][pathinfo($name,PATHINFO_EXTENSION)]??'';
    if(!$info||($info['mime']??'')!==$expected||max($info[0],$info[1])>10000){throw new InvalidArgumentException('Исходное изображение повреждено.');}
    $options=image_optimization_settings(site_settings());$options['enabled']=true;
    $result=image_optimized_raster(['raw'=>$raw,'mime'=>$expected,'width'=>$info[0],'height'=>$info[1],'path'=>$path],$options);
    $report=['originalBytes'=>strlen($raw),'bytes'=>strlen($result['raw']),'notice'=>$result['notice']];
    if($result['mime']===$expected&&strlen($result['raw'])>=strlen($raw)){
        $report['bytes']=strlen($raw);$report['notice']='Оставлен исходный файл: уменьшения объёма нет.';return null;
    }
    $report['notice'].=' Прежний файл сохранён: '.$name;
    return image_store_raster($result);
}

<?php
declare(strict_types=1);

require_once __DIR__."/core-migrations.php";

// Reversible updates. The journal contains the previous bytes of every
// changed file, and is completed before any live file is changed.
function core_update_location(string $root,string $path,bool $mkdir=false): string
{
    if(!update_core_path($path)){throw new InvalidArgumentException('Запрещённый путь ядра.');}
    $root=realpath($root);
    if($root===false){throw new RuntimeException('Корень CMS недоступен.');}
    $parts=explode('/',$path);$last=array_pop($parts);$current=$root;
    foreach($parts as $part){
        $current.='/'.$part;
        if(is_link($current)){throw new RuntimeException('Ссылки в пути ядра запрещены.');}
        if(!file_exists($current)){
            if(!$mkdir){continue;}
            if(!mkdir($current,0755)){throw new RuntimeException('Не удалось создать каталог ядра.');}
        }
        $actual=realpath($current);
        $normal=static fn($p)=>str_replace('\\','/',$p);
        $expected=$normal($current);
        if(!is_dir($current)||$actual===false||
           (DIRECTORY_SEPARATOR==='\\'?strcasecmp($normal($actual),$expected)!==0:$normal($actual)!==$expected)){
            throw new RuntimeException('Небезопасный каталог ядра.');
        }
    }
    $dest=$current.'/'.$last;
    if(is_link($dest)||(file_exists($dest)&&!is_file($dest))){throw new RuntimeException('Небезопасный файл ядра.');}
    return $dest;
}

// Detect common shared-hosting permission/mount problems before any live
// file is replaced. Do not make the core world-writable to pass this check.
function core_update_check_destination(string $dest,string $base,string $path): void
{
    $parent=dirname($dest);
    while(!is_dir($parent)){
        $next=dirname($parent);
        if($next===$parent){throw new InvalidArgumentException('Недоступен каталог: '.$path);}
        $parent=$next;
    }
    if(!is_writable($parent)||(is_file($dest)&&!is_writable($dest))){
        throw new InvalidArgumentException('Нет необходимых прав записи: '.$path.'. Проверьте владельца и права в панели хостинга.');
    }
    $a=stat($parent);$b=stat($base);
    if($a===false||$b===false||$a['dev']!==$b['dev']){
        throw new InvalidArgumentException('Каталог журнала и файлы ядра должны находиться на одной файловой системе: '.$path);
    }
}

function core_update_store(string $path,string $data): void
{
    $h=fopen($path,'xb');
    if(!$h){throw new RuntimeException('Не удалось создать файл обновления.');}
    try{
        $offset=0;$length=strlen($data);
        while($offset<$length){
            $n=fwrite($h,substr($data,$offset,1048576));
            if($n===false||$n===0){throw new RuntimeException('Не удалось записать файл обновления.');}
            $offset+=$n;
        }
        if(!fflush($h)||(function_exists('fsync')&&!fsync($h))){throw new RuntimeException('Не удалось сохранить файл обновления.');}
    }finally{fclose($h);}
    if(!hash_equals(hash('sha256',$data),(string)hash_file('sha256',$path))){throw new RuntimeException('Файл обновления не прошёл проверку.');}
}
function core_update_read(string $path): string
{
    if(!is_file($path)||is_link($path)||filesize($path)>UPDATE_PACKAGE_MAX_FILE){throw new RuntimeException('Недоступен файл ядра.');}
    $data=file_get_contents($path);
    if($data===false){throw new RuntimeException('Не удалось прочитать файл.');}
    return $data;
}
function core_update_matches(string $data,string $hash): bool
{
    if(hash_equals($hash,hash('sha256',$data))){return true;}
    // Git on Windows may have checked out tracked text files with CRLF.
    return !str_contains($data,"\0")&&hash_equals($hash,hash('sha256',str_replace("\r\n","\n",$data)));
}
function core_update_replace(string $job,string $dest,string $bytes,int $mode): void
{
    $tmp=$job.'/write-'.bin2hex(random_bytes(8));
    try{
        core_update_store($tmp,$bytes);
        if(DIRECTORY_SEPARATOR!=='\\'&&!chmod($tmp,$mode&0777)){throw new RuntimeException('Не удалось установить права файла.');}
        if(!rename($tmp,$dest)){throw new RuntimeException('Не удалось заменить файл ядра.');}
        clearstatcache(true,$dest);
        if(!hash_equals(hash('sha256',$bytes),(string)hash_file('sha256',$dest))){throw new RuntimeException('Новый файл не прошёл проверку.');}
        if(function_exists('opcache_invalidate')){@opcache_invalidate($dest,true);}
    }finally{if(is_file($tmp)){@unlink($tmp);}}
}

function core_update_journal_root(string $root): string
{
    $base=$root.'/site/config';
    if(is_link($root.'/site')||!storage_protected_directory($base)||!is_writable($base)){
        throw new InvalidArgumentException('Защищённый каталог site/config недоступен для записи.');
    }
    return $base;
}
function core_update_rollback(string $root,string $job,array $records): void
{
    foreach(array_reverse($records) as $r){
        $dest=core_update_location($root,$r['path'],isset($r['old']));
        if(isset($r['old'])){
            $old=core_update_read($job.'/'.$r['old']);
            if(!hash_equals($r['old_hash'],hash('sha256',$old))){throw new RuntimeException('Резервный файл повреждён.');}
            if(is_file($dest)&&hash_equals($r['old_hash'],(string)hash_file('sha256',$dest))){continue;}
            if(is_file($dest)&&(!isset($r['new_hash'])||!hash_equals($r['new_hash'],(string)hash_file('sha256',$dest)))){
                throw new RuntimeException('Файл изменён вне журнала; требуется ручное восстановление.');
            }
            core_update_replace($job,$dest,$old,$r['mode']);
        }elseif(is_file($dest)){
            if(!isset($r['new_hash'])||!hash_equals($r['new_hash'],(string)hash_file('sha256',$dest))||!unlink($dest)){
                throw new RuntimeException('Не удалось безопасно удалить новый файл при откате.');
            }
        }
        if(function_exists('opcache_invalidate')){@opcache_invalidate($dest,true);}
    }
}
// Read-only preflight, repeated under the exclusive lock during installation.
function core_update_preflight_files(string $root,array $m): void
{
    $base=core_update_journal_root($root);
    if(!is_array($m['source_files']??null)||count($m['source_files'])>UPDATE_PACKAGE_MAX_ENTRIES){
        throw new InvalidArgumentException('Нет контрольных сумм исходного ядра.');
    }
    foreach(array_merge(array_keys($m['files']),$m['delete']) as $p){
        $dest=core_update_location($root,$p);$old=is_file($dest)?core_update_read($dest):null;
        if($old!==null&&isset($m['files'][$p])&&core_update_matches($old,$m['files'][$p])){continue;}
        if($old!==null&&(!is_string($m['source_files'][$p]??null)||!core_update_matches($old,$m['source_files'][$p]))){
            throw new InvalidArgumentException('Изменённый или неизвестный файл: '.$p.'. Обновление не начато.');
        }
        if($old===null&&isset($m['source_files'][$p])){throw new InvalidArgumentException('Отсутствует исходный файл: '.$p);}
        if($old!==null||isset($m['files'][$p])){core_update_check_destination($dest,$base,$p);}
    }
}
function core_update_install(string $root,string $file,string $hash,string $version,int $schema,?callable $afterChange=null,?PDO $pdo=null,?callable $backup=null): array
{
    $info=update_package_inspect($file,$hash,$version,$schema,true);$m=$info['manifest'];
    if($m['to_schema']!==$schema&&(!$pdo||!$backup)){throw new InvalidArgumentException('Для миграции необходимы подключение к БД и резервная копия.');}
    if(!is_array($m['source_files']??null)||count($m['source_files'])>UPDATE_PACKAGE_MAX_ENTRIES){
        throw new InvalidArgumentException('Нет контрольных сумм исходного ядра. Пересоберите ZIP.');
    }
    foreach($m['source_files'] as $p=>$h){
        if(!is_string($p)||!update_core_path($p)||!is_string($h)||!preg_match('/\A[a-f0-9]{64}\z/D',$h)){
            throw new InvalidArgumentException('Некорректный список исходных файлов.');
        }
    }
    foreach($m['delete'] as $p){if(!isset($m['source_files'][$p])){throw new InvalidArgumentException('Удаление неизвестного исходного файла запрещено.');}}
    foreach(['core/update-lock.php','modules/site/core-installer.php','tools/recover-core-update.php'] as $p){
        if(!isset($m['files'][$p])){throw new InvalidArgumentException('Пакет не сохраняет установщик и механизм восстановления.');}
    }
    if(ini_get('opcache.enable')&&ini_get('opcache.validate_timestamps')==='0'){
        throw new InvalidArgumentException('Включите opcache.validate_timestamps перед обновлением.');
    }
    $base=core_update_journal_root($root);$marker=$base.'/.core-update-pending';
    if(file_exists($marker)||is_link($marker)){throw new RuntimeException('Сначала завершите восстановление прежнего обновления.');}
    $id='.core-update-'.bin2hex(random_bytes(16));$job=$base.'/'.$id;
    $records=[];$pending=false;$created=false;$db=null;$dbLock=null;$backupName=null;$zip=new ZipArchive();
    if($zip->open($file,ZipArchive::RDONLY)!==true){throw new RuntimeException('Не удалось повторно открыть ZIP.');}
    try{
        $plans=core_migration_package($zip,$m);
        if($pdo!==null){
            $dbLock=core_migration_lock($pdo);
            core_migration_preflight($pdo,$plans,$schema);
        }
        if($plans){
            if(!isset($m['files']['modules/site/core-migrations.php'])){throw new InvalidArgumentException('Пакет не сохраняет механизм отката миграций.');}
            $db=['identity'=>core_migration_identity($root,$pdo),'from'=>$schema,'to'=>$m['to_schema'],'plans'=>$plans];
        }
        if(!mkdir($job,0700)){throw new RuntimeException('Не удалось создать журнал обновления.');}
        $created=true;
        // Verify the target bootstrap before modifying the installation.
        $bootstrap=$zip->getFromName('core/core/bootstrap.php');
        if(!is_string($bootstrap)||
           !preg_match("/^const CMS_VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';/m",$bootstrap,$v)||$v[1]!==$m['to']||
           !preg_match('/^const CMS_SCHEMA_VERSION = ([0-9]+);/m',$bootstrap,$s)||(int)$s[1]!==$m['to_schema']||
           !str_contains($bootstrap,'core_update_guard(')){
            throw new InvalidArgumentException('Версия или защита целевого ядра не соответствует пакету.');
        }
        $paths=array_merge(array_keys($m['files']),$m['delete']);$bytes=0;
        foreach($paths as $p){
            $dest=core_update_location($root,$p);$exists=is_file($dest);$old=$exists?core_update_read($dest):null;
            $new=null;
            if(isset($m['files'][$p])){
                $new=$zip->getFromName('core/'.$p,UPDATE_PACKAGE_MAX_FILE+1);
                if(!is_string($new)||!hash_equals($m['files'][$p],hash('sha256',$new))){throw new RuntimeException('Повторная проверка файла не пройдена.');}
            }
            if($old!==null&&$new!==null&&core_update_matches($old,$m['files'][$p])){continue;}
            if($old!==null&&(!isset($m['source_files'][$p])||!core_update_matches($old,$m['source_files'][$p]))){
                throw new InvalidArgumentException('Изменённый или неизвестный файл: '.$p.'. Обновление не начато.');
            }
            if($old===null&&isset($m['source_files'][$p])){throw new InvalidArgumentException('Отсутствует исходный файл: '.$p);}
            if($old===null&&$new===null){continue;}
            core_update_check_destination($dest,$base,$p);
            $i=count($records);$mode=$exists?(int)fileperms($dest):0644;
            $r=['path'=>$p,'mode'=>$mode];
            if($old!==null){$r['old']='old-'.$i;$r['old_hash']=hash('sha256',$old);core_update_store($job.'/'.$r['old'],$old);}
            if($new!==null){$r['new']='new-'.$i;$r['new_hash']=hash('sha256',$new);core_update_store($job.'/'.$r['new'],$new);}
            $bytes+=strlen($old??'')+strlen($new??'');
            if($bytes>2*UPDATE_PACKAGE_MAX_TOTAL){throw new RuntimeException('Превышен лимит журнала.');}
            $records[]=$r;
        }
        if($backup!==null){
            $data=$backup();
            $backupName='cms-backup-before-'.$version.'-'.gmdate('Ymd-His').'-'.substr($id,-8).'.json';
            core_update_store($job.'/snapshot.json',$data);
            unset($data);
            if(!function_exists('backup_read')){throw new RuntimeException('Проверка резервной копии недоступна.');}
            backup_read($job.'/snapshot.json');
            if(!rename($job.'/snapshot.json',$base.'/'.$backupName)){throw new RuntimeException('Не удалось сохранить резервную копию.');}
        }
        core_update_store($job.'/journal.json',json_encode(['records'=>$records,'from'=>$version,'to'=>$m['to'],'db'=>$db,'backup'=>$backupName],JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));
        // A durable marker keeps the web site closed after an interrupted update.
        core_update_store($job.'/pending',$id);
        if(!rename($job.'/pending',$marker)){throw new RuntimeException('Не удалось установить маркер обновления.');}
        $pending=true;
        foreach($records as $r){
            $dest=core_update_location($root,$r['path'],isset($r['new']));
            if(isset($r['new'])){
                $new=core_update_read($job.'/'.$r['new']);
                if(!hash_equals($r['new_hash'],hash('sha256',$new))){throw new RuntimeException('Повреждён подготовленный файл.');}
                core_update_replace($job,$dest,$new,$r['mode']);
            }elseif(!unlink($dest)){throw new RuntimeException('Не удалось удалить устаревший файл.');}
            if($afterChange!==null){$afterChange($r['path']);}
        }
        if($plans){
            core_migration_apply($pdo,$plans,$afterChange);
            if(core_migration_version($pdo)!==$m['to_schema']){throw new RuntimeException('Миграция не завершена.');}
        }
        if(!unlink($marker)){throw new RuntimeException('Не удалось снять маркер обновления.');}
        $pending=false;
        return ['from'=>$version,'to'=>$m['to'],'journal'=>$id,'changed'=>count($records),'backup'=>$backupName];
    }catch(Throwable $e){
        if($pending){
            try{
                if($db!==null){core_migration_rollback($root,$pdo,$db);}
                core_update_rollback($root,$job,$records);
                if(!unlink($marker)){throw new RuntimeException('Не удалось снять маркер восстановления.');}
            }catch(Throwable $rollback){
                error_log('Core rollback: '.get_class($rollback));
                throw new RuntimeException('Откат не завершён. Сайт заблокирован; используйте tools/recover-core-update.php.');
            }
        }
        // No live file was replaced, or rollback completed. Discard only the
        // private staging directory created by this operation. Keep pending
        // recovery journals intact if rollback failed.
        if($created&&!file_exists($marker)&&!is_link($marker)){
            foreach(scandir($job)?:[] as $name){
                if($name!=='.'&&$name!=='..'&&is_file($job.'/'.$name)&&!is_link($job.'/'.$name)){@unlink($job.'/'.$name);}
            }
            @rmdir($job);
        }
        throw $e;
    }finally{$zip->close();if($dbLock!==null){try{core_migration_unlock($pdo,$dbLock);}catch(Throwable $e){error_log('Core update database lock release failed.');}}}
}

<?php
declare(strict_types=1);

// Theme archives contain trusted executable code. Validation never executes it.
const THEME_PACKAGE_LIMIT=33554432;
function theme_package_key(string $key): bool
{
    return valid_machine_name($key)&&!in_array($key,['base','classic','dark','modern'],true)&&!preg_match('/\A(?:con|prn|aux|nul|com[1-9]|lpt[1-9])\z/iD',$key);
}
function theme_package_segment(string $part): bool
{
    return preg_match('/\A[A-Za-z0-9_-]{1,80}\z/D',$part)===1&&!preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])\z/iD',$part);
}
function theme_package_relative(string $path,bool $directory=false): bool
{
    if(strlen($path)>220){return false;}
    $parts=explode('/',$path);
    if(count($parts)>8){return false;}
    if(!$directory){
        $name=array_pop($parts);
        if(!preg_match('/\A([A-Za-z0-9_-]{1,80})\.(php|json|css|js|md|txt|png|jpg|jpeg|webp|gif|svg|woff|woff2)\z/D',$name,$m)||!theme_package_segment($m[1])){return false;}
    }
    foreach($parts as $part){if(!theme_package_segment($part)){return false;}}
    return true;
}
function theme_package_manifest(array $files): array
{
    if(!isset($files['theme.json'],$files['style.css'])||strlen($files['theme.json'])>65536){throw new InvalidArgumentException('В папке темы нужны theme.json и style.css.');}
    $m=json_decode($files['theme.json'],true,32,JSON_THROW_ON_ERROR);
    if(!is_array($m)||!is_string($m['label']??null)||!valid_label($m['label'])||
        (isset($m['defaults'])&&!is_array($m['defaults']))){throw new InvalidArgumentException('Некорректный манифест темы.');}
    theme_normalize(array_replace(theme_defaults(),$m['defaults']??[]));
    return $m;
}
function theme_package_read(string $file,string $sha=''): array
{
    if(!class_exists('ZipArchive')){throw new InvalidArgumentException('В PHP необходимо включить расширение zip.');}
    if(!is_file($file)||filesize($file)>THEME_PACKAGE_LIMIT){throw new InvalidArgumentException('Размер ZIP не должен превышать 32 МБ.');}
    $hash=hash_file('sha256',$file);$sha=strtolower(trim($sha));
    if(!is_string($hash)||($sha!==''&&(!preg_match('/\A[a-f0-9]{64}\z/D',$sha)||!hash_equals($hash,$sha)))){throw new InvalidArgumentException('SHA-256 не совпадает.');}
    $z=new ZipArchive();
    if($z->open($file,ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('Не удалось открыть ZIP.');}
    try{
        if($z->numFiles<2||$z->numFiles>512){throw new InvalidArgumentException('Недопустимое количество записей ZIP.');}
        $files=[];$seen=[];$nodes=[];$total=0;$key=null;$prefix=null;$directories=[];
        for($i=0;$i<$z->numFiles;$i++){
            $s=$z->statIndex($i);
            if(!$s){throw new InvalidArgumentException('Повреждённая запись ZIP.');}
            $name=$s['name'];$dir=str_ends_with($name,'/');$path=$dir?substr($name,0,-1):$name;
            $ops=0;$attrs=0;$fold=strtolower($path);
            if(isset($seen[$fold])||!theme_package_relative($path,$dir)||$s['size']<0||$s['size']>8388608||
                ($total+=$s['size'])>THEME_PACKAGE_LIMIT||($s['encryption_method']??0)!==0||
                !$z->getExternalAttributesIndex($i,$ops,$attrs)||
                ($ops===ZipArchive::OPSYS_UNIX&&!in_array(($attrs>>16)&0170000,$dir?[0,0040000]:[0,0100000],true))||
                (!$dir&&($attrs&0x10)!==0)||($dir&&$s['size']!==0)){
                throw new InvalidArgumentException('Запрещённый путь, тип файла или размер ZIP.');
            }
            $seen[$fold]=true;
            // Reject files used as directories and case collisions even without explicit directory entries.
            $parts=explode('/',$path);$p='';
            foreach($parts as $j=>$part){
                $p.=($p===''?'':'/').$part;$f=strtolower($p);$isDir=$j<count($parts)-1||$dir;
                if(isset($nodes[$f])&&$nodes[$f]!==[$p,$isDir]){throw new InvalidArgumentException('Конфликт путей в ZIP.');}
                $nodes[$f]=[$p,$isDir];
            }
            if($dir){$directories[]=$path;continue;}
            if(!preg_match('~\A((?:site/themes/|themes/)?([a-z][a-z0-9_]{0,63})/)(.+)\z~D',$path,$m)||!theme_package_key($m[2])){
                throw new InvalidArgumentException('ZIP должен содержать одну пользовательскую тему в папке с системным именем.');
            }
            if($prefix!==null&&$prefix!==$m[1]){throw new InvalidArgumentException('В ZIP допустима только одна тема.');}
            $prefix=$m[1];$key=$m[2];$relative=$m[3];
            $data=$z->getFromIndex($i,$s['size']+1);
            if($data===false||strlen($data)!==$s['size']){throw new InvalidArgumentException('Повреждённый файл ZIP.');}
            $files[$relative]=$data;
        }
        if($key===null){throw new InvalidArgumentException('Тема не найдена.');}
        foreach($directories as $dir){
            if(!str_starts_with($prefix,$dir.'/')&&!str_starts_with($dir.'/', $prefix)){throw new InvalidArgumentException('Лишняя папка в ZIP.');}
        }
        $manifest=theme_package_manifest($files);
        return ['key'=>$key,'label'=>$manifest['label'],'files'=>$files,'sha256'=>$hash];
    }finally{$z->close();}
}
function theme_package_storage(string $root): array
{
    $base=$root.'/site/themes';$private=$root.'/site/config';$rules=$base.'/.htaccess';
    // Require the shipped deny rules rather than accepting an arbitrary override.
    $expected=<<<'RULES'
Options -Indexes
<FilesMatch "(?i)^(?!.*\.(?:css|js|png|jpe?g|webp|gif|svg|woff2?)$).*$">
    Require all denied
</FilesMatch>

<FilesMatch "(?i)\.(?:php[0-9]*|phtml|phar|cgi|pl|py|shtml|htaccess|ini)(?:\.|$)">
    Require all denied
</FilesMatch>
RULES;
    if(is_link($root.'/site')||!is_dir($base)||is_link($base)||!is_writable($base)||
        !storage_protected_directory($private)||!is_writable($private)||is_link($rules)||!is_file($rules)||
        trim(str_replace("\r\n","\n",(string)file_get_contents($rules)))!==$expected){
        throw new InvalidArgumentException('Каталоги site/themes и site/config должны быть доступны для записи и защищены штатными правилами Apache.');
    }
    return [$base,$private];
}
function theme_package_target(string $root,string $key,string $base): ?string
{
    if(!theme_package_key($key)){throw new InvalidArgumentException('Встроенные темы защищены.');}
    foreach([$root.'/themes',$base] as $dir){
        if(!is_dir($dir)||is_link($dir)){throw new InvalidArgumentException('Недоступен каталог тем.');}
        foreach(scandir($dir)?:[] as $name){
            if(strcasecmp($name,$key)!==0){continue;}
            if($dir!==$base||$name!==$key||is_link($dir.'/'.$name)||!is_dir($dir.'/'.$name)){
                throw new InvalidArgumentException('Конфликт имени темы. Встроенные и старые темы в themes/ не заменяются.');
            }
            return $dir.'/'.$name;
        }
    }
    return null;
}
function theme_package_remove_tree(string $path): void
{
    if(is_dir($path)&&!is_link($path)){
        foreach(scandir($path)?:[] as $name){if($name!=='.'&&$name!=='..'){theme_package_remove_tree($path.'/'.$name);}}
        @rmdir($path);
    }else{@unlink($path);}
}
// Call under the exclusive CMS request lock, with freshly read active theme.
function theme_package_install(array $package,string $root,string $active,bool $replace=false): void
{
    [$base,$private]=theme_package_storage($root);$key=$package['key'];
    $old=theme_package_target($root,$key,$base);
    if($key===$active){throw new InvalidArgumentException('Сначала активируйте другую тему.');}
    if($old!==null&&!$replace){throw new InvalidArgumentException('Тема уже установлена. Подтвердите обновление.');}
    $stage=$private.'/.theme-stage-'.bin2hex(random_bytes(12));
    $backup=$private.'/.theme-backup-'.$key.'-'.bin2hex(random_bytes(12));
    if(!mkdir($stage,0755)){throw new RuntimeException('Не удалось создать временную папку.');}
    try{
        foreach($package['files'] as $path=>$data){
            if(!theme_package_relative($path)){throw new InvalidArgumentException('Недопустимый файл темы.');}
            $dest=$stage.'/'.$path;
            if(!is_dir(dirname($dest))&&!mkdir(dirname($dest),0755,true)){throw new RuntimeException('Не удалось создать папку темы.');}
            if(file_put_contents($dest,$data,LOCK_EX)!==strlen($data)){throw new RuntimeException('Не удалось записать тему.');}
        }
        if($old!==null&&!rename($old,$backup)){throw new RuntimeException('Не удалось сохранить прежнюю тему.');}
        if(!rename($stage,$base.'/'.$key)){
            if($old!==null&&!rename($backup,$old)){error_log('Theme restore required: '.$backup);}
            throw new RuntimeException('Не удалось установить тему.');
        }
        // Old files remain in a protected backup for manual recovery.
    }finally{if(is_dir($stage)){theme_package_remove_tree($stage);}}
}
function theme_package_delete(string $root,string $key,string $active): void
{
    [$base,$private]=theme_package_storage($root);$old=theme_package_target($root,$key,$base);
    if($key===$active||$old===null){throw new InvalidArgumentException('Удалять можно только установленную неактивную пользовательскую тему.');}
    if(!rename($old,$private.'/.theme-backup-'.$key.'-'.bin2hex(random_bytes(12)))){throw new RuntimeException('Не удалось удалить тему.');}
}
// Export files only, never database settings, site content, or hidden files.
function theme_package_export(string $root,string $key,string $file): void
{
    if(!class_exists('ZipArchive')||!theme_package_key($key)){throw new InvalidArgumentException('Экспорт этой темы недоступен.');}
    $dir=$root.'/site/themes/'.$key;
    if(!is_dir($dir)||is_link($dir)||is_link($root.'/site')||is_link($root.'/site/themes')){throw new InvalidArgumentException('Пользовательская тема не найдена.');}
    $files=[];$total=0;
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::SELF_FIRST);
    foreach($it as $entry){
        $path=str_replace(DIRECTORY_SEPARATOR,'/',substr($entry->getPathname(),strlen($dir)+1));
        if($entry->isLink()||!theme_package_relative($path,$entry->isDir())){throw new InvalidArgumentException('Тема содержит файл или папку, не допускаемые в ZIP.');}
        if($entry->isDir()){continue;}
        if(!$entry->isFile()||$entry->getSize()>8388608||($total+=$entry->getSize())>THEME_PACKAGE_LIMIT||count($files)>=512){throw new InvalidArgumentException('Превышен размер темы.');}
        $data=file_get_contents($entry->getPathname());if($data===false){throw new RuntimeException('Не удалось прочитать тему.');}
        $files[$path]=$data;
    }
    theme_package_manifest($files);
    $z=new ZipArchive();if($z->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){throw new RuntimeException('Не удалось создать ZIP.');}
    try{foreach($files as $path=>$data){if(!$z->addFromString('site/themes/'.$key.'/'.$path,$data)){throw new RuntimeException('Не удалось записать ZIP.');}}}
    finally{if(!$z->close()){throw new RuntimeException('Не удалось завершить ZIP.');}}
    theme_package_read($file);
}

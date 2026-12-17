<?php
declare(strict_types=1);

// Trusted executable extension packages; never run their PHP during installation.
function module_package_read(string $file,string $hash): array
{
    if(!class_exists('ZipArchive')){throw new InvalidArgumentException('В PHP необходимо включить расширение zip.');}
    $hash=strtolower(trim($hash));
    if(!preg_match('/\A[a-f0-9]{64}\z/D',$hash)||!is_file($file)||filesize($file)>16777216||
       !hash_equals($hash,(string)hash_file('sha256',$file))){
        throw new InvalidArgumentException('Некорректный ZIP или SHA-256 не совпадает.');
    }
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('Не удалось открыть ZIP.');}
    try{
        if($zip->numFiles<2||$zip->numFiles>128){throw new InvalidArgumentException('Недопустимое количество файлов.');}
        $files=[];$seen=[];$total=0;
        for($i=0;$i<$zip->numFiles;$i++){
            $s=$zip->statIndex($i);
            if(!$s){throw new InvalidArgumentException('Повреждённая запись ZIP.');}
            $name=$s['name'];$lower=strtolower($name);$ops=0;$attrs=0;
            if(!preg_match('/\A[A-Za-z0-9_-]{1,80}\.(?:php|json|css|js|md|txt)\z/D',$name)||
               preg_match('/\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])\./i',$name)||
               isset($seen[$lower])||$s['size']<0||$s['size']>4194304||($total+=$s['size'])>16777216||
               ($s['encryption_method']??0)!==0||!$zip->getExternalAttributesIndex($i,$ops,$attrs)||
               ($attrs&0x10)!==0||($ops===ZipArchive::OPSYS_UNIX&&!in_array(($attrs>>16)&0170000,[0,0100000],true))){
                throw new InvalidArgumentException('Запрещённый путь, тип файла или размер ZIP.');
            }
            $data=$zip->getFromIndex($i,$s['size']+1);
            if($data===false||strlen($data)!==$s['size']){throw new InvalidArgumentException('Повреждённый файл ZIP.');}
            $files[$name]=$data;$seen[$lower]=true;
        }
        if(!isset($files['module.json'],$files['module.php'])||strlen($files['module.json'])>16384){throw new InvalidArgumentException('В корне ZIP нужны module.json и module.php.');}
        $m=json_decode($files['module.json'],true,32,JSON_THROW_ON_ERROR);
        if(!is_array($m)||!is_string($m['id']??null)||!extension_valid_id($m['id'])||
           ($m['api']??null)!==CMS_EXTENSION_API||!is_string($m['name']??null)||trim($m['name'])===''||
           !is_string($m['version']??null)||!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/D',$m['version'])){
            throw new InvalidArgumentException('Манифест модуля несовместим с API CMS.');
        }
        $assets=$m['assets']??[];
        if(!is_array($assets)||!array_is_list($assets)||$assets!==extension_asset_names($assets)||array_diff($assets,array_keys($files))){
            throw new InvalidArgumentException('Некорректный список ресурсов модуля.');
        }
        return ['id'=>$m['id'],'name'=>$m['name'],'version'=>$m['version'],'files'=>$files,'sha256'=>$hash];
    }finally{$zip->close();}
}

function module_package_install(array $package,string $root,array $settings,?callable $prepareRetained=null): void
{
    $id=$package['id'];$base=$root.'/site/extensions';$legacy=$root.'/extensions';
    if(!extension_valid_id($id)||!storage_protected_directory($base)||is_link($root.'/site')||!is_writable($base)){
        throw new InvalidArgumentException('Каталог site/extensions отсутствует, не защищён или недоступен для записи.');
    }
    $lock=fopen($base.'/.install.lock','c+b');
    if(!$lock){throw new RuntimeException('Не удалось открыть блокировку установки.');}
    $stage=null;
    try{
        if(!flock($lock,LOCK_EX|LOCK_NB)){throw new InvalidArgumentException('Уже выполняется установка модуля.');}
        foreach([$base,$legacy] as $dir){
            if(!is_dir($dir)){continue;}
            foreach(scandir($dir)?:[] as $name){
                if(strcasecmp($name,$id)===0){throw new InvalidArgumentException('Модуль уже установлен. Замена существующих модулей пока не поддерживается.');}
            }
        }
        $key='extension.'.$id;$retained=null;$disabled=null;
        if(array_key_exists($key,$settings)){
            if($prepareRetained===null){
                throw new InvalidArgumentException('Сохранены прежние настройки модуля. Подтвердите их сохранение при повторной установке.');
            }
            $retained=$settings[$key];
            if(!is_string($retained)){throw new InvalidArgumentException('Прежние настройки повреждены.');}
            $state=json_decode($retained,false,32,JSON_THROW_ON_ERROR);
            if(!is_object($state)||!is_bool($state->enabled??null)||
               (!is_object($state->config??null)&&!is_array($state->config??null))){
                throw new InvalidArgumentException('Прежние настройки повреждены. Установка отменена без их удаления.');
            }
            $disabled=$retained;
            if($state->enabled){
                $state->enabled=false;
                $disabled=json_encode($state,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            }
        }
        $candidate=$base.'/.install-'.bin2hex(random_bytes(16));
        if(!mkdir($candidate,0700)){throw new RuntimeException('Не удалось создать временный каталог.');}
        $stage=$candidate;
        foreach($package['files'] as $name=>$data){
            if(!preg_match('/\A[A-Za-z0-9_-]{1,80}\.(?:php|json|css|js|md|txt)\z/D',$name)){throw new RuntimeException('Недопустимый файл.');}
            if(file_put_contents($stage.'/'.$name,$data,LOCK_EX)!==strlen($data)||
               !hash_equals(hash('sha256',$data),(string)hash_file('sha256',$stage.'/'.$name))){
                throw new RuntimeException('Не удалось записать файл модуля.');
            }
        }
        // Persist disabled state before making executable files discoverable.
        // If publication fails, the retained configuration remains safely disabled.
        if($retained!==null){$prepareRetained($key,$retained,$disabled);}
        if(!rename($stage,$base.'/'.$id)){throw new RuntimeException('Не удалось опубликовать каталог модуля.');}
        $stage=null;
    }finally{
        if($stage!==null){
            foreach(scandir($stage)?:[] as $name){if($name!=='.'&&$name!=='..'){@unlink($stage.'/'.$name);}}
            @rmdir($stage);
        }
        flock($lock,LOCK_UN);fclose($lock);
    }
}

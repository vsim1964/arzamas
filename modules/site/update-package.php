<?php
declare(strict_types=1);

// Read-only package inspection. No extraction, code execution or database writes.
const UPDATE_PACKAGE_MAX_BYTES = 64 * 1024 * 1024;
const UPDATE_PACKAGE_MAX_TOTAL = 256 * 1024 * 1024;
const UPDATE_PACKAGE_MAX_FILE = 16 * 1024 * 1024;
const UPDATE_PACKAGE_MAX_ENTRIES = 4000;

function update_core_path(string $path): bool
{
    if(strlen($path)>240 || !preg_match('~\A[A-Za-z0-9._/-]+\z~D',$path)){return false;}
    $parts=explode('/',$path);
    foreach($parts as $part){
        if($part==='' || $part==='.' || $part==='..' || str_ends_with($part,'.') ||
           preg_match('~\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)~i',$part) ||
           (str_starts_with($part,'.') && $part!=='.htaccess')){return false;}
    }
    if(count($parts)===1){
        return in_array($path,['.htaccess','CHANGELOG.md','README.md','block-image.php','catalog.php','extension-asset.php','image.php','index.php','logo.php','material.php','route.php','search.php','taxonomy.php','term.php','theme-css.php','view.php','views.php','vocabulary.php'],true);
    }
    return in_array($parts[0],['admin','assets','core','database','docs','install','modules','packages','tests','themes','tools'],true);
}

function update_package_inspect(string $file,string $trustedHash,string $version,int $schema,bool $details=false): array
{
    if(!class_exists('ZipArchive')){throw new InvalidArgumentException('В PHP необходимо включить расширение zip.');}
    $trustedHash=strtolower(trim($trustedHash));
    if(!preg_match('/\A[a-f0-9]{64}\z/D',$trustedHash)){throw new InvalidArgumentException('Укажите SHA-256 из доверенного источника.');}
    if(!is_file($file)||!is_readable($file)||filesize($file)>UPDATE_PACKAGE_MAX_BYTES){throw new InvalidArgumentException('ZIP недоступен или превышает 64 МБ.');}
    $actualHash=hash_file('sha256',$file);
    if($actualHash===false||!hash_equals($trustedHash,$actualHash)){throw new InvalidArgumentException('Контрольная сумма ZIP не совпадает.');}
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('Не удалось открыть ZIP.');}
    try{
        if($zip->numFiles<2||$zip->numFiles>UPDATE_PACKAGE_MAX_ENTRIES){throw new InvalidArgumentException('Недопустимое количество записей ZIP.');}
        $entries=[];$folded=[];$total=0;
        for($i=0;$i<$zip->numFiles;$i++){
            $s=$zip->statIndex($i);
            if($s===false){throw new InvalidArgumentException('Повреждённая запись ZIP.');}
            $name=$s['name'];$lower=strtolower($name);
            if($name!=='manifest.json'&&(!str_starts_with($name,'core/')||!update_core_path(substr($name,5)))){throw new InvalidArgumentException('Запрещённый путь в пакете.');}
            if(isset($folded[$lower])||$s['size']<0||$s['size']>UPDATE_PACKAGE_MAX_FILE||
               ($total+=$s['size'])>UPDATE_PACKAGE_MAX_TOTAL||($s['encryption_method']??0)!==0){
                throw new InvalidArgumentException('Дублирование, шифрование или превышение допустимого размера.');
            }
            $ops=0;$attrs=0;
            if(!$zip->getExternalAttributesIndex($i,$ops,$attrs)){throw new InvalidArgumentException('Не удалось проверить атрибуты ZIP.');}
            if($ops===ZipArchive::OPSYS_UNIX && !in_array(($attrs>>16)&0170000,[0,0100000],true)){
                throw new InvalidArgumentException('Ссылки и специальные файлы запрещены.');
            }
            if(($attrs&0x10)!==0){throw new InvalidArgumentException('Записи каталогов запрещены.');}
            $entries[$name]=$s;$folded[$lower]=true;
        }
        if(!isset($entries['manifest.json'])||$entries['manifest.json']['size']>1024*1024){throw new InvalidArgumentException('Отсутствует допустимый манифест.');}
        $raw=$zip->getFromName('manifest.json',1024*1024+1);
        if($raw===false){throw new InvalidArgumentException('Не удалось прочитать манифест.');}
        $m=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($m)||($m['format']??null)!=='arzamas-update-v1'||
           ($m['from']??null)!==$version||($m['from_schema']??null)!==$schema||
           !is_string($m['to']??null)||!preg_match('/\A\d+\.\d+\.\d+\z/D',$m['to'])||
           !version_compare($m['to'],$version,'>')||!is_int($m['to_schema']??null)||$m['to_schema']<$schema||
           !is_array($m['files']??null)||!is_array($m['delete']??null)||!array_is_list($m['delete'])){
            throw new InvalidArgumentException('Несовместимая версия или формат пакета.');
        }
        foreach(['core/bootstrap.php','core/migrations.php','admin/index.php','index.php'] as $required){
            if(!isset($m['files'][$required])){throw new InvalidArgumentException('Пакет не содержит обязательные файлы ядра.');}
        }
        if(count($entries)!==count($m['files'])+1){throw new InvalidArgumentException('Состав ZIP не совпадает с манифестом.');}
        $seen=[];
        foreach($m['files'] as $path=>$hash){
            if(!is_string($path)||!update_core_path($path)||!is_string($hash)||!preg_match('/\A[a-f0-9]{64}\z/D',$hash)||
               !isset($entries['core/'.$path])||isset($seen[strtolower($path)])){throw new InvalidArgumentException('Некорректный список файлов.');}
            $seen[strtolower($path)]=true;
            $data=$zip->getFromName('core/'.$path,UPDATE_PACKAGE_MAX_FILE+1);
            if($data===false||strlen($data)!==$entries['core/'.$path]['size']||!hash_equals($hash,hash('sha256',$data))){
                throw new InvalidArgumentException('Контрольная сумма файла не совпадает.');
            }
        }
        foreach($m['delete'] as $path){
            if(!is_string($path)||!update_core_path($path)||isset($seen[strtolower($path)])){throw new InvalidArgumentException('Некорректный список удаляемых файлов.');}
            $seen[strtolower($path)]=true;
        }
        return ['from'=>$m['from'],'to'=>$m['to'],'from_schema'=>$m['from_schema'],'to_schema'=>$m['to_schema'],
                'files'=>count($m['files']),'delete'=>count($m['delete']),'sha256'=>$actualHash]+($details?['manifest'=>$m]:[]);
    }finally{$zip->close();}
}

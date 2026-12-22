<?php
declare(strict_types=1);

// ZIP never extracts paths to disk. Files are read by index, validated and
// stored under freshly generated CMS image names only during confirmed import.
const MATERIAL_MEDIA_BYTES=33554432;
const MATERIAL_MEDIA_FILE=5242880;

function material_exchange_raster(string $raw,string $extension): array
{
    $mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'][$extension]??'';
    if(strlen($raw)<1||strlen($raw)>MATERIAL_MEDIA_FILE||$mime===''){
        throw new InvalidArgumentException('Недопустимый размер или формат изображения.');
    }
    $info=@getimagesizefromstring($raw);
    if(!$info||($info['mime']??'')!==$mime||(new finfo(FILEINFO_MIME_TYPE))->buffer($raw)!==$mime||
        min($info[0],$info[1])<1||max($info[0],$info[1])>10000){
        throw new InvalidArgumentException('Повреждённое или недопустимое изображение.');
    }
    return ['raw'=>$raw,'mime'=>$mime];
}

function material_exchange_html(string $html,string $mode,string $base,int $id): string
{
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return '';}
    foreach(iterator_to_array($body->getElementsByTagName('a')) as $a){
        $target=rich_material_target($a->getAttribute('href'));
        if($target){
            if($base!==''){$a->setAttribute('href',$base.'material.php?id='.$target);}
            else{$a->removeAttribute('href');}
        }
    }
    if($mode!=='zip'){
        foreach(iterator_to_array($body->getElementsByTagName('img')) as $i=>$img){
            $alt=$img->getAttribute('alt');
            if($mode==='links'){
                $a=$doc->createElement('a');$source=$img->getAttribute('data-source-url');
                $a->setAttribute('href',rich_link($source)?$source:$base.'image.php?id='.$id.'&slot=inline&index='.($i+1));
                $a->appendChild($doc->createTextNode($alt!==''?$alt:'Изображение '.($i+1)));
                $img->parentNode->replaceChild($a,$img);
            }else{$img->parentNode->removeChild($img);}
        }
    }
    $out='';foreach($body->childNodes as $node){$out.=$doc->saveHTML($node);}
    return rich_clean($out);
}

function material_archive_open(string $path): ZipArchive
{
    if(!class_exists('ZipArchive')){throw new InvalidArgumentException('Включите расширение PHP ZIP.');}
    $zip=new ZipArchive();
    if($zip->open($path,ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('Не удалось открыть ZIP материалов.');}
    return $zip;
}

function material_archive_read(string $path,string $today): array
{
    $zip=material_archive_open($path);
    try{
        if($zip->numFiles<1||$zip->numFiles>10001){throw new InvalidArgumentException('Недопустимое число файлов в архиве.');}
        $json=null;$media=[];$seen=[];$bytes=0;
        for($i=0;$i<$zip->numFiles;$i++){
            $s=$zip->statIndex($i);$name=$s['name']??'';
            if(!$s||isset($seen[$name])||!$zip->getExternalAttributesIndex($i,$ops,$attr)||
                ($ops===ZipArchive::OPSYS_UNIX&&!in_array(($attr>>16)&0170000,[0,0100000],true))){
                throw new InvalidArgumentException('Недопустимая запись в ZIP.');
            }
            $seen[$name]=true;
            if($name==='materials.json'){$limit=MATERIAL_JSON_BYTES;}
            elseif(preg_match('~\Aimages/([a-z][a-z0-9_]{0,63})-(main|sidebar)\.(jpg|png|webp|gif)\z~D',$name,$m)){
                $limit=MATERIAL_MEDIA_FILE;$bytes+=$s['size'];
                if($bytes>MATERIAL_MEDIA_BYTES||isset($media[$m[1]][$m[2]])){throw new InvalidArgumentException('Слишком много изображений или повтор изображения.');}
            }else{throw new InvalidArgumentException('Неизвестная запись в ZIP материалов.');}
            if($s['size']<1||$s['size']>$limit){throw new InvalidArgumentException('Недопустимый размер записи ZIP.');}
            $raw=$zip->getFromIndex($i,$limit+1);
            if($raw===false||strlen($raw)!==$s['size']||sprintf('%u',crc32($raw))!==sprintf('%u',$s['crc'])){
                throw new InvalidArgumentException('Запись ZIP повреждена.');
            }
            if($name==='materials.json'){$json=$raw;}
            else{$media[$m[1]][$m[2]]=material_exchange_raster($raw,$m[3]);}
        }
        if($json===null){throw new InvalidArgumentException('В ZIP нет materials.json.');}
        $batch=material_json_batch([['name'=>'materials.json (ZIP)','raw'=>$json]],$today);
        foreach($media as $key=>$slots){
            if(!isset($batch['input'][$key])){throw new InvalidArgumentException('Изображение не относится к материалу из ZIP.');}
            $batch['input'][$key]['media']=$slots;
        }
        return $batch;
    }finally{$zip->close();}
}

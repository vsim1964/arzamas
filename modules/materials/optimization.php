<?php
declare(strict_types=1);

function image_optimization_settings(array $settings): array
{
    $quality=filter_var($settings['image_quality']??'85',FILTER_VALIDATE_INT,['options'=>['min_range'=>60,'max_range'=>100]]);
    $target=filter_var($settings['image_target_kb']??'300',FILTER_VALIDATE_INT,['options'=>['min_range'=>50,'max_range'=>5000]]);
    $side=(string)($settings['image_max_side']??'2400');
    return ['enabled'=>($settings['image_optimize']??'1')==='1','quality'=>$quality===false?85:$quality,
        'max_side'=>in_array($side,['1600','2400','3200','original'],true)?$side:'2400',
        'target_kb'=>$target===false?300:$target];
}

function image_optimizer_available(): bool
{
    return function_exists('imagecreatefromstring')&&function_exists('imagewebp')
        &&defined('IMG_WEBP')&&(imagetypes()&IMG_WEBP)!==0;
}

function image_memory_budget(): int
{
    $limit=trim((string)ini_get('memory_limit'));
    if($limit===''||$limit==='-1'){return 256*1024*1024;}
    $factor=match(strtolower(substr($limit,-1))){'g'=>1073741824,'m'=>1048576,'k'=>1024,default=>1};
    return (int)min(256*1024*1024,max(0,(float)$limit*$factor-memory_get_usage(true)-16*1024*1024));
}

function image_uploaded_raster(array $file): ?array
{
    $error=$file['error']??UPLOAD_ERR_NO_FILE;
    if($error===UPLOAD_ERR_NO_FILE){return null;}
    if($error!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])){
        throw new InvalidArgumentException('Не удалось загрузить изображение. Проверьте ограничения PHP.');
    }
    $path=$file['tmp_name'];$size=filesize($path);
    if($size===false||$size<1||$size>5*1024*1024){throw new InvalidArgumentException('Размер исходного изображения не должен превышать 5 МБ.');}
    $info=@getimagesize($path);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($path);
    if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)||($info['mime']??'')!==$mime||$info[0]<1||$info[1]<1||$info[0]>10000||$info[1]>10000){
        throw new InvalidArgumentException('Допустимы JPEG, PNG, WebP и GIF до 10000 пикселей по каждой стороне.');
    }
    $raw=file_get_contents($path);
    if($raw===false||strlen($raw)!==$size){throw new InvalidArgumentException('Не удалось прочитать изображение.');}
    return ['raw'=>$raw,'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'path'=>$path];
}

// Inspect RIFF chunks, not arbitrary byte substrings, to preserve animated WebP.
function image_webp_flags(string $raw): array
{
    $flags=['animated'=>false,'exif'=>false,'alpha'=>false,'profile'=>false];
    $length=strlen($raw);
    if($length<12||substr($raw,0,4)!=='RIFF'||substr($raw,8,4)!=='WEBP'){throw new InvalidArgumentException('Некорректный WebP.');}
    $declared=unpack('V',substr($raw,4,4))[1]+8;
    if($declared!==$length){throw new InvalidArgumentException('Некорректный размер WebP.');}
    for($offset=12,$count=0;$offset<$length;){
        if(++$count>100000||$offset+8>$length){throw new InvalidArgumentException('Некорректная структура WebP.');}
        $tag=substr($raw,$offset,4);$n=unpack('V',substr($raw,$offset+4,4))[1];$offset+=8;
        if($n>$length-$offset||$n+($n%2)>$length-$offset){throw new InvalidArgumentException('Повреждённый WebP.');}
        if($tag==='ANIM'||$tag==='ANMF'){$flags['animated']=true;}
        if($tag==='EXIF'){$flags['exif']=true;}
        if($tag==='ICCP'){$flags['profile']=true;}
        if($tag==='ALPH'){$flags['alpha']=true;}
        if($tag==='VP8L'){
            if($n<5||ord($raw[$offset])!==0x2f){throw new InvalidArgumentException('Некорректный WebP lossless.');}
            $flags['alpha']=$flags['alpha']||(ord($raw[$offset+4])&0x10)!==0;
        }
        if($tag==='VP8X'&&$n===10){
            $bits=ord($raw[$offset]);$flags['animated']=$flags['animated']||($bits&2)!==0;
            $flags['alpha']=$flags['alpha']||($bits&16)!==0;
            $flags['exif']=$flags['exif']||($bits&8)!==0;
            $flags['profile']=$flags['profile']||($bits&32)!==0;
        }
        $offset+=$n+($n%2);
    }
    return $flags;
}

function image_png_chunk(string $type,string $data): string
{
    return pack('N',strlen($data)).$type.$data.hash('crc32b',$type.$data,true);
}

// Recompress IDAT bytes only, keeping pixel data, alpha, profiles and all other chunks.
// The upload path uses this parser without recompression to detect APNG safely.
function image_png_optimize(string $raw,bool $recompress=true): array
{
    $length=strlen($raw);$chunks=[];$idat='';$first=null;$simple=true;$animated=false;$end=false;
    if(substr($raw,0,8)!=="\x89PNG\r\n\x1a\n"){throw new InvalidArgumentException('Некорректный PNG.');}
    for($offset=8,$count=0;$offset<$length;){
        if(++$count>10000||$offset+12>$length){throw new InvalidArgumentException('Некорректная структура PNG.');}
        $n=unpack('N',substr($raw,$offset,4))[1];$tag=substr($raw,$offset+4,4);
        if($n>$length-$offset-12){throw new InvalidArgumentException('Повреждённый PNG.');}
        $whole=substr($raw,$offset,$n+12);$data=substr($whole,8,$n);
        if(!hash_equals(substr($whole,-4),hash('crc32b',$tag.$data,true))){throw new InvalidArgumentException('Неверная контрольная сумма PNG.');}
        if($count===1&&($tag!=='IHDR'||$n!==13)){throw new InvalidArgumentException('Некорректный заголовок PNG.');}
        if($tag==='IHDR'){$simple=$simple&&ord($data[8])===8&&ord($data[9])===2;}
        if(!in_array($tag,['IHDR','IDAT','IEND','sRGB'],true)){$simple=false;}
        if(in_array($tag,['acTL','fcTL','fdAT'],true)){$animated=true;}
        if($tag==='IDAT'){
            if($first===null){$first=count($chunks);}
            $idat.=$data;
            $chunks[]=null;
        }else{$chunks[]=$whole;}
        $offset+=$n+12;
        if($tag==='IEND'){$end=$offset===$length&&$n===0;break;}
    }
    if(!$end||$first===null||$idat===''){throw new InvalidArgumentException('Неполный PNG.');}
    if($animated||!$recompress){return ['raw'=>$raw,'simple'=>$simple&&!$animated,'animated'=>$animated];}
    $budget=min(32*1024*1024,intdiv(image_memory_budget(),4));
    if($budget>0&&function_exists('zlib_decode')){
        $pixels=@zlib_decode($idat,$budget);
        if($pixels!==false){
            $compressed=gzcompress($pixels,9);unset($pixels);
            if($compressed!==false&&strlen($compressed)<strlen($idat)){
                $chunks[$first]=image_png_chunk('IDAT',$compressed);
                $candidate=substr($raw,0,8).implode('',$chunks);
                if(strlen($candidate)<$length){$raw=$candidate;}
            }
        }
    }
    return ['raw'=>$raw,'simple'=>$simple,'animated'=>false];
}

function image_jpeg_orientation(string $path): int
{
    if(!function_exists('exif_read_data')){throw new InvalidArgumentException('Для правильной ориентации JPEG включите расширение PHP EXIF.');}
    $exif=@exif_read_data($path,'IFD0',true,false);
    $orientation=(int)($exif['IFD0']['Orientation']??1);
    return $orientation>=1&&$orientation<=8?$orientation:1;
}

function image_gd_orient(GdImage $image,int $orientation): GdImage
{
    if(in_array($orientation,[2,5,7],true)&&!imageflip($image,IMG_FLIP_HORIZONTAL)){throw new InvalidArgumentException('Не удалось отразить JPEG.');}
    if($orientation===4&&!imageflip($image,IMG_FLIP_VERTICAL)){throw new InvalidArgumentException('Не удалось отразить JPEG.');}
    $angle=match($orientation){3=>180,5,8=>90,6,7=>-90,default=>0};
    if($angle===0){return $image;}
    $rotated=imagerotate($image,$angle,0);
    if(!$rotated){throw new InvalidArgumentException('Не удалось повернуть JPEG.');}
    return $rotated;
}

function image_gd_webp(GdImage $image,int $quality): string
{
    ob_start();
    try{$ok=@imagewebp($image,null,$quality);$raw=ob_get_contents();}
    finally{ob_end_clean();}
    $info=is_string($raw)?@getimagesizefromstring($raw):false;
    if(!$ok||!$info||($info['mime']??'')!=='image/webp'||$info[0]!==imagesx($image)||$info[1]!==imagesy($image)){
        throw new InvalidArgumentException('Не удалось преобразовать изображение в WebP.');
    }
    return $raw;
}

function image_fit_dimensions(int $width,int $height,int $side): array
{
    $scale=min(1,$side/max($width,$height));
    return [max(1,(int)round($width*$scale)),max(1,(int)round($height*$scale))];
}

function image_gd_resize(GdImage $source,int $width,int $height): GdImage
{
    if(imagesx($source)===$width&&imagesy($source)===$height){return $source;}
    $target=imagecreatetruecolor($width,$height);
    if(!$target){throw new InvalidArgumentException('Не удалось выделить память для изображения.');}
    imagealphablending($target,false);imagesavealpha($target,true);
    $clear=imagecolorallocatealpha($target,0,0,0,127);imagefill($target,0,0,$clear);
    if(!imagecopyresampled($target,$source,0,0,0,0,$width,$height,imagesx($source),imagesy($source))){
        throw new InvalidArgumentException('Не удалось уменьшить изображение.');
    }
    return $target;
}

function image_gd_fits(array $image,int $side): bool
{
    [$w,$h]=image_fit_dimensions($image['width'],$image['height'],$side);
    // Resize before EXIF rotation so a portrait does not require two full-size buffers.
    $sourceBytes=$image['width']*$image['height']*($image['mime']==='image/png'?9:5);
    $estimate=max($sourceBytes+$w*$h*7,$w*$h*12)+8*1024*1024;
    return $estimate<=image_memory_budget();
}

function image_optimized_raster(array $image,array $options,bool $inline=false): array
{
    $raw=$image['raw'];$mime=$image['mime'];$w=$image['width'];$h=$image['height'];
    $limit=$inline?1048576:5*1024*1024;$dimensionLimit=$inline?3000:10000;
    $side=$options['max_side']==='original'?$dimensionLimit:min($dimensionLimit,(int)$options['max_side']);
    $target=min($limit,($options['target_kb']??300)*1024);
    $notice=$options['enabled']?'':'Сохранён оригинал без оптимизации.';
    if($options['enabled']){
        if($mime==='image/gif'){
            $notice='GIF сохранён без перекодирования, чтобы не потерять анимацию.';
        }elseif($mime==='image/png'&&image_png_optimize($raw,false)['animated']){
            $notice='Анимированный PNG сохранён без перекодирования.';
        }else{
            $webp=$mime==='image/webp'?image_webp_flags($raw):null;
            if($webp&&($webp['animated']||$webp['exif']||$webp['profile']||$webp['alpha'])){
                // Preserve animation, full alpha precision, profiles and orientation metadata.
                $notice='WebP сохранён без перекодирования для сохранения анимации, прозрачности или метаданных.';
            }elseif($mime==='image/webp'&&max($w,$h)<=$side&&strlen($raw)<=$target){
                $notice='WebP уже подходит для веба; повторное сжатие не требуется.';
            }else{
                if(!image_optimizer_available()){throw new InvalidArgumentException('Включите PHP GD с поддержкой WebP для автоматической оптимизации или отключите её в настройках сайта.');}
                $orientation=$mime==='image/jpeg'?image_jpeg_orientation($image['path']):1;
                while(!image_gd_fits($image,$side)&&$options['max_side']!=='original'&&$side>800){
                    $side=max(800,(int)floor($side*.85));
                }
                if(!image_gd_fits($image,$side)){throw new InvalidArgumentException('Изображение требует слишком много памяти. Уменьшите исходное разрешение или увеличьте memory_limit PHP.');}
                $im=@imagecreatefromstring($raw);
                if(!$im){throw new InvalidArgumentException('Не удалось декодировать изображение.');}
                // Palette PNGs (including tRNS) must become truecolor before WebP encoding.
                if(!imageistruecolor($im)&&!imagepalettetotruecolor($im)){
                    throw new InvalidArgumentException('Не удалось преобразовать палитру изображения.');
                }
                imagealphablending($im,false);imagesavealpha($im,true);
                // Truecolor/grayscale PNG tRNS is a transparent color key, not an alpha channel.
                // GD's WebP encoder does not honor the key. Copy onto transparent pixels first.
                if($mime==='image/png'&&imagecolortransparent($im)>=0){
                    $alpha=imagecreatetruecolor(imagesx($im),imagesy($im));
                    if(!$alpha){throw new InvalidArgumentException('Не удалось выделить память для прозрачного изображения.');}
                    imagealphablending($alpha,false);imagesavealpha($alpha,true);
                    imagefill($alpha,0,0,imagecolorallocatealpha($alpha,0,0,0,127));
                    if(!imagecopy($alpha,$im,0,0,0,0,imagesx($im),imagesy($im))){
                        throw new InvalidArgumentException('Не удалось сохранить прозрачность PNG.');
                    }
                    $im=$alpha;unset($alpha);
                }
                [$fitW,$fitH]=image_fit_dimensions(imagesx($im),imagesy($im),$side);
                $im=image_gd_resize($im,$fitW,$fitH);
                $im=image_gd_orient($im,$orientation);
                $targetW=imagesx($im);$targetH=imagesy($im);
                $scaled=$im;
                $candidate=image_gd_webp($scaled,$options['quality']);
                // Quality stays as selected; reduce resolution progressively to meet target.
                // Original resolution is an explicit exception to the byte target.
                while(strlen($candidate)>$target&&$options['max_side']!=='original'&&max($targetW,$targetH)>320){
                    unset($scaled);
                    [$targetW,$targetH]=image_fit_dimensions(imagesx($im),imagesy($im),max(320,(int)floor(max($targetW,$targetH)*.8)));
                    $scaled=image_gd_resize($im,$targetW,$targetH);
                    $candidate=image_gd_webp($scaled,$options['quality']);
                }
                // Static PNG and JPEG always become WebP, even when the source is smaller.
                if($mime!=='image/webp'||max($w,$h)>$side||strlen($candidate)<strlen($raw)){
                    $raw=$candidate;$mime='image/webp';$w=$targetW;$h=$targetH;
                }
                unset($scaled,$im,$candidate);
                $notice='Изображение обработано в WebP.';
            }
        }
    }
    if($options['enabled']&&strlen($raw)>$target){$notice.=' Целевой объём не достигнут: сохранено выбранное качество, разрешение или особый формат.';}
    if(strlen($raw)>$limit||max($w,$h)>$dimensionLimit){
        throw new InvalidArgumentException($inline?'Изображение не укладывается в лимит встроенного изображения (1 МБ, 3000 пикселей). Анимацию и особые форматы не уменьшаем принудительно. Используйте меньший исходник или обложку.':'Изображение превышает допустимые 5 МБ или 10000 пикселей.');
    }
    return ['raw'=>$raw,'mime'=>$mime,'width'=>$w,'height'=>$h,'notice'=>$notice];
}

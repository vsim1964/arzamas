<?php
declare(strict_types=1);

// Import only ordinary public HTTP(S) hosts. DNS is pinned to a checked IPv4
// address for every connection, including redirects; no proxy or credentials.
function remote_image_url(string $url): string
{
    $url=trim($url);
    if($url===''||strlen($url)>2048||preg_match('/[\x00-\x20\x7f\\\\]/',$url)||!filter_var($url,FILTER_VALIDATE_URL)){
        throw new InvalidArgumentException('Введите прямой HTTP(S)-адрес изображения.');
    }
    $p=parse_url($url);
    if(!is_array($p)||!in_array(strtolower($p['scheme']??''),['http','https'],true)||isset($p['user'])||isset($p['pass'])){
        throw new InvalidArgumentException('Разрешены только HTTP и HTTPS без логина и пароля.');
    }
    $scheme=strtolower($p['scheme']);$host=strtolower($p['host']??'');
    // No IP literals, ambiguous numeric host forms, single-label or local names.
    if(strlen($host)>253||!preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,63}|xn--[a-z0-9-]{2,59})\z/D',$host)
        ||preg_match('/\.(?:localhost|local|internal|lan|home|test|invalid|example|onion|arpa)\z/D',$host)){
        throw new InvalidArgumentException('Требуется публичное доменное имя.');
    }
    $port=$scheme==='https'?443:80;
    if(isset($p['port'])&&$p['port']!==$port){throw new InvalidArgumentException('Разрешены стандартные порты HTTP и HTTPS.');}
    $path=$p['path']??'/';if($path===''){$path='/';}
    if(!str_starts_with($path,'/')){throw new InvalidArgumentException('Некорректный путь изображения.');}
    return $scheme.'://'.$host.$path.(isset($p['query'])?'?'.$p['query']:'');
}

function remote_image_public_ipv4(string $ip): bool
{
    if(!filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)){return false;}
    $octets=explode('.',$ip);$a=(int)$octets[0];$b=(int)$octets[1];$c=(int)$octets[2];
    return $a>0&&$a<224&&$a!==127
        &&!($a===100&&$b>=64&&$b<=127)
        &&!($a===192&&$b===0&&$c===0)
        &&!($a===192&&$b===88&&$c===99)
        &&!($a===198&&in_array($b,[18,19],true));
}

function remote_image_resolve(string $host): string
{
    $ips=@gethostbynamel($host.'.');
    if(!$ips){throw new InvalidArgumentException('Не удалось найти публичный IPv4-адрес ресурса.');}
    foreach($ips as $ip){if(!remote_image_public_ipv4($ip)){throw new InvalidArgumentException('Обращение к локальным, частным и специальным сетям запрещено.');}}
    return $ips[0];
}

function remote_image_redirect(string $from,string $location): string
{
    $location=trim($location);
    if($location===''||preg_match('/[\x00-\x20\x7f\\\\]/',$location)){throw new InvalidArgumentException('Некорректный адрес перенаправления.');}
    $p=parse_url($from);$origin=$p['scheme'].'://'.$p['host'];
    if(preg_match('/\A[a-z][a-z0-9+.-]*:/i',$location)){return remote_image_url($location);}
    if(str_starts_with($location,'//')){return remote_image_url($p['scheme'].':'.$location);}
    if(str_starts_with($location,'/')){return remote_image_url($origin.$location);}
    if(str_starts_with($location,'?')){return remote_image_url($origin.($p['path']??'/').$location);}
    if(str_starts_with($location,'#')){throw new InvalidArgumentException('Некорректное перенаправление изображения.');}
    $path=$p['path']??'/';$dir=substr($path,0,strrpos($path,'/')+1);
    return remote_image_url($origin.$dir.$location);
}

function remote_image_download(string $url): string
{
    if(!function_exists('curl_init')){throw new InvalidArgumentException('Для загрузки по ссылке включите расширение PHP cURL (extension=curl).');}
    $url=remote_image_url($url);$deadline=microtime(true)+18;$limit=5*1024*1024;
    for($hop=0;$hop<=3;$hop++){
        $p=parse_url($url);$host=$p['host'];$port=$p['scheme']==='https'?443:80;
        $ip=remote_image_resolve($host);$remaining=(int)floor(($deadline-microtime(true))*1000);
        if($remaining<=0){throw new InvalidArgumentException('Истекло время загрузки изображения.');}
        $body='';$location='';$headerBytes=0;$tooLarge=false;$headerTooLarge=false;
        $ch=curl_init($url);
        if(!$ch){throw new InvalidArgumentException('Не удалось открыть соединение.');}
        try{
            $configured=curl_setopt_array($ch,[
                CURLOPT_HTTPGET=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_MAXREDIRS=>0,
                CURLOPT_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTP|CURLPROTO_HTTPS,
                CURLOPT_PROXY=>'',CURLOPT_NOPROXY=>'*',CURLOPT_IPRESOLVE=>CURL_IPRESOLVE_V4,
                CURLOPT_RESOLVE=>[$host.':'.$port.':'.$ip],
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,
                CURLOPT_CONNECTTIMEOUT_MS=>min(5000,$remaining),CURLOPT_TIMEOUT_MS=>$remaining,
                CURLOPT_USERAGENT=>'Arzamas CMS image importer',
                CURLOPT_HTTPHEADER=>['Accept: image/*, application/octet-stream;q=0.5','Accept-Encoding: identity'],
                CURLOPT_HEADERFUNCTION=>function($ch,string $line) use (&$location,&$headerBytes,&$headerTooLarge,&$tooLarge,$limit): int{
                    $n=strlen($line);$headerBytes+=$n;
                    if($headerBytes>65536){$headerTooLarge=true;return 0;}
                    if(preg_match('/\AHTTP\/\S+\s+\d{3}/i',$line)){$location='';}
                    if(stripos($line,'Location:')===0){$location=trim(substr($line,9));}
                    if(stripos($line,'Content-Length:')===0&&preg_match('/\A\d+\z/D',trim(substr($line,15)))&&(float)trim(substr($line,15))>$limit){$tooLarge=true;return 0;}
                    return $n;
                },
                CURLOPT_WRITEFUNCTION=>function($ch,string $chunk) use (&$body,&$tooLarge,$limit): int{
                    $n=strlen($chunk);
                    if(strlen($body)+$n>$limit){$tooLarge=true;return 0;}
                    $body.=$chunk;return $n;
                },
            ]);
            if(!$configured){throw new InvalidArgumentException('Не удалось настроить безопасную загрузку.');}
            $ok=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$peer=curl_getinfo($ch,CURLINFO_PRIMARY_IP);$errno=curl_errno($ch);
        }finally{curl_close($ch);}
        if($tooLarge){throw new InvalidArgumentException('Исходный файл превышает 5 МБ.');}
        if($headerTooLarge){throw new InvalidArgumentException('Слишком большой ответ сервера.');}
        if($ok===false){throw new InvalidArgumentException(in_array($errno,[51,60,77],true)?'Не удалось проверить сертификат HTTPS. Проверьте CA-сертификаты PHP cURL.':'Не удалось скачать изображение (ошибка соединения или тайм-аут).');}
        if($peer!==$ip){throw new InvalidArgumentException('Не удалось подтвердить публичный адрес соединения.');}
        if(in_array($code,[301,302,303,307,308],true)){
            if($hop===3||$location===''){throw new InvalidArgumentException('Слишком много перенаправлений или отсутствует новый адрес.');}
            $next=remote_image_redirect($url,$location);
            if($p['scheme']==='https'&&str_starts_with($next,'http://')){throw new InvalidArgumentException('Переход с HTTPS на HTTP запрещён.');}
            $url=$next;continue;
        }
        if($code!==200||$body===''){throw new InvalidArgumentException('Сервер не вернул изображение (HTTP '.$code.'). Возможно, ресурс запрещает скачивание.');}
        return $body;
    }
    throw new InvalidArgumentException('Не удалось скачать изображение.');
}

function remote_image_prepare(string $url,array $options): array
{
    $source=remote_image_url($url);$raw=remote_image_download($source);
    // Detect the actual bytes, not the extension or remote Content-Type.
    $info=@getimagesizefromstring($raw);
    if(!$info){
        if(strlen($raw)>512*1024||!preg_match('/\A(?:\xEF\xBB\xBF)?\s*</D',$raw)){
            throw new InvalidArgumentException('Адрес не содержит поддерживаемого изображения. Укажите ссылку на сам файл, а не на страницу.');
        }
        $src=svg_data_uri($raw);
        return ['src'=>$src,'source'=>$source,'bytes'=>strlen(base64_decode(substr($src,strpos($src,',')+1),true)),'originalBytes'=>strlen($raw),'notice'=>'SVG проверен и сохранён в векторном виде.'];
    }
    $mime=(new finfo(FILEINFO_MIME_TYPE))->buffer($raw);
    if(!in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)||($info['mime']??'')!==$mime||$info[0]<1||$info[1]<1||$info[0]>10000||$info[1]>10000){
        throw new InvalidArgumentException('Допустимы JPEG, PNG, WebP, GIF и безопасный SVG.');
    }
    // EXIF reader needs a local temporary file. It is always removed.
    $tmp=tmpfile();
    if(!$tmp){throw new InvalidArgumentException('Не удалось создать временный файл.');}
    try{
        if(fwrite($tmp,$raw)!==strlen($raw)||!fflush($tmp)){throw new InvalidArgumentException('Не удалось записать временный файл.');}
        $path=stream_get_meta_data($tmp)['uri'];
        $result=image_optimized_raster(['raw'=>$raw,'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'path'=>$path],$options,true);
        $src=rich_image('data:'.$result['mime'].';base64,'.base64_encode($result['raw']));
        if($src===null){throw new InvalidArgumentException('Изображение не прошло проверку.');}
        return ['src'=>$src,'source'=>$source,'bytes'=>strlen($result['raw']),'originalBytes'=>strlen($raw),'width'=>$result['width'],'height'=>$result['height'],'notice'=>$result['notice']];
    }finally{fclose($tmp);}
}

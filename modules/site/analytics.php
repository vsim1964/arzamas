<?php
declare(strict_types=1);

// Installation-specific preferences live in cms_settings, never in core files.
function analytics_defaults(): array
{
    return ['analytics_host'=>'','analytics_ga_id'=>'','analytics_ga_enabled'=>'0','analytics_ym_id'=>'','analytics_ym_enabled'=>'0'];
}
function analytics_host_valid(string $host): bool
{
    return strlen($host)<=253&&preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?\z/D',$host)===1;
}
function analytics_ga_valid(string $id): bool{return preg_match('/\AG-[A-Z0-9]{1,32}\z/D',$id)===1;}
function analytics_ym_valid(string $id): bool{return preg_match('/\A[1-9][0-9]{0,14}\z/D',$id)===1;}
function analytics_normalize(array $input): array
{
    $out=analytics_defaults();
    foreach($out as $key=>$default){
        if(isset($input[$key])&&!is_string($input[$key])){throw new InvalidArgumentException('Недопустимое значение настройки.');}
        $out[$key]=trim($input[$key]??$default);
    }
    $out['analytics_host']=strtolower($out['analytics_host']);
    $out['analytics_ga_id']=strtoupper($out['analytics_ga_id']);
    foreach(['analytics_ga_enabled','analytics_ym_enabled'] as $key){
        if(!in_array($out[$key],['0','1'],true)){throw new InvalidArgumentException('Недопустимый статус счётчика.');}
    }
    if(($out['analytics_host']!==''&&!analytics_host_valid($out['analytics_host']))||
       ($out['analytics_host']===''&&($out['analytics_ga_enabled']==='1'||$out['analytics_ym_enabled']==='1'))){
        throw new InvalidArgumentException('Укажите домен сайта без протокола, порта и пути (например, example.org).');
    }
    if(($out['analytics_ga_id']!==''||$out['analytics_ga_enabled']==='1')&&!analytics_ga_valid($out['analytics_ga_id'])){
        throw new InvalidArgumentException('Введите идентификатор Google Analytics 4 в формате G-XXXXXXXXXX.');
    }
    if(($out['analytics_ym_id']!==''||$out['analytics_ym_enabled']==='1')&&!analytics_ym_valid($out['analytics_ym_id'])){
        throw new InvalidArgumentException('Введите числовой номер счётчика Яндекс Метрики.');
    }
    return $out;
}
function analytics_save(PDO $pdo,array $input): void
{
    $settings=analytics_normalize($input);
    $pdo->beginTransaction();
    try{
        foreach($settings as $key=>$value){theme_setting_set($pdo,$key,$value);}
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}
// An explicit hostname is mandatory; a copied database on localhost must not
// report traffic to the production property. Only successful public GETs count.
function analytics_active(array $settings,bool $public,array $server,int $status): array
{
    if(!$public||$status!==200||($server['REQUEST_METHOD']??'GET')!=='GET'){return [];}
    try{$s=analytics_normalize(array_intersect_key($settings,analytics_defaults()));}
    catch(InvalidArgumentException $error){return [];}
    $host=strtolower((string)($server['HTTP_HOST']??''));
    if($s['analytics_host']===''||$host!==$s['analytics_host']){return [];}
    $active=[];
    if($s['analytics_ga_enabled']==='1'){$active['ga']=$s['analytics_ga_id'];}
    if($s['analytics_ym_enabled']==='1'){$active['ym']=$s['analytics_ym_id'];}
    return $active;
}
// Preserve the original policy with counters disabled and never allow arbitrary
// inline scripts, unsafe-eval, or weakening of the longread sandbox.
function cms_content_security_policy(string $nonce,array $active=[]): string
{
    $policy="default-src 'self'; style-src 'self' 'nonce-".$nonce."'; style-src-attr 'none'; img-src 'self' data:";
    $scripts=[];$images=[];$connect=[];
    if(isset($active['ga'])){
        $scripts[]='https://www.googletagmanager.com';
        $images=array_merge($images,['https://www.googletagmanager.com','https://*.google-analytics.com']);
        $connect=array_merge($connect,['https://www.googletagmanager.com','https://*.google-analytics.com','https://*.google.com']);
    }
    if(isset($active['ym'])){
        // Documented regional measurement endpoints; no Webvisor origins.
        $hosts=['ru','az','by','co.il','com','com.am','com.ge','com.tr','ee','fr','kg','kz','lt','lv','md','tj','tm','uz'];
        $scripts[]='https://yastatic.net';
        foreach($hosts as $region){
            $origin='mc.yandex.'.$region;
            $scripts[]='https://'.$origin;$images[]='https://'.$origin;
            $connect[]='https://'.$origin;$connect[]='wss://'.$origin;
        }
    }
    if($images){$policy.=' '.implode(' ',$images);}
    $policy.="; base-uri 'self'; frame-ancestors 'none'; form-action 'self'";
    if($scripts){$policy.="; script-src 'self' ".implode(' ',$scripts);}
    if($connect){$policy.="; connect-src 'self' ".implode(' ',$connect);}
    return $policy;
}
function analytics_prepare(bool $public): array
{
    if(!$public){return [];}
    try{$active=analytics_active(seo_settings(),true,$_SERVER,http_response_code()?:200);}
    catch(Throwable $error){error_log('CMS analytics: '.get_class($error));return [];}
    if($active){header('Content-Security-Policy: '.cms_content_security_policy(block_style_nonce(),$active),true);}
    return $active;
}
function analytics_head(array $active): string
{
    if(!$active){return '';}
    $html='<script src="'.e(url('assets/js/analytics.js?v='.CMS_VERSION)).'" defer';
    if(isset($active['ga'])){$html.=' data-ga="'.e($active['ga']).'"';}
    if(isset($active['ym'])){$html.=' data-ym="'.e($active['ym']).'"';}
    return $html."></script>\n";
}
// Inject once into the actual page shell, including an installed custom theme.
// The iframe containing imported HTML is never routed through this function.
function analytics_insert_head(string $html,array $active): string
{
    if(!$active){return $html;}
    $position=stripos($html,'</head>');
    if($position===false){return $html;}
    return substr_replace($html,analytics_head($active),$position,0);
}

<?php
declare(strict_types=1);
require __DIR__.'/core/bootstrap.php';
require_installation();
try{
    $slot=$_GET['slot']??'logo';
    if(!is_string($slot)){http_response_code(404);exit;}
    $name=theme_image_slot($slot,theme_public_state(),site_settings());
    $path=$name===null?null:image_path($name);
    if(!$path||!is_file($path)||!is_readable($path)){http_response_code(404);exit;}
    $types=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    header('Content-Type: '.$types[pathinfo($path,PATHINFO_EXTENSION)]);
    header('Cache-Control: no-store');header('Content-Length: '.filesize($path));readfile($path);
}catch(Throwable $error){http_response_code(503);error_log('CMS logo: '.get_class($error));}

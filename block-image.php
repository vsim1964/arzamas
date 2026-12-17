<?php
declare(strict_types=1);
require __DIR__.'/core/bootstrap.php';require_installation();
try{
    if(!materials_ready()){http_response_code(404);exit;}
    $block=block_find(material_id($_GET['id']??''));
    if(!$block||$block['kind']!=='image_block'||!$block['enabled']){http_response_code(404);exit;}
    $path=image_path($block['body']);
    if(!$path||!is_file($path)||!is_readable($path)||is_link($path)){http_response_code(404);exit;}
    $types=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    header('Content-Type: '.$types[pathinfo($path,PATHINFO_EXTENSION)]);
    header('Cache-Control: no-store');header('Content-Length: '.filesize($path));readfile($path);
}catch(Throwable $error){http_response_code(503);error_log('CMS block image: '.get_class($error));}

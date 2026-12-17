<?php
declare(strict_types=1);
require __DIR__.'/core/bootstrap.php';
try{
    if(!installed()){http_response_code(404);exit;}
    $id=$_GET['module']??null;$name=$_GET['file']??null;
    if(!is_string($id)||!is_string($name)||!extension_valid_id($id)){http_response_code(404);exit;}
    $module=extension_registry()[$id]??null;
    if(!$module||!extension_state($id,site_settings())['enabled']){http_response_code(404);exit;}
    $path=extension_asset_path($module,$name);
    if($path===null){http_response_code(404);exit;}
    header('Content-Type: '.(str_ends_with($name,'.css')?'text/css':'application/javascript').'; charset=UTF-8');
    header('Cache-Control: no-cache');
    header('Content-Length: '.filesize($path));
    readfile($path);
}catch(Throwable $error){http_response_code(404);error_log('CMS extension asset: '.get_class($error));}

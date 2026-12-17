<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/storage.php';
$root=sys_get_temp_dir().'/cms-storage-'.bin2hex(random_bytes(8));
function storage_check(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}}
try{
    foreach(['/config','/uploads','/site/config','/site/uploads'] as $dir){mkdir($root.$dir,0700,true);}
    file_put_contents($root.'/site/config/.htaccess',"Require all denied\n");
    file_put_contents($root.'/site/uploads/.htaccess',"Require all denied\n");
    storage_check(storage_protected_directory($root.'/site/uploads'),'protected storage');
    storage_check(storage_config_path($root)===$root.'/site/config/local.php','new config path');
    file_put_contents($root.'/config/local.php','legacy');
    storage_check(storage_config_path($root)===$root.'/config/local.php','legacy config path');
    rename($root.'/config/local.php',$root.'/site/config/local.php');
    storage_check(storage_config_path($root)===$root.'/site/config/local.php','moved config');
    $name=str_repeat('a',32).'.png';
    storage_check(storage_image_path($root,$name)===$root.'/site/uploads/'.$name,'new image path');
    file_put_contents($root.'/uploads/'.$name,'test');
    storage_check(storage_image_path($root,$name)===$root.'/uploads/'.$name,'legacy image path');
    rename($root.'/uploads/'.$name,$root.'/site/uploads/'.$name);
    storage_check(storage_image_path($root,$name)===$root.'/site/uploads/'.$name,'moved image');
    storage_check(storage_image_path($root,'../local.php')===null,'reject traversal');
    echo "PASS: isolated storage and legacy paths\n";
}finally{
    foreach(['/site/uploads/'.($name??''), '/site/config/local.php','/config/local.php','/uploads/'.($name??''),'/site/config/.htaccess','/site/uploads/.htaccess'] as $file){if(is_file($root.$file)){unlink($root.$file);}}
    foreach(['/site/uploads','/site/config','/site','/uploads','/config',''] as $dir){if(is_dir($root.$dir)){rmdir($root.$dir);}}
}

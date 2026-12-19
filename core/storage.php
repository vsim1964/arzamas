<?php
declare(strict_types=1);

// A new installation writes only into site/. Old installations remain readable
// until the administrator moves their files with the offline migration tool.
function storage_config_path(string $root): string
{
    $primary=$root.'/site/config/local.php';
    $legacy=$root.'/config/local.php';
    if(is_file($primary)||is_link($primary)){return $primary;}
    return is_file($legacy)||is_link($legacy)?$legacy:$primary;
}
function storage_upload_directory(string $root): string{return $root.'/site/uploads';}
function storage_image_name(string $name): bool
{
    return preg_match('/\A[a-f0-9]{32}\.(jpg|png|webp|gif)\z/D',$name)===1;
}
function storage_image_path(string $root,string $name): ?string
{
    if(!storage_image_name($name)){return null;}
    if(is_link($root.'/site')||is_link($root.'/site/uploads')||is_link($root.'/uploads')){return null;}
    $primary=storage_upload_directory($root).'/'.$name;
    $legacy=$root.'/uploads/'.$name;
    if(is_link($primary)||is_link($legacy)){return null;}
    if(is_file($primary)){return $primary;}
    return is_file($legacy)?$legacy:$primary;
}
function storage_protected_directory(string $path): bool
{
    return is_dir($path)&&!is_link($path)&&is_file($path.'/.htaccess')&&!is_link($path.'/.htaccess')
        &&trim((string)file_get_contents($path.'/.htaccess'))==='Require all denied';
}

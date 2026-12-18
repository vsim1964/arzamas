<?php
declare(strict_types=1);
// Offline, explicit selection only. Preserve names, format, references and backups.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/bootstrap.php';
try{
    if(!installed()){throw new RuntimeException('CMS is not installed.');}
    $args=array_slice($argv,1);$apply=false;$backup=null;$names=[];
    foreach($args as $arg){
        if($arg==='--apply'){$apply=true;}
        elseif(str_starts_with($arg,'--backup=')){$backup=realpath(substr($arg,9));}
        elseif(storage_image_name($arg)){$names[$arg]=$arg;}
        else{throw new RuntimeException('Usage: php tools/optimize-existing-images.php [--apply --backup=existing-directory-outside-site] filename.webp ...');}
    }
    if(!$names){throw new RuntimeException('Specify one or more exact storage filenames. No changes by default.');}
    if($apply){
        $root=str_replace('\\','/',(string)realpath(CMS_ROOT));$dest=str_replace('\\','/',(string)$backup);
        if(!$backup||!is_dir($backup)||!is_writable($backup)||strtolower($dest)===strtolower($root)||str_starts_with(strtolower($dest).'/',strtolower($root).'/')){
            throw new RuntimeException('Use an existing writable backup directory outside the site.');
        }
    }
    $options=image_optimization_settings(site_settings());$options['enabled']=true;
    $failed=false;
    foreach($names as $name){
        $tmp=null;
        try{
            $path=image_path($name);
            if(!$path||!is_file($path)||is_link($path)||!storage_protected_directory(dirname($path))){throw new RuntimeException('Missing or unprotected image.');}
            $size=filesize($path);if(!$size||$size>5242880){throw new RuntimeException('Invalid image size.');}
            $raw=file_get_contents($path);$info=@getimagesizefromstring($raw);
            $mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'][pathinfo($name,PATHINFO_EXTENSION)];
            if(!$info||($info['mime']??'')!==$mime||max($info[0],$info[1])>10000){throw new RuntimeException('Invalid image format.');}
            $result=image_optimized_raster(['raw'=>$raw,'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'path'=>$path],$options);
            $length=strlen($result['raw']);
            // No rename or database changes: conversion requires normal editor upload.
            if($result['mime']!==$mime){echo "$name: SKIP (format conversion; re-upload through editor).\n";continue;}
            if($length>=strlen($raw)){echo "$name: unchanged. ".$result['notice']."\n";continue;}
            echo "$name: ".strlen($raw)." -> $length bytes. ".$result['notice']."\n";
            if(!$apply){continue;}
            $backupFile=$backup.DIRECTORY_SEPARATOR.$name;
            $handle=@fopen($backupFile,'xb');
            if(!$handle){throw new RuntimeException('Backup already exists or cannot be created; no replacement.');}
            try{if(fwrite($handle,$raw)!==strlen($raw)||!fflush($handle)){throw new RuntimeException('Backup write failed.');}}finally{fclose($handle);}
            if(!hash_equals(hash('sha256',$raw),hash_file('sha256',$backupFile))){throw new RuntimeException('Backup verification failed.');}
            $tmp=tempnam(dirname($path),'opt-');
            if(!$tmp||realpath(dirname($tmp))!==realpath(dirname($path))||file_put_contents($tmp,$result['raw'])!==$length||!hash_equals(hash('sha256',$result['raw']),hash_file('sha256',$tmp))){throw new RuntimeException('Replacement verification failed.');}
            if(!hash_equals(hash('sha256',$raw),hash_file('sha256',$path))||!@rename($tmp,$path)){throw new RuntimeException('Original changed or replacement failed; backup retained.');}
            $tmp=null;echo "Applied. Original in backup directory.\n";
        }catch(Throwable $e){$failed=true;fwrite(STDERR,$name.': '.$e->getMessage().PHP_EOL);}
        finally{if($tmp&&is_file($tmp)){@unlink($tmp);}}
    }
    exit($failed?1:0);
}catch(Throwable $e){fwrite(STDERR,$e->getMessage().PHP_EOL);exit(1);}

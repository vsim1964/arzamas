<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/storage.php';
$root=realpath(__DIR__.'/..');
$arguments=array_slice($argv,1);
if(array_diff($arguments,['--apply','--include-extensions'])){
    fwrite(STDERR,"Usage: php tools/migrate-storage.php [--apply] [--include-extensions]\n");exit(2);
}
$apply=in_array('--apply',$arguments,true);
$extensions=in_array('--include-extensions',$arguments,true);
$plan=[];$warnings=[];
try{
    if(!$root){throw new RuntimeException('Installation root not found.');}
    foreach(['site/config','site/uploads','site/extensions'] as $dir){
        if(!storage_protected_directory($root.'/'.$dir)){throw new RuntimeException('Missing protected directory: '.$dir);}
    }
    foreach(['config','uploads','extensions','site'] as $dir){if(is_link($root.'/'.$dir)){throw new RuntimeException('Symbolic directory refused: '.$dir);}}
    $add=static function(string $from,string $to,bool $directory=false) use(&$plan,$root):void{
        $source=$root.'/'.$from;$target=$root.'/'.$to;
        if(is_link($source)||($directory?!is_dir($source):!is_file($source))){throw new RuntimeException('Invalid source: '.$from);}
        if(file_exists($target)||is_link($target)){throw new RuntimeException('Destination exists: '.$to.'; compare manually. Nothing overwritten.');}
        if(!is_writable(dirname($source))||!is_writable(dirname($target))){throw new RuntimeException('Directory not writable: '.$from);}
        $plan[]=[$from,$to,$directory];
    };
    foreach(is_dir($root.'/uploads')?(scandir($root.'/uploads')?:[]):[] as $name){
        if(in_array($name,['.','..','.htaccess'],true)){continue;}
        if(storage_image_name($name)){$add('uploads/'.$name,'site/uploads/'.$name);}
        else{$warnings[]='Unrecognized upload left untouched: '.$name;}
    }
    foreach(is_dir($root.'/extensions')?(scandir($root.'/extensions')?:[]):[] as $name){
        if(in_array($name,['.','..','.htaccess'],true)){continue;}
        if(!$extensions){$warnings[]='Legacy extension left in place: '.$name;continue;}
        $dir=$root.'/extensions/'.$name;
        if(!preg_match('/\A[a-z][a-z0-9_]{0,39}\z/D',$name)||!is_dir($dir)||is_link($dir)||!is_file($dir.'/module.json')||!is_file($dir.'/module.php')){
            $warnings[]='Unrecognized extension left untouched: '.$name;continue;
        }
        $add('extensions/'.$name,'site/extensions/'.$name,true);
    }
    // Move the credential file last; never read or print its contents.
    if(is_file($root.'/config/local.php')||is_link($root.'/config/local.php')){$add('config/local.php','site/config/local.php');}
    foreach($warnings as $warning){echo $warning."\n";}
    echo count($plan)." item(s) to move; ".($apply?'APPLY (Apache must be stopped)':'DRY RUN')."\n";
    if(!$apply){echo "No changes. Back up the installation and stop Apache before --apply.\n";exit(0);}
    $lock=fopen($root.'/site/config/.install.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){throw new RuntimeException('Installation is busy.');}
    try{
        foreach($plan as [$from,$to,$directory]){
            clearstatcache();
            $source=$root.'/'.$from;$target=$root.'/'.$to;
            if(is_link($source)||file_exists($target)||is_link($target)||!@rename($source,$target)){
                throw new RuntimeException('Move stopped at '.$from.'. Completed moves remain readable; resolve the conflict and rerun.');
            }
            if(!$directory&&$to==='site/config/local.php'){@chmod($target,0600);}
            echo "Moved ".$from." -> ".$to."\n";
        }
    }finally{flock($lock,LOCK_UN);fclose($lock);}
    echo "Done. Restart Apache and verify the site. Database unchanged.\n";
}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}

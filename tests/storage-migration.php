<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$source=dirname(__DIR__);
$root=sys_get_temp_dir().'/arzamas-move-'.bin2hex(random_bytes(8));
function verify_move(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function run_move(string $root,array $args=[]):array{
    $process=proc_open([PHP_BINARY,$root.'/tools/migrate-storage.php',...$args],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root);
    if(!is_resource($process)){throw new RuntimeException('Cannot start PHP subprocess');}
    fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
    $status=proc_close($process);clearstatcache();return [$status,$out.$err];
}
try{
    foreach(['core','tools','config','uploads','extensions/example','site/config','site/uploads','site/extensions'] as $dir){if(!mkdir($root.'/'.$dir,0700,true)){throw new RuntimeException('Cannot create fixture: '.$dir);}}
    foreach(['core/storage.php','tools/migrate-storage.php'] as $file){if(!copy($source.'/'.$file,$root.'/'.$file)){throw new RuntimeException('Cannot copy '.$file);}}
    foreach(['site/config','site/uploads','site/extensions'] as $dir){file_put_contents($root.'/'.$dir.'/.htaccess',"Require all denied\n");}
    $image=str_repeat('a',32).'.png';$secret='fixture-config-not-to-be-printed';
    file_put_contents($root.'/config/local.php',$secret);
    file_put_contents($root.'/uploads/'.$image,'image fixture');
    file_put_contents($root.'/uploads/unknown.txt','leave');
    file_put_contents($root.'/extensions/example/module.json','{}');
    file_put_contents($root.'/extensions/example/module.php','<?php');
    [$status,$out]=run_move($root);verify_move($status===0&&str_contains($out,'DRY RUN')&&is_file($root.'/config/local.php')&&is_file($root.'/uploads/'.$image)&&!file_exists($root.'/site/uploads/'.$image),'dry run changes nothing');
    file_put_contents($root.'/site/config/local.php','destination');
    [$status,$out]=run_move($root,['--apply']);verify_move($status!==0&&file_get_contents($root.'/site/config/local.php')==='destination'&&file_get_contents($root.'/config/local.php')===$secret&&is_file($root.'/uploads/'.$image)&&!file_exists($root.'/site/uploads/'.$image),'late conflict prevents all moves');
    unlink($root.'/site/config/local.php');
    file_put_contents($root.'/site/uploads/.htaccess','Require all granted');
    [$status,$out]=run_move($root,['--apply']);verify_move($status!==0&&is_file($root.'/uploads/'.$image),'unprotected destination refused');
    file_put_contents($root.'/site/uploads/.htaccess',"Require all denied\n");
    [$status,$out]=run_move($root,['--apply']);verify_move($status===0&&!file_exists($root.'/config/local.php')&&file_get_contents($root.'/site/config/local.php')===$secret&&!str_contains($out,$secret),'config moved without exposing contents');
    verify_move(!file_exists($root.'/uploads/'.$image)&&file_get_contents($root.'/site/uploads/'.$image)==='image fixture','image moved unchanged');
    verify_move(is_file($root.'/uploads/unknown.txt')&&is_dir($root.'/extensions/example'),'unknown files and extensions left alone');
    [$status,$out]=run_move($root,['--apply','--include-extensions']);verify_move($status===0&&!is_dir($root.'/extensions/example')&&is_file($root.'/site/extensions/example/module.php'),'extension moves only on explicit request');
    [$status,$out]=run_move($root,['--apply','--include-extensions']);verify_move($status===0&&str_contains($out,'0 item(s) to move'),'safe repeated run');
}finally{
    if(is_dir($root)){
        $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $file){if($file->isDir()&&!$file->isLink()){rmdir($file->getPathname());}else{unlink($file->getPathname());}}
        rmdir($root);
    }
}

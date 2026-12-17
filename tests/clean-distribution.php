<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=__DIR__.'/..';
$allowed=['.htaccess','README.md','backups/.htaccess','config/.htaccess','extensions/.htaccess','logs/.htaccess','themes/.htaccess','uploads/.htaccess'];
$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/site',FilesystemIterator::SKIP_DOTS));
foreach($it as $file){$path=str_replace('\\','/',substr($file->getPathname(),strlen($root.'/site/')));if(!in_array($path,$allowed,true)){throw new RuntimeException('Unexpected instance file: '.$path);}}
foreach(['/config/local.php','/site/config/local.php'] as $path){if(file_exists($root.$path)){throw new RuntimeException('Already installed');}}
echo "PASS: clean instance file tree\n";

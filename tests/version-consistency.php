<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/bootstrap.php';

if(CMS_DISPLAY_VERSION!==CMS_VERSION){
    throw new RuntimeException('Displayed CMS version differs from core version.');
}
$bootstrap=file_get_contents(__DIR__.'/../core/bootstrap.php');
if(!preg_match('/^const CMS_DISPLAY_VERSION = CMS_VERSION;$/m',$bootstrap)){
    throw new RuntimeException('Display version must be an alias, not a separate release number.');
}
echo "PASS: one core version for display and update: ".CMS_VERSION.PHP_EOL;

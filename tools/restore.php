<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/bootstrap.php';
require __DIR__.'/../modules/site/restore.php';
if($argc!==4){fwrite(STDERR,"Usage: php tools/restore.php BACKUP.json NEW_DATABASE CLEAN_CMS_DIRECTORY\n");exit(1);}
try{
    if(!installed()||!materials_ready()){throw new RuntimeException('Запустите из рабочей CMS с текущей схемой.');}
    $data=backup_read($argv[1]);
    restore_snapshot($data,$argv[2],$argv[3]);
    echo "OK: новая независимая установка восстановлена. Рабочая CMS не изменена.\n";
}catch(Throwable $e){fwrite(STDERR,"Restore failed: ".($e instanceof InvalidArgumentException?$e->getMessage():get_class($e))."\n");exit(1);}

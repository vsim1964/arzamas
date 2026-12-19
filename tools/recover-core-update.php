<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
$root=dirname(__DIR__);
require $root.'/core/storage.php';
require $root.'/modules/site/update-package.php';
require $root.'/modules/site/core-installer.php';
try{
    $base=core_update_journal_root($root);
    $lock=fopen($base.'/.core-update.lock','c+b');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){throw new RuntimeException('Остановите Apache перед восстановлением.');}
    $marker=$base.'/.core-update-pending';
    if(!is_file($marker)||is_link($marker)){throw new RuntimeException('Нет незавершённого обновления.');}
    $id=trim((string)file_get_contents($marker));
    if(!preg_match('/\A\.core-update-[a-f0-9]{32}\z/D',$id)){throw new RuntimeException('Повреждён маркер обновления.');}
    $job=$base.'/'.$id;
    if(!is_dir($job)||is_link($job)){throw new RuntimeException('Журнал недоступен.');}
    $j=json_decode((string)file_get_contents($job.'/journal.json'),true,32,JSON_THROW_ON_ERROR);
    if(!is_array($j['records']??null)){throw new RuntimeException('Неверный журнал.');}
    foreach($j['records'] as $i=>$r){
        if(!is_array($r)||!is_string($r['path']??null)||!update_core_path($r['path'])||
           !is_int($r['mode']??null)||(isset($r['old'])&&($r['old']!=='old-'.$i||!is_string($r['old_hash']??null)))){
            throw new RuntimeException('Неверная запись журнала.');
        }
    }
    if(isset($j['db'])){
        require_once $root.'/core/database.php';
        $configPath=storage_config_path($root);
        if(is_link($configPath)||!is_file($configPath)){throw new RuntimeException('Конфигурация недоступна.');}
        $config=require $configPath;
        $pdo=connect_database($config['database']);$dbLock=core_migration_lock($pdo);
        core_migration_rollback($root,$pdo,$j['db']);
    }
    core_update_rollback($root,$job,$j['records']);
    if(!unlink($marker)){throw new RuntimeException('Не удалось снять маркер.');}
    echo "Восстановление завершено. Проверьте сайт после запуска Apache.\n";
}catch(Throwable $e){fwrite(STDERR,($e instanceof PDOException?"Ошибка подключения или восстановления БД.":$e->getMessage())."\n");exit(1);}

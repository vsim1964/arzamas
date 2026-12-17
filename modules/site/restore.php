<?php
declare(strict_types=1);

// Called exclusively from the CLI. Never replace an installed site or nonempty DB.
function restore_snapshot(array $data,string $databaseName,string $targetDirectory): void
{
    if(PHP_SAPI!=='cli'){throw new RuntimeException('Восстановление разрешено только из командной строки.');}
    $source=config()['database'];
    if(!valid_database_name($databaseName)||strcasecmp($databaseName,$source['name'])===0){throw new InvalidArgumentException('Укажите отдельную пустую базу данных, не рабочую базу CMS.');}
    $target=realpath($targetDirectory);
    if(!$target||strcasecmp($target,(string)realpath(CMS_ROOT))===0||!is_file($target.'/core/bootstrap.php')||!storage_protected_directory($target.'/site/config')||!storage_protected_directory(storage_upload_directory($target))){
        throw new InvalidArgumentException('Укажите отдельную папку чистого клона CMS этой версии.');
    }
    $bootstrap=file_get_contents($target.'/core/bootstrap.php');
    if(!is_string($bootstrap)||!str_contains($bootstrap,"const CMS_SCHEMA_VERSION = ".CMS_SCHEMA_VERSION.";")){throw new InvalidArgumentException('Версия схемы целевого клона не совпадает.');}
    if(is_file(storage_config_path($target))||is_link(storage_config_path($target))){throw new InvalidArgumentException('Целевая CMS уже установлена.');}
    foreach([storage_upload_directory($target),$target.'/uploads'] as $dir){
        if(is_link($dir)||(is_dir($dir)&&array_diff(scandir($dir)?:[],['.','..','.htaccess']))){throw new InvalidArgumentException('Целевые папки изображений должны быть пустыми.');}
    }
    $lock=fopen($target.'/site/config/.install.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){throw new RuntimeException('Не удалось заблокировать целевую установку.');}
    $pdo=null;$created=[];$written=[];$temporary=null;$dbLock=null;
    try{
        clearstatcache();
        if(is_file(storage_config_path($target))||is_link(storage_config_path($target))){throw new InvalidArgumentException('Целевая CMS уже установлена.');}
        $db=$source;$db['name']=$databaseName;$pdo=connect_database($db);
        $dbLock='cms_schema_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
        $q=$pdo->prepare('SELECT GET_LOCK(?,10)');$q->execute([$dbLock]);if((int)$q->fetchColumn()!==1){$dbLock=null;throw new RuntimeException('Целевая база занята.');}
        if($pdo->query('SHOW TABLES')->fetchColumn()!==false){throw new InvalidArgumentException('Целевая база данных должна быть полностью пустой.');}
        foreach(glob(CMS_ROOT.'/database/migrations/*.sql')?:[] as $file){
            if(basename($file)==='016_material_review.sql'){continue;}
            $sql=file_get_contents($file);if($sql===false){throw new RuntimeException('Не найдена схема.');}
            foreach(explode(';',$sql) as $statement){
                $statement=trim($statement);if($statement===''){continue;}
                if(!preg_match('/\ACREATE TABLE (?:IF NOT EXISTS )?(cms_[a-z_]+)\s*\(/i',$statement,$match)||!in_array($match[1],backup_tables(),true)){throw new RuntimeException('Недопустимая команда схемы.');}
                $pdo->exec(preg_replace('/\ACREATE TABLE IF NOT EXISTS /i','CREATE TABLE ',$statement));$created[]=$match[1];
            }
        }
        if(count($created)!==count(backup_tables())){throw new RuntimeException('Неполная схема.');}
        apply_sql_file($pdo,'016_material_review.sql');
        $pdo->beginTransaction();
        foreach(backup_tables() as $table){
            $columns=$pdo->query('SHOW COLUMNS FROM `'.$table.'`')->fetchAll(PDO::FETCH_COLUMN);
            $q=$pdo->prepare('INSERT INTO `'.$table.'` (`'.implode('`,`',$columns).'`) VALUES('.implode(',',array_fill(0,count($columns),'?')).')');
            if($table==='cms_login_attempts'){continue;}
            foreach($data['tables'][$table] as $row){
                if(count($row)!==count($columns)||array_diff($columns,array_keys($row))){throw new InvalidArgumentException('Столбцы не совпадают: '.$table);}
                if($table==='cms_user_state'){$row['auth_version']=bin2hex(random_bytes(16));if(($row['blocked']??0)!==0&&($row['blocked']??0)!=='0'&&($row['blocked']??0)!==1&&($row['blocked']??0)!=='1'){throw new InvalidArgumentException('Некорректная блокировка.');}}
                $q->execute(array_map(fn($column)=>$row[$column],$columns));
            }
        }
        material_backfill_aliases($pdo);
        // Start with fresh sessions and a visible site; preserve all other settings.
        $pdo->exec("UPDATE cms_user_state s JOIN cms_users u ON u.id=s.user_id SET s.blocked=0 WHERE u.role='administrator'");
        $q=$pdo->prepare('INSERT INTO cms_user_state(user_id,blocked,auth_version) VALUES(?,0,?)');
        foreach($pdo->query('SELECT u.id FROM cms_users u LEFT JOIN cms_user_state s ON s.user_id=u.id WHERE s.user_id IS NULL')->fetchAll(PDO::FETCH_COLUMN) as $id){$q->execute([$id,bin2hex(random_bytes(16))]);}
        theme_setting_set($pdo,'maintenance','0');
        foreach($data['files'] as $name=>$file){
            $path=storage_upload_directory($target).'/'.$name;
            $stream=fopen($path,'xb');if(!$stream){throw new RuntimeException('Не удалось создать изображение.');}
            $written[]=$path;
            $raw=base64_decode($file['data'],true);
            try{if($raw===false||fwrite($stream,$raw)!==strlen($raw)){throw new RuntimeException('Не удалось записать изображение.');}}finally{fclose($stream);}
        }
        $content="<?php\ndeclare(strict_types=1);\nreturn ".var_export(['database'=>$db],true).";\n";
        $temporary=$target.'/site/config/local.php.'.bin2hex(random_bytes(8)).'.tmp';
        if(file_put_contents($temporary,$content,LOCK_EX)!==strlen($content)){throw new RuntimeException('Не удалось создать конфигурацию.');}
        @chmod($temporary,0600);
        $pdo->commit();
        if(is_file(storage_config_path($target))||is_link(storage_config_path($target))||!rename($temporary,$target.'/site/config/local.php')){throw new RuntimeException('Не удалось сохранить конфигурацию.');}
        $temporary=null;
    }catch(Throwable $e){
        if($pdo){if($pdo->inTransaction()){$pdo->rollBack();}foreach(array_reverse($created) as $table){try{$pdo->exec('DROP TABLE `'.$table.'`');}catch(Throwable $cleanup){fwrite(STDERR,"Не удалось очистить созданную таблицу ".$table."\n");}}}
        foreach($written as $path){@unlink($path);}throw $e;
    }finally{
        if($temporary!==null){@unlink($temporary);}
        if($pdo&&$dbLock!==null){$q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$dbLock]);}
        flock($lock,LOCK_UN);fclose($lock);
    }
}

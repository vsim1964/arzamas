<?php
declare(strict_types=1);

// Only reversible, additive DDL is supported by the web installer.
// No executable SQL or PHP from the package is run as a migration.
function core_migration_identifier(mixed $name,bool $table=false): string
{
    if(!is_string($name)||!preg_match($table?'/\Acms_[a-z0-9_]{1,60}\z/D':'/\A[a-z][a-z0-9_]{0,63}\z/D',$name)||$name==='cms_schema_migrations'){
        throw new InvalidArgumentException('Недопустимое имя в миграции.');
    }
    return $name;
}
function core_migration_plan(array $plan): array
{
    if(!array_is_list($plan)||!$plan||count($plan)>100){throw new InvalidArgumentException('Некорректный план миграции.');}
    $seen=[];
    foreach($plan as $op){
        if(!is_array($op)||($op['op']??null)!=='add_column'||count($op)!==4){throw new InvalidArgumentException('Поддерживается только добавление столбцов.');}
        $table=core_migration_identifier($op['table']??null,true);
        $column=core_migration_identifier($op['column']??null);
        if(!in_array($op['type']??null,['TEXT','INT','BIGINT','VARCHAR(255)','DATETIME','TINYINT'],true)||isset($seen[$table.'.'.$column])){
            throw new InvalidArgumentException('Недопустимый тип или повтор столбца.');
        }
        $seen[$table.'.'.$column]=true;
    }
    return $plan;
}
function core_migration_package(ZipArchive $zip,array $m): array
{
    $plans=[];$all=[];
    if($m['to_schema']-$m['from_schema']>20){throw new InvalidArgumentException('Слишком много миграций в одном пакете.');}
    for($v=$m['from_schema']+1;$v<=$m['to_schema'];$v++){
        $p=sprintf('database/upgrade/%03d.json',$v);
        $raw=$zip->getFromName('core/'.$p,65537);
        if(!is_string($raw)||strlen($raw)>65536||!isset($m['files'][$p])||!hash_equals($m['files'][$p],hash('sha256',$raw))){
            throw new InvalidArgumentException('Отсутствует проверенный план миграции '.$v.'.');
        }
        $plans[$v]=core_migration_plan(json_decode($raw,true,16,JSON_THROW_ON_ERROR));
        $all=array_merge($all,$plans[$v]);
    }
    if($all){core_migration_plan($all);}
    return $plans;
}
function core_migration_version(PDO $pdo): int
{
    return (int)$pdo->query('SELECT COALESCE(MAX(version),0) FROM cms_schema_migrations')->fetchColumn();
}
function core_migration_lock(PDO $pdo): string
{
    $lock='cms_schema_'.substr(hash('sha256',(string)$pdo->query('SELECT DATABASE()')->fetchColumn()),0,40);
    $q=$pdo->prepare('SELECT GET_LOCK(?,0)');$q->execute([$lock]);
    if((int)$q->fetchColumn()!==1){throw new InvalidArgumentException('База занята другим обновлением.');}
    return $lock;
}
function core_migration_unlock(PDO $pdo,string $lock): void
{
    $q=$pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([$lock]);
}
function core_migration_column(PDO $pdo,array $op): bool
{
    $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $q->execute([$op['table'],$op['column']]);return (int)$q->fetchColumn()>0;
}
function core_migration_preflight(PDO $pdo,array $plans,int $from): void
{
    if(core_migration_version($pdo)!==$from){throw new InvalidArgumentException('Схема базы изменилась.');}
    foreach($plans as $plan){foreach($plan as $op){
        $q=$pdo->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND TABLE_TYPE='BASE TABLE'");
        $q->execute([$op['table']]);
        if($q->fetchColumn()!=='InnoDB'||core_migration_column($pdo,$op)){throw new InvalidArgumentException('Миграция несовместима с текущей таблицей: '.$op['table'].'.'.$op['column']);}
    }}
}
function core_migration_apply(PDO $pdo,array $plans,?callable $afterChange=null): void
{
    foreach($plans as $v=>$plan){
        foreach($plan as $op){
            $pdo->exec('ALTER TABLE `'.$op['table'].'` ADD COLUMN `'.$op['column'].'` '.$op['type'].' NULL');
            if($afterChange){$afterChange('database/'.$v.'/'.$op['column']);}
        }
        $q=$pdo->prepare('INSERT INTO cms_schema_migrations(version) VALUES(?)');$q->execute([$v]);
    }
}
function core_migration_identity(string $root,PDO $pdo): array
{
    $path=storage_config_path($root);
    if(!is_file($path)||is_link($path)){throw new RuntimeException('Конфигурация базы недоступна.');}
    return ['database'=>(string)$pdo->query('SELECT DATABASE()')->fetchColumn(),'config_hash'=>hash_file('sha256',$path)];
}
function core_migration_rollback(string $root,PDO $pdo,array $db): void
{
    if(core_migration_identity($root,$pdo)!==($db['identity']??null)||!is_int($db['from']??null)||!is_int($db['to']??null)||
       $db['to']<=$db['from']||$db['to']-$db['from']>20||!is_array($db['plans']??null)||
       array_keys($db['plans'])!==range($db['from']+1,$db['to'])){
        throw new RuntimeException('Неверная база или журнал миграций.');
    }
    $version=core_migration_version($pdo);
    if($version<$db['from']||$version>$db['to']){throw new RuntimeException('Версия базы вне диапазона журнала.');}
    $ops=[];foreach($db['plans'] as $plan){$ops=array_merge($ops,core_migration_plan($plan));}
    foreach(array_reverse(core_migration_plan($ops)) as $op){
        if(core_migration_column($pdo,$op)){
            $pdo->exec('ALTER TABLE `'.$op['table'].'` DROP COLUMN `'.$op['column'].'`');
        }
    }
    $q=$pdo->prepare('DELETE FROM cms_schema_migrations WHERE version>? AND version<=?');$q->execute([$db['from'],$db['to']]);
    if(core_migration_version($pdo)!==$db['from']){throw new RuntimeException('Не удалось вернуть версию схемы.');}
}

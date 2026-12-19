<?php
declare(strict_types=1);

// Local diagnostics only: do not read credentials, logs or make outbound HTTP requests.
function security_diagnostics(string $root,array $server): array
{
    $rows=[];
    $add=static function(string $label,string $status,string $detail) use (&$rows): void {
        $rows[]=['label'=>$label,'status'=>$status,'detail'=>$detail];
    };
    $rootRules=$root.'/.htaccess';
    $rules=is_file($rootRules)&&!is_link($rootRules)?@file_get_contents($rootRules):false;
    $add('Корневой .htaccess',is_string($rules)&&str_contains($rules,'site/(?:backups|config|extensions|logs|uploads)')&&str_contains($rules,'cms-backup-')?'ok':'warn',
        'Наличие файла не доказывает, что Apache применяет правила. Проверьте HTTP-доступ отдельно.');
    foreach(['config','uploads','extensions','site/config','site/uploads','site/extensions','site/backups','site/logs'] as $dir){
        $ok=storage_protected_directory($root.'/'.$dir)&&!is_link($root.'/site');
        $add($dir,$ok?'ok':'warn',$ok?'В каталоге есть правило Require all denied.':'Проверьте наличие каталога, .htaccess и отсутствие символических ссылок.');
    }
    $config=storage_config_path($root);
    $add('Локальная конфигурация',is_file($config)&&!is_link($config)?'ok':'warn','Проверяется наличие обычного файла, содержимое не читается.');
    foreach(['site/config','site/uploads','admin','core','modules'] as $dir){
        $path=$root.'/'.$dir;
        $add('Запись: '.$dir,is_dir($path)&&is_writable($path)&&!is_link($path)?'ok':'warn','Права записи нужны для соответствующих операций CMS; не назначайте 777.');
    }
    if(PHP_OS_FAMILY!=='Windows'){
        $unsafe=false;
        foreach([$config,$root.'/site/config',$root.'/site/uploads',$root.'/admin',$root.'/core',$root.'/modules'] as $path){
            $mode=@fileperms($path);
            if($mode===false||($mode&0002)!==0){$unsafe=true;}
        }
        $add('Права на запись для всех',$unsafe?'warn':'ok','Проверены только указанные каталоги и конфигурация, не все файлы.');
    }
    $unexpected=0;
    foreach(['site/uploads','uploads'] as $dir){
        $path=$root.'/'.$dir;
        if(!is_dir($path)||is_link($path)||!is_readable($path)){continue;}
        try{foreach(new DirectoryIterator($path) as $file){
            if($file->isDot()||$file->getFilename()==='.htaccess'){continue;}
            if($file->isLink()||!$file->isFile()||!storage_image_name($file->getFilename())){$unexpected++;}
        }}catch(UnexpectedValueException){$unexpected++;}
    }
    $add('Посторонние файлы в загрузках',$unexpected?'warn':'ok',$unexpected?'Найдено: '.$unexpected.'. Проверьте через файловый менеджер.':'Не найдено файлов с неожиданными именами или ссылок. Это проверка имён, не антивирус.');
    $https=in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true);
    $add('Протокол',$https?'ok':'info',$https?'HTTPS':'HTTP: данные сеанса передаются без шифрования. CMS работает, HTTPS рекомендуется.');
    $add('Вывод ошибок PHP',in_array(strtolower((string)ini_get('display_errors')),['','0','off'],true)?'ok':'warn','В публичных ответах ошибки не должны показывать пути и реквизиты.');
    $cookie=session_get_cookie_params();
    $sessionOk=(bool)ini_get('session.use_only_cookies')&&(bool)ini_get('session.use_strict_mode')&&!ini_get('session.use_trans_sid')&&$cookie['httponly']&&($cookie['samesite']??'')==='Lax'&&(!$https||$cookie['secure']);
    $add('Параметры сессии',$sessionOk?'ok':'warn','Strict mode, только cookie, HttpOnly, SameSite=Lax; Secure при HTTPS.');
    return $rows;
}

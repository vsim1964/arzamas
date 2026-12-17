<?php
declare(strict_types=1);

// All requests through bootstrap share the same filesystem lock. An installer
// acquires it exclusively; an interrupted update blocks subsequent requests.
function core_update_guard(string $root): void
{
    if(PHP_SAPI==='cli'||(!is_file($root.'/site/config/local.php')&&!is_file($root.'/config/local.php'))){return;}
    $dir=$root.'/site/config';
    if(!is_dir($dir)||is_link($dir)||is_link($root.'/site')||is_link($dir.'/.core-update.lock')){
        http_response_code(503);exit('Каталог блокировки обновлений недоступен.');
    }
    $handle=@fopen($dir.'/.core-update.lock','c+b');
    if(!$handle||!flock($handle,LOCK_SH|LOCK_NB)||file_exists($dir.'/.core-update-pending')){
        http_response_code(503);header('Retry-After: 60');exit('Обновление CMS или требуется восстановление. См. docs/CORE_UPDATES.md.');
    }
    $GLOBALS['cms_core_update_lock']=$handle;
}

function core_update_exclusive(): void
{
    $h=$GLOBALS['cms_core_update_lock']??null;
    if(!is_resource($h)||!flock($h,LOCK_EX|LOCK_NB)){
        throw new InvalidArgumentException('Другой запрос работает с сайтом. Закройте другие вкладки и повторите установку.');
    }
}

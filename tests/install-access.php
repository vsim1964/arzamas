<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = sys_get_temp_dir() . '/arz-install-' . bin2hex(random_bytes(8));
define('CMS_ROOT', $root);
require __DIR__.'/../core/storage.php';
require __DIR__.'/../core/install-access.php';
function check_install(bool $ok, string $label): void {
    if (!$ok) { throw new RuntimeException($label); }
    echo "PASS: $label\n";
}
mkdir($root.'/site/config', 0700, true);
file_put_contents($root.'/site/config/.htaccess', "Require all denied\n");
try {
    $local = ['REMOTE_ADDR'=>'127.0.0.1','SERVER_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost:8080','SERVER_NAME'=>'localhost'];
    $remote = ['REMOTE_ADDR'=>'203.0.113.9','SERVER_ADDR'=>'192.0.2.1','HTTP_HOST'=>'example.org','SERVER_NAME'=>'example.org'];
    check_install(install_access_mode($local)==='local', 'direct loopback XAMPP');
    check_install(install_access_mode($remote)==='hosted' && install_http_confirmation_required($remote,'hosted'), 'remote HTTP allowed with warning');
    check_install(install_access_mode($remote+['HTTP_X_FORWARDED_PROTO'=>'https'])==='hosted' && install_http_confirmation_required($remote+['HTTP_X_FORWARDED_PROTO'=>'https'],'hosted'), 'forged HTTPS header does not suppress warning');
    check_install(install_access_mode($local+['HTTP_X_FORWARDED_FOR'=>'203.0.113.9'])==='hosted', 'proxied loopback has no local privileges');
    check_install(install_access_mode(array_replace($local,['HTTP_HOST'=>'example.org']))==='hosted', 'public host loopback has no local privileges');
    check_install(install_access_mode($remote+['HTTPS'=>'on'])==='hosted' && install_read_key()===null, 'HTTPS without key opens ordinary installer');
    check_install(!install_http_confirmation_required($local,'local')&&!install_http_confirmation_required($remote+['HTTPS'=>'on'],'hosted'), 'local and actual HTTPS need no warning confirmation');
    file_put_contents(install_key_path(), '');
    check_install(install_access_mode($remote+['HTTPS'=>'on'])==='key' && install_read_key()===null, 'invalid provisioned key fails closed');
    check_install(install_access_mode($remote)==='key' && install_read_key()===null, 'invalid key also fails closed over HTTP');
    $key=bin2hex(random_bytes(32));
    file_put_contents(install_key_path(), $key."\n");
    check_install(install_access_mode($local)==='key', 'local does not bypass provisioned key');
    check_install(install_access_mode($remote+['HTTPS'=>'on'])==='key', 'HTTPS with provisioned key requires it');
    check_install(install_access_mode($remote)==='key' && install_http_confirmation_required($remote,'key'), 'HTTP with provisioned key requires key and confirmation');
    check_install(install_key_matches($key) && !install_key_matches(str_repeat('0',64)), 'correct and incorrect key');
    unlink($root.'/site/config/.htaccess');
    check_install(!install_key_matches($key), 'unprotected key rejected');
    file_put_contents($root.'/site/config/.htaccess',"Require all denied\n");
    unlink(install_key_path());
    check_install(!install_key_matches($key), 'consumed key no longer accepted');
    check_install(install_access_mode($remote+['HTTPS'=>'on'])==='hosted', 'no key permits ordinary HTTPS form');
    file_put_contents($root.'/site/config/local.php','<?php return [];');
    check_install(storage_config_path($root)===$root.'/site/config/local.php', 'new config recognized');
} finally {
    foreach(glob($root.'/site/config/*')?:[] as $p){unlink($p);}
    @unlink($root.'/site/config/.htaccess');
    rmdir($root.'/site/config');rmdir($root.'/site');rmdir($root);
}

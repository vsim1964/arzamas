<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/site/core-update-web.php';
function check(bool $ok,string $label): void{if(!$ok){throw new RuntimeException($label);}}
$remote=['REMOTE_ADDR'=>'203.0.113.1','SERVER_ADDR'=>'192.0.2.10','HTTP_HOST'=>'example.test'];
$local=['REMOTE_ADDR'=>'127.0.0.1','SERVER_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost:8080'];
check(core_update_web_allowed($remote+['HTTPS'=>'on'],[]),'remote HTTPS');
check(core_update_web_allowed($remote+['HTTPS'=>'1'],[]),'alternate HTTPS indicator');
check(core_update_web_allowed($remote,[]),'remote plain HTTP');
check(core_update_web_allowed($remote+['HTTPS'=>'off'],[]),'explicit HTTPS off');
check(!core_update_web_allowed($remote+['HTTP_X_FORWARDED_PROTO'=>'https','HTTP_HTTPS'=>'on'],['core_updates'=>'https']),'spoofed proxy headers');
check(core_update_web_allowed($local,[]),'local HTTP by default');
check(!core_update_web_allowed($remote,['core_updates'=>'https']),'explicit HTTPS-only mode');
check(core_update_web_allowed($local,['core_updates'=>'local']),'explicit local HTTP');
check(!core_update_web_allowed($remote,['core_updates'=>'local']),'local flag cannot permit remote HTTP');
check(!core_update_web_allowed(array_replace($local,['SERVER_ADDR'=>'192.0.2.10']),['core_updates'=>'local']),'non-loopback server');
check(!core_update_web_allowed(array_replace($local,['HTTP_HOST'=>'example.test']),['core_updates'=>'local']),'proxy or nonlocal host');
check(core_update_web_allowed(['REMOTE_ADDR'=>'::1','SERVER_ADDR'=>'::1','HTTP_HOST'=>'[::1]:80'],['core_updates'=>'local']),'IPv6 loopback');
check(!core_update_web_allowed($remote+['HTTPS'=>'on'],['core_updates'=>'off']),'disabled');
check(!core_update_web_allowed($remote+['HTTPS'=>'on'],['core_updates'=>true]),'unknown mode fails closed');
echo "PASS: hosted HTTP and HTTPS, explicit local HTTP, disabled and spoofed headers\n";

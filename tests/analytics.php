<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/bootstrap.php';
function analytics_check(bool $ok,string $name): void{if(!$ok){throw new RuntimeException($name);}echo "PASS: ".$name."\n";}
$server=['REQUEST_METHOD'=>'GET','HTTP_HOST'=>'example.org'];
$s=analytics_normalize(['analytics_host'=>'EXAMPLE.org','analytics_ga_id'=>'g-test12345','analytics_ga_enabled'=>'1','analytics_ym_id'=>'12345678','analytics_ym_enabled'=>'1']);
analytics_check(analytics_active($s,true,$server,200)===['ga'=>'G-TEST12345','ym'=>'12345678'],'both enabled and normalized');
analytics_check(analytics_active(analytics_defaults(),true,$server,200)===[],'default disabled');
analytics_check(analytics_active($s,false,$server,200)===[],'admin and previews excluded');
analytics_check(analytics_active($s,true,array_replace($server,['REQUEST_METHOD'=>'HEAD']),200)===[],'HEAD excluded');
analytics_check(analytics_active($s,true,array_replace($server,['HTTP_HOST'=>'localhost']),200)===[],'local copy excluded');
analytics_check(analytics_active($s,true,array_replace($server,['HTTP_HOST'=>'www.example.org']),200)===[],'exact hostname');
analytics_check(analytics_active($s,true,$server,404)===[]&&analytics_active($s,true,$server,503)===[],'errors excluded');
analytics_check(analytics_active(array_replace($s,['analytics_ga_enabled'=>'0']),true,$server,200)===['ym'=>'12345678'],'independent Yandex');
analytics_check(analytics_active(array_replace($s,['analytics_ym_enabled'=>'0']),true,$server,200)===['ga'=>'G-TEST12345'],'independent Google');
foreach([['analytics_ga_id'=>'G-"><script>'],['analytics_ym_id'=>'12;alert(1)'],['analytics_host'=>'https://example.org'],['analytics_host'=>''],['analytics_ga_id'=>['G-TEST']],['analytics_ga_enabled'=>'2']] as $bad){
    try{analytics_normalize(array_replace($s,$bad));throw new RuntimeException('Unsafe input accepted');}catch(InvalidArgumentException $e){}
}
analytics_check(analytics_active(array_replace($s,['analytics_ga_id'=>'invalid']),true,$server,200)===[],'invalid persisted values fail closed');
$base=cms_content_security_policy('test');
$ga=cms_content_security_policy('test',['ga'=>'G-TEST12345']);
$ym=cms_content_security_policy('test',['ym'=>'12345678']);
analytics_check(!str_contains($base,'google')&&!str_contains($base,'yandex'),'original strict policy without counters');
analytics_check(str_contains($ga,'https://www.googletagmanager.com')&&!str_contains($ga,'yandex'),'Google origins only');
analytics_check(str_contains($ym,'https://mc.yandex.ru')&&!str_contains($ym,'google'),'Yandex origins only');
analytics_check(!str_contains($ym,'unsafe-inline')&&!str_contains($ga,'unsafe-eval')&&str_contains($ga,"frame-ancestors 'none'"),'no relaxed inline execution or framing');
$html='<html><head><title>Test</title></head><body></body></html>';
$injected=analytics_insert_head($html,['ga'=>'G-TEST12345','ym'=>'12345678']);
analytics_check(substr_count($injected,'analytics.js')===1&&str_contains($injected,'data-ga="G-TEST12345" data-ym="12345678"')&&strpos($injected,'analytics.js')<strpos($injected,'</head>'),'single injection before head close');
analytics_check(analytics_insert_head($html,[])===$html,'disabled leaves shell unchanged');

<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../core/storage.php';
require __DIR__.'/../modules/site/security.php';
require __DIR__.'/../modules/users/permissions.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/svg.php';
require __DIR__.'/../modules/materials/rich.php';
function check(bool $ok,string $label):void{if(!$ok){throw new RuntimeException($label);}}
$root=dirname(__DIR__);
ini_set('session.save_path',sys_get_temp_dir());
$_SERVER['SCRIPT_NAME']='/admin/security.php';
$_SERVER['HTTPS']='off';
start_session();
check(session_status()===PHP_SESSION_ACTIVE,'session started');
$p=session_get_cookie_params();
check($p['httponly']&&$p['samesite']==='Lax'&&!$p['secure'],'HTTP session cookie');
check((bool)ini_get('session.use_only_cookies')&&(bool)ini_get('session.use_strict_mode')&&!ini_get('session.use_trans_sid'),'cookie only');
$csrf=csrf_token();check(strlen($csrf)===64&&ctype_xdigit($csrf)&&csrf_token()===$csrf,'CSRF token');
$_POST=['csrf'=>$csrf];verify_csrf();
session_destroy();
$_SERVER['HTTPS']='on';
start_session();
check(session_get_cookie_params()['secure'],'HTTPS secure cookie');
session_destroy();
$bad='<p onclick="alert(1)">Text</p><script>alert(1)</script><a href="javascript:alert(1)">link</a>';
$clean=rich_clean($bad);
check(!preg_match('/onclick|<script|javascript:/i',$clean),'HTML sanitation');
$member=['role'=>'member','id'=>1,'grants'=>['global'=>['edit_own'],'types'=>[]]];
check(!has_permission($member,'manage_users')&&!has_permission($member,'manage_types'),'no privilege escalation');
check(!material_permission($member,'edit',['author_id'=>2,'status'=>'draft'],1),'no edit of foreign draft');
check(!material_permission($member,'edit',['author_id'=>1,'status'=>'published'],1),'publish permission needed');
check(!storage_image_name('image.php')&&!storage_image_name('../local.php'),'image paths');
$tmp=sys_get_temp_dir().'/arz-security-'.bin2hex(random_bytes(8));mkdir($tmp);mkdir($tmp.'/site');mkdir($tmp.'/site/uploads');
try{
    if(PHP_OS_FAMILY!=='Windows'){
        $link=$tmp.'/site/uploads/'.str_repeat('a',32).'.png';
        symlink(__FILE__,$link);check(storage_image_path($tmp,basename($link))===null,'symlink image blocked');unlink($link);
    }
}finally{rmdir($tmp.'/site/uploads');rmdir($tmp.'/site');rmdir($tmp);}
$rows=security_diagnostics($root,$_SERVER);
check(count($rows)>=15,'diagnostics');
foreach($rows as $r){check(in_array($r['status'],['ok','warn','info'],true),'diagnostics status');}
echo "PASS: baseline security, sessions, CSRF, HTML, permissions, image paths and diagnostics\n";

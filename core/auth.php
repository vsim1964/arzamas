<?php
declare(strict_types=1);

function current_user(): ?array
{
    start_session();
    if(!isset($_SESSION['user_id'])){return null;}
    if(schema_version(database())<9){
        $q=database()->prepare("SELECT id,username,role FROM cms_users WHERE id=? AND role='administrator'");
        $q->execute([$_SESSION['user_id']]);return $q->fetch()?:null;
    }
    $q=database()->prepare('SELECT u.id,u.username,u.role,s.blocked,s.auth_version FROM cms_users u LEFT JOIN cms_user_state s ON s.user_id=u.id WHERE u.id=?');
    $q->execute([$_SESSION['user_id']]);$u=$q->fetch();
    if(!$u||($u['blocked']??0)||(!is_superadmin($u)&&($u['role']!=='member'||$u['auth_version']===null))){$_SESSION=[];return null;}
    // Legacy administrator sessions can cross migration 8 -> 9 only until
    // an explicit password change creates an auth_version.
    if(($u['auth_version']??'')!==($_SESSION['auth_version']??'')){$_SESSION=[];return null;}
    $u['grants']=is_superadmin($u)?[]:user_grants((int)$u['id']);return $u;
}

function login(string $username,string $password): bool
{
    if(strlen($password)>72||str_contains($password,"\0")){return false;}
    start_session();
    $ready=schema_version(database())>=9;
    $q=database()->prepare($ready?'SELECT u.id,u.password_hash,u.role,s.blocked,s.auth_version FROM cms_users u LEFT JOIN cms_user_state s ON s.user_id=u.id WHERE u.username=?':"SELECT id,password_hash,role FROM cms_users WHERE username=? AND role='administrator'");
    $q->execute([$username]);$u=$q->fetch();
    if(!$u||!password_verify($password,$u['password_hash'])||($u['blocked']??0)||(!is_superadmin($u)&&(!$ready||$u['role']!=='member'||$u['auth_version']===null))){return false;}
    session_regenerate_id(true);$_SESSION=['user_id'=>(int)$u['id'],'auth_version'=>$u['auth_version']??''];return true;
}

function logout(): void
{
    start_session();$_SESSION=[];
    $p=session_get_cookie_params();
    setcookie(session_name(),'', ['expires'=>time()-3600,'path'=>$p['path'],'secure'=>$p['secure'],'httponly'=>$p['httponly'],'samesite'=>$p['samesite']??'Lax']);
    session_destroy();
}

function access_denied(): never
{
    http_response_code(403);
    page_start('Доступ запрещён');
    echo '<section class="panel"><h1>Доступ запрещён</h1><p>У вашей учётной записи нет необходимого разрешения.</p><a href="'.e(url('admin/')).'">Панель управления</a></section>';
    page_end();exit;
}
function require_user(): array
{
    $user=current_user();if(!$user){redirect('admin/login.php');}return $user;
}
function require_admin(): array
{
    $user=require_user();if(!is_superadmin($user)){access_denied();}return $user;
}
function require_permission(string $permission): array
{
    $user=require_user();if(!has_permission($user,$permission)){access_denied();}return $user;
}
function require_material_access(): array
{
    $user=require_user();if(!any_content_permission($user)){access_denied();}return $user;
}

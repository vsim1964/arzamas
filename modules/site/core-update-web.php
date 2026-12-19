<?php
declare(strict_types=1);

// HTTPS is required by default. The only HTTP exception is explicitly enabled
// in the private site configuration for a directly accessed local test site.
// Never take transport or client identity from X-Forwarded-* request headers.
function core_update_web_allowed(array $server,array $settings): bool
{
    $mode=$settings['core_updates']??'https';
    if(!in_array($mode,['https','local'],true)){return false;}
    if(in_array(strtolower((string)($server['HTTPS']??'')),['on','1'],true)){return true;}
    if($mode!=='local'){return false;}
    $loopback=['127.0.0.1','::1'];
    return in_array($server['REMOTE_ADDR']??null,$loopback,true)
        &&in_array($server['SERVER_ADDR']??null,$loopback,true)
        &&preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/iD',(string)($server['HTTP_HOST']??''))===1;
}

// Confirm the CURRENT administrator's password, without creating a new
// session or accepting a different username. Limit guesses per account.
function core_update_confirm_password(PDO $pdo,int $userId,string $password): void
{
    $key=hash('sha256','core-update-password:'.$userId);
    $now=time();
    $q=$pdo->prepare('SELECT attempts, window_started FROM cms_login_attempts WHERE client_key=?');
    $q->execute([$key]);$attempt=$q->fetch();
    if($attempt&&$now-(int)$attempt['window_started']<300&&(int)$attempt['attempts']>=5){
        throw new InvalidArgumentException('Слишком много попыток подтверждения пароля. Повторите через пять минут.');
    }
    $q=$pdo->prepare("SELECT password_hash FROM cms_users WHERE id=? AND role='administrator'");
    $q->execute([$userId]);$hash=$q->fetchColumn();
    if(is_string($hash)&&$password!==''&&strlen($password)<=72&&password_verify($password,$hash)){
        $pdo->prepare('DELETE FROM cms_login_attempts WHERE client_key=?')->execute([$key]);
        return;
    }
    $pdo->prepare('INSERT INTO cms_login_attempts (client_key, attempts, window_started) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = IF(window_started <= ?, 1, attempts + 1), window_started = IF(window_started <= ?, ?, window_started)')
        ->execute([$key,$now,$now-300,$now-300,$now]);
    throw new InvalidArgumentException('Неверный пароль администратора.');
}

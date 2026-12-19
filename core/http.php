<?php
declare(strict_types=1);

function base_path(): string
{
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/index.php');
    $dir = rtrim(dirname($script), '/.');
    // Entry points in admin/ and install/ are one level below the CMS root.
    if (in_array(basename($dir), ['admin', 'install'], true)) {
        $dir = rtrim(dirname($dir), '/.');
    }
    return $dir . '/';
}

function url(string $path = ''): string
{
    if(function_exists('page_is_system_path')&&function_exists('public_path')&&page_is_system_path($path)){$path=public_path($path);}
    return base_path() . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path), true, 303);
    exit;
}

function e(string|int|null $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name('cms_' . substr(hash('sha256', base_path()), 0, 16));
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path(),
        'secure' => in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')), ['on','1'], true),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if(!session_start()){http_response_code(503);exit('Не удалось открыть сеанс. Проверьте настройки PHP.');}
    header('Cache-Control: no-store');
}

function csrf_token(): string
{
    start_session();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    start_session();
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        http_response_code(403);
        exit('Недействительный запрос. Обновите страницу и повторите действие.');
    }
}

function post_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? $value : $default;
}

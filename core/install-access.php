<?php
declare(strict_types=1);

// Never trust client supplied X-Forwarded-* headers for installation access.
function install_is_local(array $server): bool
{
    $loopback = ['127.0.0.1', '::1', '::ffff:127.0.0.1'];
    $host = strtolower((string)($server['HTTP_HOST'] ?? ''));
    $name = strtolower((string)($server['SERVER_NAME'] ?? ''));
    return in_array($server['REMOTE_ADDR'] ?? '', $loopback, true)
        && in_array($server['SERVER_ADDR'] ?? '', $loopback, true)
        && in_array($name, ['localhost', '127.0.0.1', '::1', '[::1]'], true)
        && preg_match('/\A(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?\z/D', $host) === 1;
}

function install_is_https(array $server): bool
{
    return in_array(strtolower((string)($server['HTTPS'] ?? '')), ['on', '1'], true);
}

function install_key_path(): string
{
    return CMS_ROOT . '/site/config/install.key';
}

function install_key_provisioned(): bool
{
    return file_exists(install_key_path()) || is_link(install_key_path());
}

function install_read_key(): ?string
{
    $path = install_key_path();
    if (!storage_protected_directory(dirname($path)) || is_link($path) || !is_file($path)) {
        return null;
    }
    $raw = @file_get_contents($path, false, null, 0, 256);
    if (!is_string($raw)) { return null; }
    $key = trim($raw);
    return preg_match('/\A[a-fA-F0-9]{64}\z/D', $key) === 1 ? $key : null;
}

function install_key_matches(string $provided): bool
{
    $key = install_read_key();
    return $key !== null && strlen($provided) === 64 && hash_equals($key, $provided);
}

// HTTP and HTTPS are both supported. Only a direct loopback request
// without a key may use local-install privileges. A provisioned key is
// mandatory and invalid key files fail closed, on either transport.
function install_access_mode(array $server): string
{
    if (install_is_local($server) && !install_key_provisioned()
        && !isset($server['HTTP_FORWARDED']) && !isset($server['HTTP_X_FORWARDED_FOR'])
        && !isset($server['HTTP_X_FORWARDED_HOST']) && !isset($server['HTTP_X_FORWARDED_PROTO'])) {
        return 'local';
    }
    return install_key_provisioned() ? 'key' : 'hosted';
}

// Forwarded headers are deliberately not accepted as evidence of TLS.
function install_http_confirmation_required(array $server, string $mode): bool
{
    return $mode !== 'local' && !install_is_https($server);
}

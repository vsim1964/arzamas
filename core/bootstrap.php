<?php
declare(strict_types=1);
// Do not expose application errors or exception arguments in HTTP responses.
if(PHP_SAPI!=='cli'){ini_set('display_errors','0');ini_set('display_startup_errors','0');ini_set('zend.exception_ignore_args','1');}
require_once __DIR__ . '/update-lock.php';
core_update_guard(dirname(__DIR__));

const CMS_VERSION = '3.6.2';
const CMS_NAME = 'Арзамас';
// Compatibility alias for existing templates and extensions. Keep one version source.
const CMS_DISPLAY_VERSION = CMS_VERSION;
const CMS_SCHEMA_VERSION = 22;
const CMS_ROOT = __DIR__ . '/..';
const CMS_CONFIG = CMS_ROOT . '/site/config/local.php';
require_once __DIR__ . '/storage.php';

require_once __DIR__ . '/http.php';
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/view.php';
require_once __DIR__ . '/admin-navigation.php';
require_once __DIR__ . '/bulk.php';
require_once __DIR__ . '/extensions.php';
require_once __DIR__ . '/migrations.php';
require_once CMS_ROOT . '/modules/materials/model.php';
require_once CMS_ROOT . '/modules/materials/actions.php';
require_once CMS_ROOT . '/modules/materials/optimization.php';
require_once CMS_ROOT . '/modules/materials/remote-image.php';
require_once CMS_ROOT . '/modules/materials/images.php';
require_once CMS_ROOT . '/modules/materials/svg.php';
require_once CMS_ROOT . '/modules/materials/rich.php';
require_once CMS_ROOT . '/modules/materials/editor.php';
require_once CMS_ROOT . '/modules/types/model.php';
require_once CMS_ROOT . '/modules/types/field-registry.php';
require_once CMS_ROOT . '/modules/types/field-structure.php';
require_once CMS_ROOT . '/modules/types/conversion.php';
require_once CMS_ROOT . '/modules/types/deletion.php';
require_once CMS_ROOT . '/modules/types/view.php';
require_once CMS_ROOT . '/modules/taxonomy/model.php';
require_once CMS_ROOT . '/modules/taxonomy/view.php';
require_once CMS_ROOT . '/modules/views/model.php';
require_once CMS_ROOT . '/modules/views/view.php';
require_once CMS_ROOT . '/modules/references/model.php';
require_once CMS_ROOT . '/modules/references/view.php';
require_once CMS_ROOT . '/modules/blocks/regions.php';
require_once CMS_ROOT . '/modules/blocks/model.php';
require_once CMS_ROOT . '/modules/blocks/context.php';
require_once CMS_ROOT . '/modules/blocks/view.php';
require_once CMS_ROOT . '/modules/blocks/layout.php';
require_once CMS_ROOT . '/modules/themes/model.php';
require_once CMS_ROOT . '/modules/users/model.php';
require_once CMS_ROOT . '/modules/users/permissions.php';
require_once CMS_ROOT . '/modules/site/pages.php';
require_once CMS_ROOT . '/modules/site/page-presentations.php';
require_once CMS_ROOT . '/modules/site/model.php';
require_once CMS_ROOT . '/modules/site/menu.php';
require_once CMS_ROOT . '/modules/site/geo.php';
require_once CMS_ROOT . '/modules/site/seo.php';
require_once CMS_ROOT . '/modules/site/analytics.php';
require_once CMS_ROOT . '/modules/site/view.php';
require_once CMS_ROOT . '/modules/site/backup.php';

date_default_timezone_set('UTC');
header('Content-Type: text/html; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Content-Security-Policy: '.cms_content_security_policy(block_style_nonce()));

function installed(): bool
{
    return is_file(storage_config_path(CMS_ROOT));
}

function config(): array
{
    static $config;
    return $config ??= require storage_config_path(CMS_ROOT);
}

function database(): PDO
{
    static $pdo;
    return $pdo ??= connect_database(config()['database']);
}

function require_installation(): void
{
    if (!installed()) {
        redirect('install/');
    }
}

function site_settings(): array
{
    return database()->query('SELECT name, value FROM cms_settings')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function unavailable(Throwable $error): never
{
    error_log('CMS: ' . get_class($error) . ' (code ' . $error->getCode() . ')');
    http_response_code(503);
    // A failed database must not be consulted by a themed error page.
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><title>Сайт недоступен</title><h1>Сайт временно недоступен</h1>';
    echo '<p>Проверьте подключение к базе данных и локальную конфигурацию. Подробности записаны в журнал PHP.</p></html>';
    exit;
}

function not_found(): never
{
    http_response_code(404);
    page_start('Страница не найдена');
    echo '<section class="panel"><h1>Страница не найдена</h1><p>Материал отсутствует или не опубликован.</p><a href="' . e(url()) . '">На главную</a></section>';
    page_end();
    exit;
}

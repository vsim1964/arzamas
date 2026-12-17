<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
try {
    require_admin();
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        exit;
    }
    verify_csrf();
    update_schema(database());
    redirect('admin/');
} catch (Throwable $error) {
    error_log('CMS migration: ' . get_class($error) . ' code ' . $error->getCode());
    http_response_code(503);
    page_start('Ошибка обновления', true);
    echo '<section class="panel"><h1>Обновление не завершено</h1><p>Проверьте права пользователя MySQL на создание таблиц и журнал PHP. Не удаляйте базу данных.</p><a href="' . e(url('admin/')) . '">Вернуться в панель</a></section>';
    page_end();
}

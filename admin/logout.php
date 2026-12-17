<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}
verify_csrf();
logout();
redirect('admin/login.php');

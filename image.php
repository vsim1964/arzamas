<?php
declare(strict_types=1);
require __DIR__ . '/core/bootstrap.php';
require_installation();
try {
    $id = material_id($_GET['id'] ?? '');
    $row = materials_ready() ? material_find($id) : null;
    if (!$row || ($row['status'] !== 'published' && !material_can_read(current_user(),$row,(int)(content_type_for_material($id)['id']??0)))) {
        http_response_code(404);
        exit;
    }
    $slot=$_GET['slot']??'main';
    if(!in_array($slot,['main','sidebar'],true)){http_response_code(404);exit;}
    $name=$slot==='sidebar'?material_sidebar_image($id):$row['image_name'];
    $path = $name?image_path($name):null;
    if (!$path || !is_file($path) || !is_readable($path)) {
        http_response_code(404);
        exit;
    }
    $types = ['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'];
    header('Content-Type: ' . $types[pathinfo($path, PATHINFO_EXTENSION)]);
    header('Cache-Control: no-store');
    header('Content-Length: ' . filesize($path));
    readfile($path);
} catch (Throwable $error) {
    error_log('CMS image: ' . get_class($error));
    http_response_code(503);
}

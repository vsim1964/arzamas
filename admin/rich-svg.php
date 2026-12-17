<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function svg_reply(array $payload,int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){svg_reply(['error'=>'Недопустимый метод.'],405);}
    if(!installed()){svg_reply(['error'=>'Сайт не установлен.'],503);}
    $user=current_user();
    if(!$user||!any_content_permission($user)){svg_reply(['error'=>'Войдите в панель управления.'],403);}
    if(!materials_ready()){svg_reply(['error'=>'Обновите базу данных.'],503);}
    verify_csrf();
    $source=post_string('svg');
    svg_reply(['src'=>svg_data_uri($source)]);
}catch(InvalidArgumentException $error){
    svg_reply(['error'=>$error->getMessage()],422);
}catch(Throwable $error){
    error_log('CMS SVG: '.get_class($error));svg_reply(['error'=>'Не удалось проверить SVG.'],503);
}

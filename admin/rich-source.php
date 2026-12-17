<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function rich_source_reply(array $payload,int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    exit;
}
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');rich_source_reply(['error'=>'Недопустимый метод.'],405);}
    if(!installed()){rich_source_reply(['error'=>'Сайт не установлен.'],503);}
    $user=current_user();
    if(!$user||(!any_content_permission($user,'create')&&!any_content_permission($user,'edit_own')&&!any_content_permission($user,'edit_any'))){rich_source_reply(['error'=>'Нет разрешения на редактирование материалов.'],403);}
    if(!materials_ready()){rich_source_reply(['error'=>'Обновите базу данных.'],503);}
    verify_csrf();
    if(!is_string($_POST['source']??null)){rich_source_reply(['error'=>'HTML не передан. Проверьте размер запроса и post_max_size.'],400);}
    $images=rich_source_images(post_string('source_images','{}'));
    $clean=rich_clean($_POST['source'],false,$images);
    rich_source_reply(['html'=>$clean,'text'=>rich_plain($clean)]);
}catch(InvalidArgumentException $error){
    rich_source_reply(['error'=>$error->getMessage()],422);
}catch(Throwable $error){
    error_log('CMS source editor: '.get_class($error));
    rich_source_reply(['error'=>'Не удалось проверить HTML-код.'],503);
}

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_once CMS_ROOT.'/modules/materials/rich-import.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function rich_import_reply(array $payload,int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    exit;
}
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');rich_import_reply(['error'=>'Недопустимый метод.'],405);}
    if(!installed()||!materials_ready()){rich_import_reply(['error'=>'Сайт не установлен или требует обновления.'],503);}
    $user=current_user();
    if(!$user||(!any_content_permission($user,'create')&&!any_content_permission($user,'edit_own')&&!any_content_permission($user,'edit_any'))){rich_import_reply(['error'=>'Нет разрешения на редактирование материалов.'],403);}
    verify_csrf();
    $format=post_string('format');
    $imageOptions=image_optimization_settings(site_settings());
    if($format==='html'&&is_string($_POST['source']??null)){$result=rich_import_html($_POST['source'],$imageOptions);}
    elseif($format==='docx'){
        $f=$_FILES['document']??null;
        if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name'])||($f['size']??0)>8*1024*1024){throw new InvalidArgumentException('Выберите документ DOCX до 8 МБ. Проверьте лимиты загрузки PHP.');}
        $result=(new RichDocxImport($imageOptions))->convert($f['tmp_name']);
    }else{throw new InvalidArgumentException('Документ не передан или формат не поддерживается.');}
    rich_import_reply($result+['text'=>rich_plain($result['html'])]);
}catch(InvalidArgumentException $error){rich_import_reply(['error'=>$error->getMessage()],422);}
catch(Throwable $error){error_log('CMS document import: '.get_class($error));rich_import_reply(['error'=>'Не удалось преобразовать документ. Проверьте PHP DOM и ZIP.'],503);}

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function rich_image_reply(array $payload,int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
try{
    if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');rich_image_reply(['error'=>'Недопустимый метод.'],405);}
    if(!installed()||!materials_ready()){rich_image_reply(['error'=>'Сайт не установлен или требует обновления.'],503);}
    $user=current_user();
    if(!$user||(!any_content_permission($user,'create')&&!any_content_permission($user,'edit_own')&&!any_content_permission($user,'edit_any'))){rich_image_reply(['error'=>'Нет разрешения на редактирование материалов.'],403);}
    verify_csrf();
    $options=image_optimization_settings(site_settings());
    if(post_string('original')==='1'){$options['enabled']=false;}
    elseif(post_string('optimize')==='1'){$options['enabled']=true;}
    if(isset($_POST['url'])){rich_image_reply(remote_image_prepare(post_string('url'),$options));}
    $file=$_FILES['image']??[];
    $image=image_uploaded_raster(is_array($file)?$file:[]);
    if(!$image){rich_image_reply(['error'=>'Файл изображения не передан.'],400);}
    $result=image_optimized_raster($image,$options,true);
    $src=rich_image('data:'.$result['mime'].';base64,'.base64_encode($result['raw']));
    if($src===null){throw new InvalidArgumentException('Изображение не прошло проверку.');}
    rich_image_reply(['src'=>$src,'bytes'=>strlen($result['raw']),'originalBytes'=>strlen($image['raw']),'width'=>$result['width'],'height'=>$result['height'],'notice'=>$result['notice']]);
}catch(InvalidArgumentException $error){rich_image_reply(['error'=>$error->getMessage()],422);}
catch(Throwable $error){error_log('CMS image optimization: '.get_class($error));rich_image_reply(['error'=>'Не удалось обработать изображение. Проверьте PHP GD и EXIF.'],503);}

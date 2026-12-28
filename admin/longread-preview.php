<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){header('Allow: POST');http_response_code(405);throw new InvalidArgumentException('Предпросмотр доступен только из редактора.');}
    if(!is_superadmin(current_user())){http_response_code(403);throw new InvalidArgumentException('Войдите в систему как администратор.');}
    $token=$_POST['csrf']??null;
    if(!is_string($token)||!hash_equals(csrf_token(),$token)){http_response_code(403);throw new InvalidArgumentException('Сеанс истёк. Обновите страницу редактора.');}
    $document=longread_validate(['mode'=>$_POST['mode']??null,'source'=>$_POST['source']??null]);
    longread_frame_output($document);
}catch(InvalidArgumentException $error){
    if(http_response_code()<400){http_response_code(400);}
    longread_frame_output(['mode'=>'embedded','source'=>'<!doctype html><html lang="ru"><meta charset="utf-8"><title>Ошибка предпросмотра</title><p>'.e($error->getMessage()).'</p></html>']);
}catch(Throwable $error){unavailable($error);}

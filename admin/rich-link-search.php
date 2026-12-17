<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function link_search_reply(array $payload,int $status=200): never
{
    http_response_code($status);
    echo json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
try{
    if($_SERVER['REQUEST_METHOD']!=='GET'){link_search_reply(['error'=>'Недопустимый метод.'],405);}
    if(!installed()){link_search_reply(['error'=>'Сайт не установлен.'],503);}
    $user=current_user();
    if(!$user||!any_content_permission($user)){link_search_reply(['error'=>'Войдите в панель управления.'],403);}
    if(!materials_ready()){link_search_reply(['error'=>'Обновите базу данных.'],503);}
    $query=is_string($_GET['q']??null)?trim($_GET['q']):'';
    if(strlen($query)>800||preg_match('//u',$query)!==1){link_search_reply(['error'=>'Слишком длинный или некорректный запрос.'],400);}
    $id=material_id($_GET['id']??'');
    $sql="SELECT m.id,m.title,t.label AS type_label FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id WHERE m.status='published'";
    if($id){$stmt=database()->prepare($sql.' AND m.id=?');$stmt->execute([$id]);}
    else{
        $stmt=database()->prepare($sql.' AND LOCATE(?,m.title)>0 ORDER BY m.title,m.id LIMIT 31');
        $stmt->execute([$query]);
    }
    $rows=$stmt->fetchAll();
    $items=array_map(fn($row)=>['id'=>(string)$row['id'],'title'=>$row['title'],'type'=>$row['type_label']],array_slice($rows,0,30));
    link_search_reply(['items'=>$items,'more'=>count($rows)>30]);
}catch(Throwable $error){
    error_log('CMS link search: '.get_class($error));
    link_search_reply(['error'=>'Не удалось выполнить поиск материалов.'],503);
}

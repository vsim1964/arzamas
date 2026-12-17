<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
 require_permission('manage_views');if(!materials_ready()){redirect('admin/');}
 $row=view_find(material_id($_GET['id']??''));if(!$row){not_found();}
 $catalog=view_catalog();$config=view_normalize_config(view_decode($row),$catalog,content_types());
 $active=view_public_filters($config,$catalog,$_GET);
 $page=max(1,min(100000,material_id($_GET['page']??'1')));
 [$rows,$more]=view_results($config,$catalog,$active,$page);
}catch(InvalidArgumentException $error){
 http_response_code(400);page_start('Представление требует настройки',true);
 echo '<section class="panel"><h1>Проверьте настройки или фильтры</h1><p>'.e($error->getMessage()).'</p><a href="'.e(url('admin/views.php')).'">Представления</a></section>';page_end();exit;
}catch(Throwable $error){unavailable($error);}
page_start($row['label'].' — предпросмотр',true);
render_view_page($row,$config,$catalog,$active,$rows,$more,$page,true);
page_end();

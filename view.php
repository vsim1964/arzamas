<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{
 $name=$_GET['name']??'';$row=materials_ready()&&is_string($name)&&valid_machine_name($name)?view_find_public($name):null;if(!$row){not_found();}
 $catalog=view_catalog();
 try{$config=view_normalize_config(view_decode($row),$catalog,content_types());}
 catch(InvalidArgumentException $error){
  http_response_code(503);page_start($row['label']);echo '<section class="panel"><h1>Представление временно недоступно</h1><p>Необходимо обновить его настройки.</p></section>';page_end();exit;
 }
 $active=view_public_filters($config,$catalog,$_GET);
 $page=view_page_number($config,material_id($_GET['page']??'1'));
 [$rows,$more]=view_results($config,$catalog,$active,$page);
 if($page>1&&!$rows){not_found();}
}catch(InvalidArgumentException $error){
 http_response_code(400);page_start('Некорректные фильтры');echo '<section class="panel"><h1>Некорректные фильтры</h1><p>'.e($error->getMessage()).'</p><a href="'.e(url('view.php?name='.$row['machine_name'])).'">Сбросить фильтры</a></section>';page_end();exit;
}catch(Throwable $error){unavailable($error);}
$context=!empty($GLOBALS['cms_home_dispatch'])?page_target_context('home'):page_target_context('view',(int)$row['id'],$row['machine_name']);
$context['seo_filtered']=$active!==[];$context['seo_page']=$page;$context['seo_description']=$row['description'];
$context['main_renderer']=static function(array $context) use($row,$config,$catalog,$active,$rows,$more,$page): void{render_view_page($row,$config,$catalog,$active,$rows,$more,$page);};
page_start($row['label'],false,$context);if(!layout_replaces_content()){render_view_page($row,$config,$catalog,$active,$rows,$more,$page);}page_end();

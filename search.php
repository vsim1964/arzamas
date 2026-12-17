<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';require_installation();
$error='';
try{
    $ready=materials_ready();$types=$ready?content_types():[];
    $q=is_string($_GET['q']??null)?trim($_GET['q']):'';
    $type=material_id($_GET['type']??'');$page=max(1,min(100000,material_id($_GET['page']??'1')));
    if($type&&!in_array($type,array_map('intval',array_column($types,'id')),true)){$type=0;}
    $rows=[];
    if($ready&&$q!==''){try{$rows=search_materials($q,$type,$page);}catch(InvalidArgumentException $e){$error=$e->getMessage();}}
}catch(Throwable $e){unavailable($e);}
$context=$ready?page_target_context('search'):[];
if($ready){$context['main_renderer']=page_main_renderer('search',compact('q','type','types','rows','page','error','ready'));}
page_start('Поиск',false,$context);
if(!layout_replaces_content()){require theme_template('search');}
page_end();

<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{$rows=materials_ready()?views_list(true):[];}catch(Throwable $error){unavailable($error);}
$context=page_target_context('views');$context['main_renderer']=page_main_renderer('views',compact('rows'));
page_start('Представления',false,$context);
if(!layout_replaces_content()){require theme_template('views');}
page_end();

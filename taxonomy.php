<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{$rows=materials_ready()?vocabularies():[];}catch(Throwable $error){unavailable($error);}
$context=page_target_context('taxonomy');$context['main_renderer']=page_main_renderer('taxonomy',compact('rows'));
page_start('Рубрики',false,$context);
if(!layout_replaces_content()){require theme_template('taxonomy');}
page_end();

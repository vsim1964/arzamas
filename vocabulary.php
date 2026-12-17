<?php
declare(strict_types=1);
require_once __DIR__.'/core/bootstrap.php';
require_installation();
try{
 $row=materials_ready()?vocabulary(material_id($_GET['id']??'')):null;if(!$row){not_found();}
 $terms=taxonomy_tree(vocabulary_terms((int)$row['id']));
}catch(Throwable $error){unavailable($error);}
page_start($row['label'],false,page_target_context('vocabulary',(int)$row['id'])+['source'=>['kind'=>'vocabulary','row'=>$row,'terms'=>$terms]]);
if(!layout_replaces_content()){require theme_template('vocabulary');}
page_end();

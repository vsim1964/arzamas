<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
// Compatibility for links and bookmarks from earlier versions.
try{
    require_permission('manage_blocks');
    if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');
    if(!$id||!content_type($id)){not_found();}
    redirect('admin/block-library.php?type='.$id.(isset($_GET['saved'])?'&saved=1':''));
}catch(Throwable $e){unavailable($e);}

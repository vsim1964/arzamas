<?php
declare(strict_types=1);

// Called before any page output, so a logged-in visitor has a valid CSRF token
// and the personalised page is not cached. Do not start sessions for anonymous readers.
function material_page_user(): ?array
{
    header('Vary: Cookie',false);
    header('Cache-Control: private, no-store');
    $cookie='cms_'.substr(hash('sha256',base_path()),0,16);
    if(session_status()!==PHP_SESSION_ACTIVE&&!isset($_COOKIE[$cookie])){return null;}
    return current_user();
}

function render_material_actions(?array $user,array $row,int $typeId,bool $onPage=true,string $returnQuery=''): void
{
    if(!$user||!material_permission($user,'edit',$row,$typeId)){return;}
    $id=(int)$row['id'];
    $edit='admin/material-edit.php?id='.$id.($onPage?'&return=material':'');
    if($onPage){
        echo '<aside class="wrap material-editor-tools" aria-label="Управление материалом"><div class="material-editor-heading">Управление материалом</div><div class="panel material-page-actions">';
        echo '<span class="status material-current-status '.e($row['status']).'">'.e(material_status_message($row['status'])).'</span>';
    }else{
        echo '<a href="'.e(url($edit)).'">Внести изменения</a>';
    }
    $targets=material_status_targets($row['status']);
    foreach($targets as $target=>$label){
        if(!material_can_change_status($user,$row,$typeId,$target)){continue;}
        echo '<form class="inline material-status-form" method="post" action="'.e(url('admin/material-status.php')).'">'.csrf_field()
            .'<input type="hidden" name="id" value="'.e($id).'"><input type="hidden" name="status" value="'.e($target).'">'
            .(!$onPage?'<input type="hidden" name="return_catalog" value="1"><input type="hidden" name="catalog_query" value="'.e($returnQuery).'">':'')
            .'<button type="submit"'.(!$onPage?' class="catalog-action-link"':($target!=='published'?' class="secondary"':'')).'>'.e($label).'</button></form>';
    }
    if($onPage){echo '<a class="button" href="'.e(url($edit)).'">Внести изменения</a></div></aside>';}
}

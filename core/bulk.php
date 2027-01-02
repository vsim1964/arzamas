<?php
declare(strict_types=1);
require_once __DIR__.'/../modules/taxonomy/bulk-terms.php';

function bulk_sections(): array
{
    return [
        'materials'=>['Материалы','admin/materials.php','materials','cms_materials','title',['field_edit','term_add','term_remove','term_replace','publish','review','draft','delete']],
        'types'=>['Типы материалов','admin/types.php','manage_types','cms_content_types','label',['delete']],
        'fields'=>['Поля типа','admin/type-fields.php?id=','manage_types','cms_content_fields','label',['show','hide','field_required','field_optional','field_position','delete'],'type_id'],
        'vocabularies'=>['Словари','admin/taxonomy.php','manage_taxonomy','cms_vocabularies','label',['delete']],
        'terms'=>['Термины','admin/terms.php?vocab=','manage_taxonomy','cms_terms','label',['delete'],'vocabulary_id'],
        'bindings'=>['Словари типа','admin/type-taxonomy.php?id=','manage_types','cms_vocabularies','label',['attach','detach']],
        'views'=>['Массивы данных','admin/views.php','manage_views','cms_views','label',['enable','disable','delete']],
        'blocks'=>['Библиотека блоков','admin/block-library.php','manage_blocks','cms_blocks','label',['enable','disable','delete']],
        'block_placements'=>['Размещения блоков','admin/blocks.php','manage_blocks','cms_block_placements','label',['enable','disable','delete']],
        'users'=>['Пользователи','admin/users.php','admin','cms_users','username',['block','unblock']],
        'roles'=>['Роли','admin/roles.php','admin','cms_roles','label',['delete']],
        'menus'=>['Меню','admin/menus.php','admin','cms_menus','label',['enable','disable','delete']],
        'menu_items'=>['Пункты меню','admin/menu-items.php?menu=','admin','cms_menu_items','label',['enable','disable','delete'],'menu_id'],
        'aliases'=>['Адреса страниц','admin/site.php','admin','cms_aliases','slug',['delete']],
    ];
}
function bulk_actions(): array
{
    return ['field_edit'=>'Изменить значение поля',...bulk_term_actions(),'publish'=>'Опубликовать','review'=>'На редактуру','draft'=>'Перевести в черновики','delete'=>'Удалить','show'=>'Показывать на сайте',
        'hide'=>'Скрыть на сайте','field_required'=>'Сделать обязательными','field_optional'=>'Сделать необязательными','field_position'=>'Изменить место автоматического отображения','attach'=>'Подключить','detach'=>'Отключить словари','enable'=>'Включить',
        'disable'=>'Отключить','block'=>'Заблокировать','unblock'=>'Разблокировать'];
}
function bulk_config(string $section): array
{
    $c=bulk_sections()[$section]??null;
    if(!$c){throw new InvalidArgumentException('Неизвестный раздел.');}
    return $c;
}
function bulk_authorize(array $c): array
{
    return match($c[2]){'admin'=>require_admin(),'materials'=>require_material_access(),default=>require_permission($c[2])};
}
function bulk_scope(string $section,int $scope): void
{
    if(in_array($section,['fields','bindings'],true)&&!content_type($scope)||
       $section==='terms'&&!vocabulary($scope)||$section==='menu_items'&&!menu_find($scope)){
        throw new InvalidArgumentException('Родительский объект не найден.');
    }
    if($section==='blocks'&&$scope&&!content_type($scope)){throw new InvalidArgumentException('Тип материала не найден.');}
    if(!in_array($section,['fields','bindings','terms','menu_items','blocks'],true)&&$scope!==0){throw new InvalidArgumentException('Некорректная область выбора.');}
}
function bulk_ids(string $raw): array
{
    try{$list=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Некорректный выбор строк.');}
    if(!is_array($list)||!array_is_list($list)||!$list||count($list)>5000){throw new InvalidArgumentException('Выберите от 1 до 5000 строк.');}
    $ids=[];
    foreach($list as $v){$id=material_id($v);if(!$id){throw new InvalidArgumentException('Некорректный идентификатор.');}$ids[$id]=$id;}
    return array_values($ids);
}
function bulk_row(string $section,array $c,int $scope,int $id,bool $lock=false): ?array
{
    if($section==='block_placements'){
        $q=database()->prepare('SELECT p.*,b.label FROM cms_block_placements p JOIN cms_blocks b ON b.id=p.block_id WHERE p.id=?'.($lock?' FOR UPDATE':''));
        $q->execute([$id]);return $q->fetch()?:null;
    }
    $sql='SELECT * FROM '.$c[3].' WHERE id=?'.(isset($c[6])?' AND '.$c[6].'=?':'').($lock?' FOR UPDATE':'');
    $q=database()->prepare($sql);$q->execute(isset($c[6])?[$id,$scope]:[$id]);
    return $q->fetch()?:null;
}
function bulk_allowed(string $section,string $action,array $row,array $user): bool
{
    if($section==='fields'&&(!field_attachment_enabled(site_settings(),(int)$row['id'])||($action==='delete'&&field_shared_key(site_settings(),(int)$row['id'])!==''))){return false;}
    if($section==='blocks'&&$action==='delete'&&layout_block_referenced((int)$row['id'])){return false;}
    if($section==='types'&&(!is_superadmin($user)||type_deletion_protected($row))){return false;}
    if($section==='users'&&($row['role']??'')!=='member'){return false;}
    if($section==='materials'){
        if($action==='field_edit'||isset(bulk_term_actions()[$action])){return false;}
        $type=content_type_for_material((int)$row['id']);
        return $type&&($action==='delete'?material_permission($user,'delete',$row,(int)$type['id']):material_can_change_status($user,$row,(int)$type['id'],$action==='publish'?'published':$action));
    }
    return true;
}
function bulk_preview(string $section,array $c,int $scope,string $action,array $ids,array $user): array
{
    $out=[];
    foreach($ids as $id){
        $row=bulk_row($section,$c,$scope,$id);
        $ok=$row&&bulk_allowed($section,$action,$row,$user);
        $entry=['id'=>$id,'label'=>$ok?$row[$c[4]]:'№'.$id,'allowed'=>(bool)$ok];
        if($section==='types'&&$action==='delete'&&$ok){$entry['plan']=type_deletion_plan(database(),$id);$entry['allowed']=!$entry['plan']['blockers'];}
        $out[]=$entry;
    }
    return $out;
}
function bulk_one(string $section,array $c,int $scope,string $action,int $id,array $user,string $typeToken=''): void
{
    if($section==='types'&&$action==='delete'){type_deletion_apply($id,$typeToken,$user);return;}
    $row=bulk_row($section,$c,$scope,$id);
    if(!$row||!bulk_allowed($section,$action,$row,$user)){throw new InvalidArgumentException('Запись недоступна или защищена.');}
    if($section==='fields'&&in_array($action,field_structure_actions(),true)){throw new InvalidArgumentException('Используйте предварительную проверку структуры поля.');}
    if($section==='materials'){
        if($action==='delete'){remove_image(delete_managed_material($id));}
        else{material_change_status($id,$action==='publish'?'published':$action);}
        return;
    }
    if($section==='bindings'){taxonomy_set_binding($scope,$id,$action==='attach');return;}
    $pdo=database();$pdo->beginTransaction();
    try{
        if($action==='delete'&&in_array($section,['fields','terms','vocabularies'],true)){field_structure_lock($pdo);}
        // Lock the parent for hierarchical rows and field definitions.
        $parentTable=match($section){'terms'=>'cms_vocabularies','menu_items'=>'cms_menus','fields'=>'cms_content_types',default=>null};
        if($parentTable){
            $q=$pdo->prepare('SELECT id FROM '.$parentTable.' WHERE id=? FOR UPDATE');$q->execute([$scope]);
            if(!$q->fetchColumn()){throw new InvalidArgumentException('Родительский объект удалён.');}
        }
        $row=bulk_row($section,$c,$scope,$id,true);
        if(!$row||!bulk_allowed($section,$action,$row,$user)){throw new InvalidArgumentException('Запись недоступна или защищена.');}
        if($section==='users'){
            $pdo->prepare('INSERT INTO cms_user_state(user_id,blocked,auth_version) VALUES(?,?,?) ON DUPLICATE KEY UPDATE blocked=VALUES(blocked),auth_version=VALUES(auth_version)')->execute([$id,(int)($action==='block'),bin2hex(random_bytes(16))]);
        }else{
            $where=' WHERE id=?'.(isset($c[6])?' AND '.$c[6].'=?':'');$params=isset($c[6])?[$id,$scope]:[$id];
            if($action==='delete'){
                if(in_array($section,['blocks','block_placements'],true)){placement_options_delete($pdo,$id,$section==='blocks');}
                if($section==='terms'){field_term_require_deletable($pdo,$scope,$id);}if($section==='vocabularies'){field_term_require_deletable($pdo,$id);taxonomy_binding_delete_vocabulary_settings($pdo,$id);}if($section==='fields'){field_require_deletable($id);field_layout_forget($pdo,'f_'.$id);}$pdo->prepare('DELETE FROM '.$c[3].$where)->execute($params);if($section==='menus'){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['menu_mode_'.$id]);}if($section==='fields'){field_display_save($pdo,$id,'legacy');field_group_save($pdo,$id,true);field_editor_save($pdo,$id,true);field_shared_save($pdo,$id,'');}}
            else{
                $column=in_array($action,['show','hide'],true)?'public_flag':'enabled';
                $value=in_array($action,['show','enable'],true)?1:0;
                $pdo->prepare('UPDATE '.$c[3].' SET '.$column.'=?'.$where)->execute(array_merge([$value],$params));
            }
        }
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function bulk_delete_materials(array $ids,array $user): void
{
    // All-or-nothing: clean incoming links to selected targets, including
    // links from unselected articles, without deleting those articles.
    $pdo=database();$pdo->beginTransaction();$images=[];
    try{
        $typeIds=[];
        foreach($ids as $id){
            $t=content_type_for_material($id);if(!$t){throw new InvalidArgumentException('Материал не найден.');}
            $typeIds[(int)$t['id']]=(int)$t['id'];
        }
        sort($typeIds);sort($ids);
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');
        foreach($typeIds as $tid){$q->execute([$tid]);if(!$q->fetchColumn()){throw new InvalidArgumentException('Тип удалён.');}$q->closeCursor();}
        $q=$pdo->prepare('SELECT m.*,mm.type_id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id WHERE m.id=? FOR UPDATE');
        foreach($ids as $id){
            $q->execute([$id]);$r=$q->fetch();$q->closeCursor();
            if(!$r||!in_array((int)$r['type_id'],$typeIds,true)||!material_permission($user,'delete',$r,(int)$r['type_id'])){
                throw new InvalidArgumentException('Один из материалов недоступен для удаления.');
            }
            $images[]=$r['image_name'];$images[]=material_sidebar_image($id);
        }
        $marks=implode(',',array_fill(0,count($ids),'?'));
        material_remove_incoming_references($pdo,$ids);
        $pdo->prepare('DELETE FROM cms_settings WHERE name IN ('.$marks.')')->execute(array_map(static fn($id)=>'free_tag_pending_'.$id,$ids));
        $pdo->prepare('DELETE FROM cms_materials WHERE id IN ('.$marks.')')->execute($ids);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
    foreach($images as $image){remove_image($image);}
}
function bulk_depth(array $rows,int $id): int
{
    $seen=[];$depth=0;
    while(isset($rows[$id])&&!empty($rows[$id]['parent_id'])&&!isset($seen[$id])){
        $seen[$id]=true;$id=(int)$rows[$id]['parent_id'];$depth++;
    }
    return $depth;
}
function bulk_error(Throwable $e): string
{
    if($e instanceof PDOException){
        if((int)($e->errorInfo[1]??0)===1451){return 'Запись используется другими объектами или содержит неудалённые дочерние записи.';}
        error_log('CMS bulk: '.$e->getCode());return 'Ошибка базы данных; операция для записи отменена.';
    }
    if($e instanceof InvalidArgumentException||$e instanceof DomainException||$e instanceof OutOfBoundsException){return $e->getMessage();}
    error_log('CMS bulk: '.get_class($e));return 'Операция не выполнена.';
}
function bulk_execute(string $section,array $c,int $scope,string $action,array $ids,array $user,array $typeTokens=[]): array
{
    if($section==='bindings'){
        try{taxonomy_binding_apply($scope,$ids,$action==='attach'?'attach':'detach_keep');return ['done'=>$ids,'failed'=>[]];}
        catch(Throwable $e){return ['done'=>[],'failed'=>array_fill_keys($ids,bulk_error($e))];}
    }
    if($section==='materials'&&$action==='delete'){
        try{bulk_delete_materials($ids,$user);return ['done'=>$ids,'failed'=>[]];}
        catch(Throwable $e){return ['done'=>[],'failed'=>array_fill_keys($ids,bulk_error($e).' Вся группа сохранена.')];}
    }
    if($action==='delete'&&in_array($section,['terms','menu_items'],true)){
        $rows=$section==='terms'?vocabulary_terms($scope):menu_items($scope);$byId=array_column($rows,null,'id');
        usort($ids,static fn($a,$b)=>bulk_depth($byId,$b)<=>bulk_depth($byId,$a));
    }
    $done=[];$failed=[];
    foreach($ids as $id){
        try{bulk_one($section,$c,$scope,$action,$id,$user,$typeTokens[$id]??'');$done[]=$id;}
        catch(Throwable $e){$failed[$id]=bulk_error($e);}
    }
    return compact('done','failed');
}

// Independent form: existing row forms are never nested inside a bulk form.
function bulk_toolbar(string $section,int $scope=0,string $suffix=''): string
{
    $c=bulk_config($section);$id='bulk-'.$section.'-'.$scope.($suffix!==''?'-'.$suffix:'');
    static $script=false;
    if(!$script){echo '<script src="'.e(url('assets/js/bulk.js?v='.CMS_VERSION)).'" defer></script>';$script=true;}
    echo '<form class="bulk-toolbar" id="'.e($id).'" method="post" action="'.e(url('admin/bulk.php')).'" data-bulk-form>'
        .csrf_field().'<input type="hidden" name="section" value="'.e($section).'"><input type="hidden" name="scope" value="'.e($scope).'">'
        .'<input type="hidden" name="ids" value="[]"><input type="hidden" name="stage" value="preview">'
        .'<label for="'.e($id.'-action').'">Массовые операции</label><select id="'.e($id.'-action').'" name="operation" required><option value="">Выберите действие</option>';
    foreach($c[5] as $op){echo '<option value="'.e($op).'">'.e(bulk_actions()[$op]).'</option>';}
    echo '</select><span data-bulk-count aria-live="polite">Выбрано: 0</span><button type="submit" disabled>Выполнить</button><small>Выбор всех — только строки этой таблицы.</small></form>';
    return $id;
}
function bulk_header(string $id): void
{
    echo '<th class="bulk-cell"><input type="checkbox" aria-label="Выбрать все строки таблицы" data-bulk-all="'.e($id).'"></th>';
}
function bulk_checkbox(string $form,int $id,string $label,bool $allowed=true): void
{
    echo '<td class="bulk-cell"><input type="checkbox" aria-label="'.e('Выбрать '.$label).'" data-bulk-row="'.e($form).'" value="'.e($id).'"'.($allowed?'':' disabled').'></td>';
}

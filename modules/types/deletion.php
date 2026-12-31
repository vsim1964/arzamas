<?php
declare(strict_types=1);

// Base name changed in schema 21; retain protection for legacy databases too.
function type_deletion_protected(array $type): bool
{
    return in_array($type['machine_name'],['page','material'],true);
}

function type_deletion_rows(PDO $pdo,string $sql,array $args=[]): array
{
    $q=$pdo->prepare($sql);$q->execute($args);return $q->fetchAll(PDO::FETCH_ASSOC);
}

function type_deletion_own_layout(array $target,int $id): bool
{
    return $target['id']===$id&&(($target['scope']==='material'&&$target['level']==='type')||($target['scope']==='section'&&$target['level']==='page'));
}

function type_deletion_strip_group(array &$options,array $fieldIds): bool
{
    if(!is_array($options['group']['fields']??null)){return false;}
    $changed=false;
    foreach($fieldIds as $fid){if(array_key_exists($fid,$options['group']['fields'])){unset($options['group']['fields'][$fid]);$changed=true;}}
    return $changed;
}

// The preview is also the execution plan. No implicit deletion of publications,
// unrelated fields, shared blocks, dictionaries, or another type's data.
function type_deletion_plan(PDO $pdo,int $id): array
{
    $type=content_type($id);
    if(!$type){throw new InvalidArgumentException('Тип материала не найден.');}
    $settings=site_settings();ksort($settings);
    $blockers=[];$changes=[];$removeSettings=[];$updateSettings=[];$blockBodies=[];$masters=[];
    $issue=static function(string $group,string $label,string $path='')use(&$blockers):void{$blockers[]=['group'=>$group,'label'=>$label,'path'=>$path];};
    $change=static function(string $group,string $label,string $path='')use(&$changes):void{$changes[]=['group'=>$group,'label'=>$label,'path'=>$path];};
    if(type_deletion_protected($type)){$issue('Защищённый тип','Базовый тип «Страница» удалить нельзя.');}

    $materials=type_deletion_rows($pdo,'SELECT m.id,m.title,m.status FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id WHERE mm.type_id=? ORDER BY m.id',[$id]);
    if($materials){$issue('Материалы',count($materials).' материалов. Перенесите или удалите их отдельно с проверкой данных и ссылок.','admin/materials.php?type%5B%5D='.$id.'&size=all');}
    $fields=type_deletion_rows($pdo,'SELECT * FROM cms_content_fields WHERE type_id=? ORDER BY id',[$id]);
    $fieldIds=array_map('intval',array_column($fields,'id'));
    try{$catalog=common_field_catalog();$storedMasters=common_field_stored($settings);}catch(InvalidArgumentException $e){$catalog=[];$storedMasters=[];$issue('Общие поля',$e->getMessage(),'admin/fields.php?type=common');}
    foreach($fields as $f){
        $fid=(int)$f['id'];$key=field_shared_key($settings,$fid);
        if($key!==''){
            $entry=$catalog[$key]??null;
            if(!$entry||$entry['conflict']){$issue('Общие поля','Несовместимое определение: '.$f['label'],'admin/common-field.php?key='.$key);}
            else{
                // Legacy shared definitions may be derived only from attachments.
                // Preserve even the last attachment's master before deleting it.
                if(!isset($settings['common_field_'.$key])){$masters[$key]=$entry['definition'];}
                $change('Общие поля',$f['label'].' — удалить только подключение'.(field_attachment_enabled($settings,$fid)?'':' (было отключено)'),'admin/common-field.php?key='.$key);
            }
        }else{$change('Собственные поля',$f['label'],'admin/type-fields.php?id='.$id);}
        foreach(['field_shared_','field_disabled_','field_display_','field_group_hidden_','field_editor_hidden_'] as $prefix){$removeSettings[]=$prefix.$fid;}
        // A mismatched historical/corrupt value is never deleted implicitly.
        if(type_deletion_rows($pdo,'SELECT material_id FROM cms_field_values WHERE field_id=? LIMIT 1',[$fid])||
            type_deletion_rows($pdo,'SELECT source_id FROM cms_material_references WHERE field_id=? LIMIT 1',[$fid])){
            $issue('Сохранённые значения',$f['label'].' — остались значения или ссылки','admin/type-fields.php?id='.$id);
        }
    }
    $refs=type_deletion_rows($pdo,'SELECT f.id,f.type_id,f.label,t.label AS type_label FROM cms_reference_fields r JOIN cms_content_fields f ON f.id=r.field_id JOIN cms_content_types t ON t.id=f.type_id WHERE r.target_type_id=? AND f.type_id<>? ORDER BY f.id',[$id,$id]);
    foreach($refs as $f){
        $key=field_shared_key($settings,(int)$f['id']);
        $issue('Поля-ссылки',$f['type_label'].' / '.$f['label'],$key!==''?'admin/common-field.php?key='.$key:'admin/field-edit.php?type='.$f['type_id'].'&id='.$f['id']);
    }
    foreach($storedMasters as $key=>$def){
        if(($def['target_type']??null)===$type['machine_name']){$issue('Общие поля-ссылки',$def['label'].' — тип назначения','admin/common-field.php?key='.$key);}
    }
    // Also protect a legacy derived master with the removed type as destination.
    foreach($masters as $key=>$def){
        if(($def['target_type']??null)===$type['machine_name']){$issue('Общие поля-ссылки',$def['label'].' — тип назначения','admin/common-field.php?key='.$key);}
    }

    $blocks=type_deletion_rows($pdo,'SELECT * FROM cms_blocks ORDER BY id');
    $deleteBlocks=[];$legacyBlocks=[];
    foreach($blocks as $b){
        $bid=(int)$b['id'];
        if($b['kind']==='material_field'&&in_array((int)$b['body'],$fieldIds,true)&&(string)(int)$b['body']===(string)$b['body']){
            $deleteBlocks[$bid]=$b;
            $change('Блоки собственных подключений',$b['label'].' — удалить блок данного поля','admin/block-edit.php?id='.$bid);
        }elseif((int)$b['material_type_id']===$id){
            $legacyBlocks[]=$bid;
            $change('Библиотека блоков',$b['label'].' — очистить устаревшее ограничение; блок сохранить','admin/block-edit.php?id='.$bid);
        }
    }

    foreach($settings as $key=>$raw){
        $target=layout_parse_key((string)$key);
        if($target){
            if(type_deletion_own_layout($target,$id)){$removeSettings[]=$key;$change('Собственные компоновки',$key);continue;}
            if($raw===''){continue;}
            try{$layout=layout_decode($raw);}catch(Throwable $e){$issue('Компоновки','Не удаётся прочитать '.$key,'admin/page-presentations.php');continue;}
            $modified=false;
            foreach($layout['items'] as &$item){
                $bid=(int)$item['block_id'];
                if(isset($deleteBlocks[$bid])){$issue('Другие компоновки',$deleteBlocks[$bid]['label'].' используется в '.$key,layout_target_url($target['scope'],$target['level'],$target['id']));}
                if(isset($item['options'])&&type_deletion_strip_group($item['options'],$fieldIds)){$modified=true;}
            }unset($item);
            if($modified){$updateSettings[$key]=json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$change('Группы полей','Очистить ссылки на удаляемые поля в '.$key);}
        }
    }

    $placements=type_deletion_rows($pdo,'SELECT p.*,b.label FROM cms_block_placements p JOIN cms_blocks b ON b.id=p.block_id ORDER BY p.id');
    $deletePlacements=[];
    foreach($placements as $p){
        $pid=(int)$p['id'];$key='placement_options_'.$pid;
        if((int)$p['material_type_id']===$id||($p['page_scope']==='section'&&(string)$p['page_key']===(string)$id)||isset($deleteBlocks[(int)$p['block_id']])){
            $deletePlacements[]=$pid;$removeSettings[]=$key;
            $change('Размещения блоков',$p['label'].' (№'.$pid.') — удалить размещение','admin/block-placement.php?id='.$pid);continue;
        }
        if(!isset($settings[$key])){continue;}
        try{$options=block_options($settings[$key]);}catch(Throwable $e){$issue('Размещения','Повреждены настройки: '.$p['label'],'admin/block-placement.php?id='.$pid);continue;}
        if(type_deletion_strip_group($options,$fieldIds)){$updateSettings[$key]=json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$change('Группы полей','Очистить группу: '.$p['label']);}
    }
    foreach($blocks as $b){
        if($b['kind']!=='material_fields'||$b['body']===''){continue;}
        try{$options=block_options($b['body']);}catch(Throwable $e){$issue('Блоки','Повреждены настройки: '.$b['label'],'admin/block-edit.php?id='.$b['id']);continue;}
        if(type_deletion_strip_group($options,$fieldIds)){$blockBodies[(int)$b['id']]=json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$change('Группы полей','Очистить группу: '.$b['label']);}
    }

    // Do not turn a restricted array into an all-types array, or discard a filter.
    $views=type_deletion_rows($pdo,'SELECT * FROM cms_views ORDER BY id');
    foreach($views as $v){
        $path='admin/view-edit.php?id='.$v['id'];
        try{$cfg=view_decode($v);}catch(Throwable $e){$issue('Массивы данных','Повреждены настройки: '.$v['label'],$path);continue;}
        $usesType=in_array($id,array_map('intval',is_array($cfg['types']??null)?$cfg['types']:[]),true);
        $roles=field_view_roles($cfg,array_map(static fn($fid)=>'f_'.$fid,$fieldIds));
        if(!is_array($cfg['types']??null)){$issue('Массивы данных','Некорректный источник: '.$v['label'],$path);continue;}
        if($usesType||$roles){$issue('Массивы данных',$v['label'].' — '.implode(', ',array_merge($usesType?['источник материалов']:[],$roles)).'. Измените источник/поля или удалите массив.',$path);}
    }

    $menuItems=type_deletion_rows($pdo,'SELECT * FROM cms_menu_items ORDER BY id');
    $deleteMenus=[];
    foreach($menuItems as $m){
        if($m['target_kind']!=='section'||(int)$m['target_id']!==$id){continue;}
        $path='admin/menu-items.php?menu='.$m['menu_id'];
        $children=array_filter($menuItems,static fn($r)=>(int)$r['parent_id']===(int)$m['id']);
        if($children){$issue('Меню',$m['label'].' — есть вложенные пункты; измените назначение или перенесите их.',$path);}
        else{$deleteMenus[]=(int)$m['id'];$change('Меню',$m['label'].' — удалить пункт',$path);}
    }
    $aliases=type_deletion_rows($pdo,"SELECT id,slug FROM cms_aliases WHERE target_kind='section' AND target_id=? ORDER BY id",[$id]);
    foreach($aliases as $a){$change('Адреса страниц',$a['slug'].' — удалить адрес раздела','admin/site.php');}
    if(isset($settings['catalog_config'])){
        $cfg=json_decode($settings['catalog_config'],true);
        if(!is_array($cfg)){$issue('Каталог','Повреждены настройки каталога.','admin/pages.php');}
        else{
            $names=is_array($cfg['types']??null)?$cfg['types']:[];$labels=is_array($cfg['labels']??null)?$cfg['labels']:[];
            if(in_array($type['machine_name'],$names,true)||array_key_exists($type['machine_name'],$labels)){
                $cfg['types']=array_values(array_diff($names,[$type['machine_name']]));
                unset($labels[$type['machine_name']]);$cfg['labels']=$labels;
                if(($cfg['scope']??'')==='selected'&&!array_intersect($cfg['types'],array_column(array_filter(content_types(),static fn($t)=>(int)$t['id']!==$id),'machine_name'))){
                    $issue('Каталог','Удаляется последний выбранный тип. Выберите другой источник каталога.','admin/pages.php');
                }else{$updateSettings['catalog_config']=json_encode($cfg,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);$change('Каталог','Убрать удаляемый раздел из настроек');}
            }
        }
    }
    foreach(['type_metadata_'.$id.'_type','type_metadata_'.$id.'_date','type_group_standard_'.$id,'type_taxonomy_editor_hidden_'.$id,'type_editor_hidden_'.$id,'geo_type_'.$id] as $key){
        if(isset($settings[$key])){$removeSettings[]=$key;$change('Настройки типа',$key);}
    }
    foreach($settings as $key=>$value){if(preg_match('/\Atype_taxonomy_hidden_'.$id.'_[1-9][0-9]*\z/D',$key)){$removeSettings[]=$key;$change('Настройки типа',$key);}}
    foreach($deleteBlocks as $bid=>$b){$removeSettings[]='block_library_style_'.$bid;}
    $bindings=type_deletion_rows($pdo,'SELECT v.id,v.label FROM cms_type_vocabularies tv JOIN cms_vocabularies v ON v.id=tv.vocabulary_id WHERE tv.type_id=? ORDER BY v.id',[$id]);
    foreach($bindings as $v){$change('Словари',$v['label'].' — отключить, словарь и термины сохранить');}
    $permissions=type_deletion_rows($pdo,'SELECT role_id,permission FROM cms_role_type_permissions WHERE type_id=? ORDER BY role_id,permission',[$id]);
    if($permissions){$change('Права доступа',count($permissions).' назначений прав — удалить только для этого типа');}
    $removeSettings=array_values(array_unique($removeSettings));sort($removeSettings);
    $plan=compact('type','materials','fields','blockers','changes','removeSettings','updateSettings','blockBodies','masters','deleteBlocks','legacyBlocks','deletePlacements','deleteMenus','aliases','bindings','permissions');
    // Include previous values of anything changed, to invalidate a stale preview.
    $before=array_intersect_key($settings,array_fill_keys(array_merge($removeSettings,array_keys($updateSettings)),true));ksort($before);
    $plan['token']=hash('sha256',json_encode([$plan,$before],JSON_THROW_ON_ERROR));
    return $plan;
}

function type_deletion_apply(int $id,string $token,array $user): array
{
    if(!is_superadmin($user)){throw new InvalidArgumentException('Удаление типа доступно администратору сайта.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        field_structure_lock($pdo);
        // Lock configuration rows in deterministic order. FK constraints provide
        // a final guard even where another writer does not use structure locks.
        foreach(['cms_content_fields'=>'id','cms_reference_fields'=>'field_id','cms_blocks'=>'id','cms_block_placements'=>'id','cms_views'=>'id','cms_settings'=>'name','cms_menu_items'=>'id','cms_aliases'=>'id'] as $table=>$key){
            $pdo->query("SELECT $key FROM $table ORDER BY $key FOR UPDATE")->fetchAll();
        }
        $p=type_deletion_plan($pdo,$id);
        if(!hash_equals($p['token'],$token)){throw new InvalidArgumentException('Зависимости изменились. Повторите проверку.');}
        if($p['blockers']){throw new InvalidArgumentException('Сначала устраните блокирующие зависимости.');}
        foreach($p['masters'] as $key=>$def){common_field_store($pdo,$key,$def);}
        foreach($p['updateSettings'] as $key=>$value){theme_setting_set($pdo,$key,$value);}
        foreach($p['blockBodies'] as $bid=>$body){$pdo->prepare('UPDATE cms_blocks SET body=? WHERE id=?')->execute([$body,$bid]);}
        foreach($p['deletePlacements'] as $pid){$pdo->prepare('DELETE FROM cms_block_placements WHERE id=?')->execute([$pid]);}
        foreach($p['deleteBlocks'] as $bid=>$b){$pdo->prepare('DELETE FROM cms_blocks WHERE id=?')->execute([$bid]);}
        foreach($p['legacyBlocks'] as $bid){$pdo->prepare('UPDATE cms_blocks SET material_type_id=NULL WHERE id=?')->execute([$bid]);}
        foreach($p['deleteMenus'] as $mid){$pdo->prepare('DELETE FROM cms_menu_items WHERE id=?')->execute([$mid]);}
        foreach($p['aliases'] as $a){$pdo->prepare('DELETE FROM cms_aliases WHERE id=?')->execute([$a['id']]);}
        foreach($p['removeSettings'] as $key){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
        // All definitions are empty at this point; reference definitions cascade.
        $pdo->prepare('DELETE FROM cms_content_fields WHERE type_id=?')->execute([$id]);
        $q=$pdo->prepare('DELETE FROM cms_content_types WHERE id=?');$q->execute([$id]);
        if($q->rowCount()!==1){throw new InvalidArgumentException('Тип уже удалён.');}
        $pdo->commit();return $p;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

function render_type_deletion_rows(array $rows): void
{
    if(!$rows){echo '<p>Нет.</p>';return;}
    $groups=[];
    foreach($rows as $r){$groups[$r['group']][]=$r;}
    foreach($groups as $label=>$items){
        echo '<details open><summary>'.e($label).' — '.count($items).'</summary><ul>';
        foreach($items as $r){echo '<li>'.($r['path']!==''?'<a href="'.e(url($r['path'])).'">'.e($r['label']).'</a>':e($r['label'])).'</li>';}
        echo '</ul></details>';
    }
}

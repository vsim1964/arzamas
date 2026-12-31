<?php
declare(strict_types=1);

// Stable per-type field IDs remain the storage, block and Arrays identities.
// The common definition is independent of attachments, including when none are selected.
function common_field_key(mixed $key): bool{return is_string($key)&&preg_match('/\A[a-f0-9]{32}\z/D',$key)===1;}
function field_attachment_enabled(array $settings,int $id): bool{return ($settings['field_disabled_'.$id]??'0')!=='1';}
function field_enabled_sql(string $alias='f'): string
{
    if(!in_array($alias,['f','cms_content_fields'],true)){throw new LogicException('Invalid field alias');}
    return "NOT EXISTS (SELECT 1 FROM cms_settings fd WHERE fd.name=CONCAT('field_disabled_',".$alias.".id) AND fd.value='1')";
}
function field_attachment_save(PDO $pdo,int $id,bool $enabled): void
{
    if($enabled){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['field_disabled_'.$id]);}
    else{theme_setting_set($pdo,'field_disabled_'.$id,'1');}
}
function common_field_definition(array $row,?array $reference,array $settings): array
{
    $id=(int)$row['id'];
    return ['machine_name'=>$row['machine_name'],'label'=>$row['label'],'field_type'=>$row['field_type'],
        'options'=>field_options($row),'help_text'=>$row['help_text'],'target_type'=>$reference['target_type']??null,
        'multiple'=>(bool)($reference['multiple_flag']??false),'required'=>(bool)$row['required_flag'],
        'public'=>(bool)$row['public_flag'],'weight'=>(int)$row['weight'],'display_position'=>field_display_position($settings,$id),
        'group_included'=>field_group_included($settings,$id),'auto_attach'=>false];
}
function common_field_shape(array $d): array
{
    return array_intersect_key($d,array_flip(['machine_name','label','field_type','options','help_text','target_type','multiple']));
}
function common_field_stored(array $settings): array
{
    $out=[];
    foreach($settings as $name=>$value){
        if(!str_starts_with((string)$name,'common_field_')){continue;}$key=substr($name,13);
        if(!common_field_key($key)){continue;}
        $d=json_decode($value,true);
        if(!is_array($d)||!isset($d['machine_name'],$d['field_type'],$d['label'])){throw new InvalidArgumentException('Повреждено определение общего поля.');}
        $out[$key]=$d;
    }
    return $out;
}
function common_field_catalog_snapshot(array $settings,array $fields,array $refs,array $types): array
{
    $defs=common_field_stored($settings);$out=[];$byType=array_column($types,'machine_name','id');$refs=array_column($refs,null,'field_id');
    foreach($defs as $key=>$d){$out[$key]=['definition'=>$d,'attachments'=>[],'conflict'=>false];}
    foreach($fields as $f){
        $id=(int)$f['id'];$key=field_shared_key($settings,$id);if($key===''){continue;}
        $ref=$refs[$id]??null;if($ref){$ref['target_type']=$byType[(int)$ref['target_type_id']]??null;}
        $derived=common_field_definition($f,$ref,$settings);
        $out[$key]??=['definition'=>$derived,'attachments'=>[],'conflict'=>false];
        if(common_field_shape($out[$key]['definition'])!=common_field_shape($derived)){$out[$key]['conflict']=true;}
        $out[$key]['attachments'][(int)$f['type_id']]=$f+['attached'=>field_attachment_enabled($settings,$id)];
    }
    uasort($out,static fn($a,$b)=>strcmp($a['definition']['label'],$b['definition']['label']));
    return $out;
}
function common_field_catalog(): array
{
    $pdo=database();
    return common_field_catalog_snapshot(site_settings(),$pdo->query('SELECT * FROM cms_content_fields ORDER BY id')->fetchAll(),
        $pdo->query('SELECT * FROM cms_reference_fields')->fetchAll(),content_types());
}
function common_field_store(PDO $pdo,string $key,array $d): void
{
    if(!common_field_key($key)){throw new InvalidArgumentException('Некорректный ключ общего поля.');}
    theme_setting_set($pdo,'common_field_'.$key,json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
}
function common_field_validate_definition(array $d): void
{
    if(!valid_machine_name($d['machine_name'])||!valid_label($d['label'])||!isset(field_types()[$d['field_type']],field_display_positions()[$d['display_position']])||
        strlen($d['help_text'])>10000||preg_match('//u',$d['help_text'])!==1||$d['weight']< -10000||$d['weight']>10000){throw new InvalidArgumentException('Проверьте настройки общего поля.');}
    if($d['field_type']==='select'){if(parse_field_options(implode("\n",$d['options']))!==$d['options']){throw new InvalidArgumentException('Некорректный список значений.');}}
    elseif($d['field_type']==='term_reference'){if(count($d['options'])!==1||!field_term_vocabulary(['options_json'=>json_encode($d['options'])])){throw new InvalidArgumentException('Выберите словарь.');}}
    elseif($d['options']){throw new InvalidArgumentException('Лишние варианты поля.');}
    if($d['field_type']==='entity_reference'){
        if(!is_string($d['target_type'])||!in_array($d['target_type'],array_column(content_types(),'machine_name'),true)){throw new InvalidArgumentException('Выберите тип связанного материала.');}
    }elseif($d['target_type']!==null||$d['multiple']){throw new InvalidArgumentException('Лишние настройки связи.');}
}
function common_field_attach_locked(PDO $pdo,string $key,array $d,int $typeId): int
{
    $type=content_type($typeId);if(!$type){throw new InvalidArgumentException('Тип материала не найден.');}
    $settings=site_settings();
    foreach(content_fields($typeId,true) as $f){
        if($f['machine_name']!==$d['machine_name']){continue;}
        $id=(int)$f['id'];
        if(field_shared_key($settings,$id)!==$key){throw new InvalidArgumentException('В типе «'.$type['label'].'» уже есть другое поле с именем '.$d['machine_name'].'.');}
        if(!field_attachment_enabled($settings,$id)&&$f['required_flag']&&field_structure_missing($pdo,$f)>0){
            // Retain the existing requirement only if all values are present.
            $pdo->prepare('UPDATE cms_content_fields SET required_flag=0 WHERE id=?')->execute([$id]);
        }
        field_attachment_save($pdo,$id,true);return $id;
    }
    // New attachments cannot impose a required value on previously saved materials.
    $q=$pdo->prepare('SELECT 1 FROM cms_material_type_map WHERE type_id=? LIMIT 1');$q->execute([$typeId]);
    $required=$d['required']&&!$q->fetchColumn();
    $pdo->prepare('INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,public_flag,weight,options_json,help_text) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$typeId,$d['machine_name'],$d['label'],$d['field_type'],(int)$required,(int)$d['public'],$d['weight'],json_encode($d['options'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$d['help_text']]);
    $id=(int)$pdo->lastInsertId();
    if($d['field_type']==='entity_reference'){
        $target=array_column(content_types(),'id','machine_name')[$d['target_type']]??null;
        if(!$target){throw new InvalidArgumentException('Тип назначения поля не найден.');}
        $pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,?)')->execute([$id,$target,(int)$d['multiple']]);
    }
    field_shared_save($pdo,$id,$key);field_display_save($pdo,$id,$d['display_position']);field_group_save($pdo,$id,$d['group_included']);
    return $id;
}
function common_field_promote_locked(PDO $pdo,int $id): string
{
    $q=$pdo->prepare('SELECT * FROM cms_content_fields WHERE id=?');$q->execute([$id]);$f=$q->fetch();
    if(!$f){throw new InvalidArgumentException('Поле не найдено.');}
    $settings=site_settings();$key=field_shared_key($settings,$id);
    if($key!==''){return $key;}
    foreach(common_field_catalog() as $entry){if($entry['definition']['machine_name']===$f['machine_name']){throw new InvalidArgumentException('Общее поле с таким системным именем уже существует. Автоматическое объединение запрещено.');}}
    $key=bin2hex(random_bytes(16));$r=$f['field_type']==='entity_reference'?reference_settings($id):null;
    if($r){$r['target_type']=content_type((int)$r['target_type_id'])['machine_name']??null;}
    $d=common_field_definition($f,$r,$settings);common_field_validate_definition($d);
    common_field_store($pdo,$key,$d);field_shared_save($pdo,$id,$key);
    return $key;
}
function common_field_promote(PDO $pdo,int $id): string
{
    $pdo->beginTransaction();
    try{field_structure_lock($pdo);$key=common_field_promote_locked($pdo,$id);$pdo->commit();return $key;}
    catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function common_field_save(PDO $pdo,string $key,array $d,array $selected,array $seenTypes,?string $expectedKind=null): string
{
    $pdo->beginTransaction();
    try{
        field_structure_lock($pdo);
        $types=array_map('intval',array_column(content_types(),'id'));sort($types);sort($seenTypes);
        if($types!==$seenTypes||array_diff($selected,$types)){throw new InvalidArgumentException('Список типов изменился. Откройте форму заново.');}
        $catalog=common_field_catalog();$old=$key!==''?($catalog[$key]??null):null;
        if($key!==''&&(!$old||$old['conflict'])){throw new InvalidArgumentException('Общее поле отсутствует или имеет несовместимые определения.');}
        if($old&&$expectedKind!==null&&$old['definition']['field_type']!==$expectedKind){throw new InvalidArgumentException('Вид общего поля изменился. Откройте форму заново.');}
        if($old&&array_diff_key(common_field_shape($old['definition']),common_field_shape($d))){throw new InvalidArgumentException('Неполные настройки поля.');}
        if($old){
            foreach(['machine_name','options','target_type','multiple'] as $k){if($old['definition'][$k]!==$d[$k]){throw new InvalidArgumentException('Нельзя изменять формат существующего поля.');}}
        }
        if($old&&$old['definition']['field_type']!==$d['field_type']){field_structure_validate_kind_change($pdo,$old['definition']['field_type'],$d['field_type'],array_column($old['attachments'],'id'));}
        common_field_validate_definition($d);
        if($key===''){$key=bin2hex(random_bytes(16));}
        foreach($catalog as $other=>$entry){if($other!==$key&&$entry['definition']['machine_name']===$d['machine_name']){throw new InvalidArgumentException('Общее поле с таким системным именем уже существует.');}}
        common_field_store($pdo,$key,$d);
        foreach($old['attachments']??[] as $tid=>$f){
            $fid=(int)$f['id'];
            $pdo->prepare('UPDATE cms_content_fields SET label=?,field_type=?,help_text=? WHERE id=?')->execute([$d['label'],$d['field_type'],$d['help_text'],$fid]);
            if(!in_array($tid,$selected,true)&&$f['attached']){
                field_attachment_save($pdo,$fid,false);

            }
        }
        foreach($selected as $tid){common_field_attach_locked($pdo,$key,$d,$tid);}
        $pdo->commit();return $key;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
// A submitted selection is all-or-nothing; no existing connections are detached.
function common_field_selection(mixed $raw,array $catalog): array
{
    if(!is_array($raw)||!array_is_list($raw)){throw new InvalidArgumentException('Некорректный список общих полей.');}
    $selected=[];
    foreach($raw as $key){
        if(!common_field_key($key)||!isset($catalog[$key])||$catalog[$key]['conflict']){throw new InvalidArgumentException('Одно из общих полей недоступно. Откройте форму заново.');}
        $selected[$key]=$key;
    }
    return array_values($selected);
}
function common_fields_attach_selected_locked(PDO $pdo,int $typeId,mixed $raw): int
{
    $catalog=common_field_catalog();$selected=common_field_selection($raw,$catalog);
    foreach($selected as $key){
        $entry=$catalog[$key];
        common_field_store($pdo,$key,$entry['definition']);
        common_field_attach_locked($pdo,$key,$entry['definition'],$typeId);
    }
    return count($selected);
}
function common_fields_attach_new_type(PDO $pdo,int $typeId): void
{
    foreach(common_field_catalog() as $key=>$entry){
        if(!$entry['conflict']&&!empty($entry['definition']['auto_attach'])){common_field_attach_locked($pdo,$key,$entry['definition'],$typeId);}
    }
}
function common_field_exchange_definitions(int $typeId): array
{
    $settings=site_settings();$fields=content_fields($typeId,true);
    foreach($fields as &$f){if(!field_attachment_enabled($settings,(int)$f['id'])){$f['required_flag']=0;$f['public_flag']=0;}}unset($f);
    return $fields;
}
// Public block selection never includes disabled or private values.
function common_field_public_value(array $fields,string $key,array $settings): ?array
{
    if(!common_field_key($key)){return null;}
    foreach($fields as $f){if(field_shared_key($settings,(int)$f['id'])===$key&&field_attachment_enabled($settings,(int)$f['id'])){return $f;}}
    return null;
}


function common_field_require_target_deletable(string $name): void
{
    foreach(common_field_stored(site_settings()) as $d){
        if(($d['target_type']??null)===$name){throw new InvalidArgumentException('Тип используется общим полем «'.$d['label'].'».');}
    }
}
function common_field_delete(PDO $pdo,string $key): void
{
    $pdo->beginTransaction();
    try{
        field_structure_lock($pdo);$entry=common_field_catalog()[$key]??null;
        if(!$entry||$entry['conflict']){throw new InvalidArgumentException('Общее поле отсутствует или несовместимо.');}
        foreach(field_sets(site_settings()) as $set){
            if(isset($set['fields'][$key])){throw new InvalidArgumentException('Сначала уберите поле из набора «'.$set['label'].'».');}
        }
        $q=$pdo->prepare("SELECT 1 FROM cms_blocks WHERE kind='material_common_field' AND body=?");$q->execute([$key]);
        if($q->fetchColumn()){throw new InvalidArgumentException('Сначала удалите блоки общего поля.');}
        foreach($entry['attachments'] as $f){
            if($f['attached']){throw new InvalidArgumentException('Сначала отключите поле от всех типов.');}
            $id=(int)$f['id'];field_require_deletable($id);
            foreach(['cms_field_values','cms_material_references'] as $table){
                $q=$pdo->prepare('SELECT 1 FROM '.$table.' WHERE field_id=? LIMIT 1');$q->execute([$id]);
                if($q->fetchColumn()){throw new InvalidArgumentException('У поля есть сохранённые значения. Удаление запрещено.');}
            }
            field_layout_forget($pdo,'f_'.$id);
            $pdo->prepare('DELETE FROM cms_content_fields WHERE id=?')->execute([$id]);
            field_shared_save($pdo,$id,'');field_attachment_save($pdo,$id,true);field_display_save($pdo,$id,'legacy');field_group_save($pdo,$id,true);field_editor_save($pdo,$id,true);
        }
        field_layout_forget($pdo,'c_'.$key);
        $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['common_field_'.$key]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

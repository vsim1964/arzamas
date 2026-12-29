<?php
declare(strict_types=1);

function reference_settings(int $fieldId): ?array
{
    $stmt=database()->prepare('SELECT r.*,t.label AS target_label FROM cms_reference_fields r JOIN cms_content_types t ON t.id=r.target_type_id WHERE r.field_id=?');
    $stmt->execute([$fieldId]);return $stmt->fetch()?:null;
}

function reference_candidates(int $typeId,bool $publicOnly=false,int $excludeId=0): array
{
    $stmt=database()->prepare('SELECT m.id,m.title,m.status,m.author_id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id WHERE mm.type_id=? AND m.id<>?'.($publicOnly?" AND m.status='published'":'').' ORDER BY m.title,m.id');
    $stmt->execute([$typeId,$excludeId]);$rows=$stmt->fetchAll();
    if($publicOnly){return $rows;}
    $actor=current_user();return array_values(array_filter($rows,fn($r)=>material_can_read($actor,$r,$typeId)));
}

// Pure normalization; existence and allowed type are checked separately.
function reference_ids(mixed $raw,bool $multiple,bool $required,int $sourceId=0): array
{
    if(!is_array($raw)){throw new InvalidArgumentException('Некорректный выбор связанных материалов.');}
    $ids=[];
    foreach($raw as $value){
        if($value===''){continue;}
        $id=material_id($value);
        if(!$id||$id===$sourceId){throw new InvalidArgumentException('Недопустимая ссылка на материал.');}
        $ids[$id]=$id;
    }
    if(($required&&!$ids)||(!$multiple&&count($ids)>1)||count($ids)>100){
        throw new InvalidArgumentException('Проверьте обязательность и допустимое количество ссылок (не более 100).');
    }
    return array_values($ids);
}

function validate_reference_field(array $field,mixed $raw,int $sourceId=0,array $futureTypes=[]): array
{
    $settings=reference_settings((int)$field['id']);
    if(!$settings){throw new InvalidArgumentException('Настройки поля связи отсутствуют.');}
    $ids=reference_ids($raw,(bool)$settings['multiple_flag'],(bool)$field['required_flag'],$sourceId);
    if(!$ids){return [];}
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=database()->prepare('SELECT m.id,m.status,m.author_id,mm.type_id FROM cms_material_type_map mm JOIN cms_materials m ON m.id=mm.material_id WHERE mm.material_id IN ('.$marks.')');
    $stmt->execute($ids);
    $found=$stmt->fetchAll();
    $found=array_values(array_filter($found,fn($row)=>(int)($futureTypes[(int)$row['id']]??$row['type_id'])===(int)$settings['target_type_id']));
    if(count($found)!==count($ids)){throw new InvalidArgumentException('Связанный материал удалён или имеет другой тип.');}
    $existing=$sourceId?(material_reference_values($sourceId)[(int)$field['id']]??[]):[];
    $actor=current_user();
    foreach($found as $target){if(!in_array((int)$target['id'],$existing,true)&&!material_can_read($actor,$target,(int)$settings['target_type_id'])){throw new InvalidArgumentException('Связанный материал недоступен.');}}
    return $ids;
}

function material_reference_values(int $id): array
{
    $stmt=database()->prepare('SELECT field_id,target_id FROM cms_material_references WHERE source_id=? ORDER BY field_id,position,target_id');
    $stmt->execute([$id]);$values=[];
    foreach($stmt->fetchAll() as $row){$values[(int)$row['field_id']][]=(int)$row['target_id'];}
    return $values;
}

function save_material_references(PDO $pdo,int $id,array $fields,array $values): void
{
    $validated=[];
    foreach($fields as $field){if($field['field_type']==='entity_reference'){$fid=(int)$field['id'];$validated[$fid]=validate_reference_field($field,$values[$fid]??[],$id);}}
    $delete=$pdo->prepare('DELETE FROM cms_material_references WHERE source_id=? AND field_id=?');
    foreach(array_keys($validated) as $fid){$delete->execute([$id,$fid]);}
    $insert=$pdo->prepare('INSERT INTO cms_material_references(source_id,field_id,target_id,position) VALUES(?,?,?,?)');
    foreach($fields as $field){
        if($field['field_type']!=='entity_reference'){continue;}
        $fieldId=(int)$field['id'];
        $ids=$validated[$fieldId];
        foreach($ids as $pos=>$target){$insert->execute([$id,$fieldId,$target,$pos]);}
    }
}

// Batch retrieval for public pages and Views: only public fields and published targets.
function public_reference_rows(array $sourceIds,array $fieldIds=[]): array
{
    if(!$sourceIds){return [];}
    $marks=implode(',',array_fill(0,count($sourceIds),'?'));
    $params=$sourceIds;
    $restriction='';
    if($fieldIds){$restriction=' AND r.field_id IN ('.implode(',',array_fill(0,count($fieldIds),'?')).')';$params=array_merge($params,$fieldIds);}
    $stmt=database()->prepare("SELECT r.source_id,r.field_id,m.id,m.title,f.label,f.weight FROM cms_material_references r JOIN cms_content_fields f ON f.id=r.field_id AND f.public_flag=1 AND ".field_enabled_sql()." JOIN cms_materials m ON m.id=r.target_id AND m.status='published' WHERE r.source_id IN (".$marks.")".$restriction." ORDER BY f.weight,f.id,r.position,m.id");
    $stmt->execute($params);return $stmt->fetchAll();
}

function public_reverse_references(int $id,int $page=1): array
{
    $stmt=database()->prepare("SELECT s.id,s.title,t.label AS type_label,f.id AS field_id,f.label AS field_label FROM cms_material_references r JOIN cms_content_fields f ON f.id=r.field_id AND f.public_flag=1 AND ".field_enabled_sql()." JOIN cms_materials s ON s.id=r.source_id AND s.status='published' JOIN cms_material_type_map mm ON mm.material_id=s.id JOIN cms_content_types t ON t.id=mm.type_id WHERE r.target_id=? ORDER BY t.label,f.label,f.id,s.title,s.id LIMIT 51 OFFSET ".((max(1,min(100000,$page))-1)*50));
    $stmt->execute([$id]);return $stmt->fetchAll();
}


// Incoming structured relations. One row per referring article, not per field.
function material_incoming_references(PDO $pdo,array $ids): array
{
    if(!$ids){return [];}
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $q=$pdo->prepare('SELECT m.id,m.title,m.status,m.author_id,mm.type_id,COUNT(*) AS reference_count,MAX(f.required_flag) AS has_required FROM cms_material_references r JOIN cms_materials m ON m.id=r.source_id JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_fields f ON f.id=r.field_id WHERE r.target_id IN ('.$marks.') AND r.source_id NOT IN ('.$marks.') GROUP BY m.id,m.title,m.status,m.author_id,mm.type_id ORDER BY m.title,m.id');
    $q->execute(array_merge($ids,$ids));
    return $q->fetchAll();
}

// Call only inside the same transaction that deletes the locked target rows.
// Remove exactly incoming references; outgoing references cascade on deletion.
function material_remove_incoming_references(PDO $pdo,array $ids): void
{
    if(!$pdo->inTransaction()){throw new LogicException('Reference cleanup requires a transaction.');}
    if(!$ids){return;}
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $pdo->prepare('DELETE FROM cms_material_references WHERE target_id IN ('.$marks.')')->execute($ids);
}

// Deletion authorization covers cleanup of links to the deleted target;
// do not disclose the titles of source articles the actor cannot read.
function render_material_deletion_references(array $rows,array $user): void
{
    if(!$rows){return;}
    echo '<p>На удаляемые материалы ссылаются другие материалы: '.e(count($rows)).'. Ссылки в их полях будут удалены автоматически. Сами материалы, их тексты и остальные связи сохранятся.</p><ul>';
    $hidden=0;$required=false;
    foreach($rows as $row){
        $required=$required||(bool)$row['has_required'];
        if(!material_can_read($user,$row,(int)$row['type_id'])){$hidden++;continue;}
        echo '<li>'.e($row['title']).' — '.e($row['reference_count']).' ссылок</li>';
    }
    if($hidden){echo '<li>Материалы, недоступные для просмотра: '.e($hidden).'</li>';}
    echo '</ul>';
    if($required){echo '<p class="notice">Среди удаляемых связей есть обязательные поля. Если поле опустеет, его потребуется заполнить при следующем сохранении или публикации связанного материала. Текущий статус не изменится.</p>';}
}

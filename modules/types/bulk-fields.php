<?php
declare(strict_types=1);

const BULK_FIELD_LIMIT=250;

// A field may be reused across types only via the explicit shared-field key.
// Identical names in independently created fields do not imply compatibility.
function bulk_field_signature(array $field): array
{
    $r=$field['field_type']==='entity_reference'?reference_settings((int)$field['id']):null;
    if($field['field_type']==='entity_reference'&&!$r){throw new InvalidArgumentException('Отсутствуют настройки поля связи.');}
    return [$field['machine_name'],$field['field_type'],field_options($field),$r?[(int)$r['target_type_id'],(bool)$r['multiple_flag']]:null];
}

function bulk_field_selection(array $ids,array $user): array
{
    if(!$ids||count($ids)>BULK_FIELD_LIMIT){throw new InvalidArgumentException('Выберите от 1 до '.BULK_FIELD_LIMIT.' материалов.');}
    $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
    $q=database()->prepare('SELECT m.id,m.title,m.status,m.author_id,m.updated_at,mm.type_id,t.label AS type_label FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id WHERE m.id=?');
    $rows=[];$types=[];
    foreach($ids as $id){
        $q->execute([$id]);$row=$q->fetch();$q->closeCursor();
        if(!$row||!material_permission($user,'edit',$row,(int)$row['type_id'])){throw new InvalidArgumentException('Материал №'.$id.' недоступен для редактирования. Вся группа оставлена без изменений.');}
        $rows[(int)$id]=$row;$types[(int)$row['type_id']]=true;
    }
    $settings=site_settings();$common=null;
    foreach(array_keys($types) as $typeId){
        $choices=[];
        foreach(content_fields($typeId) as $f){
            if($f['field_type']==='image'||!isset(field_types()[$f['field_type']])){continue;}
            try{$signature=bulk_field_signature($f);}catch(InvalidArgumentException){continue;}
            $shared=field_shared_key($settings,(int)$f['id']);
            $key=$shared!==''?'shared:'.$shared:'field:'.$f['id'];
            // A malformed structure must not silently choose between fields.
            if(isset($choices[$key])){throw new InvalidArgumentException('Неоднозначное общее поле. Проверьте структуру типов.');}
            $choices[$key]=['field'=>$f,'signature'=>$signature,'fields'=>[$typeId=>$f]];
        }
        if($common===null){$common=$choices;continue;}
        foreach($common as $key=>&$entry){
            if(!isset($choices[$key])||$entry['signature']!==$choices[$key]['signature']){unset($common[$key]);continue;}
            $entry['fields']+=$choices[$key]['fields'];
        }
        unset($entry);
    }
    $fields=[];
    foreach($common??[] as $entry){$fields[(int)$entry['field']['id']]=$entry;}
    return ['ids'=>$ids,'rows'=>$rows,'fields'=>$fields];
}

function bulk_field_existing(int $materialId,array $field): string|array
{
    $pdo=database();$fid=(int)$field['id'];
    if($field['field_type']==='entity_reference'){
        $q=$pdo->prepare('SELECT target_id FROM cms_material_references WHERE source_id=? AND field_id=? ORDER BY position,target_id');
        $q->execute([$materialId,$fid]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }
    $q=$pdo->prepare('SELECT field_value FROM cms_field_values WHERE material_id=? AND field_id=?');
    $q->execute([$materialId,$fid]);$v=$q->fetchColumn();
    return $v===false?'':(string)$v;
}

function bulk_field_value(array $field,mixed $raw,int $id): string|array
{
    [$checked,$errors]=submitted_fields([$field],[(int)$field['id']=>$raw],$id);
    if($errors){throw new InvalidArgumentException(implode(' ',$errors));}
    $value=$checked[(int)$field['id']];
    if($value===''||$value===[]){throw new InvalidArgumentException('Укажите непустое новое значение.');}
    return $value;
}

function bulk_field_text(array $field,string|array $value,array $user): string
{
    if($value===''||$value===[]){return '— Пусто —';}
    if($field['field_type']==='entity_reference'){
        $labels=[];
        foreach($value as $id){
            $r=material_find((int)$id);$t=content_type_for_material((int)$id);
            $labels[]=$r&&$t&&material_can_read($user,$r,(int)$t['id'])?$r['title'].' (№'.$id.')':'№'.$id;
        }
        $value=implode(', ',$labels);
    }elseif($field['field_type']==='term_reference'){
        $value=field_term_value($field,$value)['label']??('№'.$value);
    }elseif($field['field_type']==='boolean'){$value=$value==='1'?'Да':'Нет';}
    return mb_strlen($value)>300?mb_substr($value,0,300).'…':$value;
}

function bulk_field_plan(array $ids,int $fieldId,string $mode,mixed $raw,array $user): array
{
    if(!in_array($mode,['empty','replace'],true)){throw new InvalidArgumentException('Выберите режим изменения.');}
    $selection=bulk_field_selection($ids,$user);
    $entry=$selection['fields'][$fieldId]??null;
    if(!$entry){throw new InvalidArgumentException('Поле отсутствует или несовместимо хотя бы в одном выбранном типе.');}
    $items=[];$changed=0;$skipped=0;$unchanged=0;$value=null;$digest=[];
    foreach($selection['rows'] as $id=>$row){
        $f=$entry['fields'][(int)$row['type_id']];
        $old=bulk_field_existing($id,$f);
        // Validate for every selected material, even if its value is skipped.
        // In particular, a new material reference cannot point to itself.
        $new=bulk_field_value($f,$raw,$id);
        $value=$new;
        $state=$mode==='empty'&&$old!==''&&$old!==[]?'skipped':($old===$new?'unchanged':'changed');
        if($state==='changed'){$changed++;}elseif($state==='skipped'){$skipped++;}else{$unchanged++;}
        $items[$id]=['id'=>$id,'title'=>$row['title'],'type_label'=>$row['type_label'],'field_id'=>(int)$f['id'],'old'=>$old,'new'=>$new,'state'=>$state,'field'=>$f];
        $digest[]=[$id,$row['title'],$row['status'],$row['author_id'],$row['type_id'],$row['updated_at'],$f,$old,$new,$state];
    }
    $token=hash('sha256',serialize([$selection['ids'],$fieldId,$mode,$entry['signature'],$digest]));
    return compact('entry','items','changed','skipped','unchanged','value','token');
}

function bulk_field_apply(array $ids,int $fieldId,string $mode,string|array $value,string $expected,int $userId): array
{
    $pdo=database();$pdo->beginTransaction();
    try{
        $targets=is_array($value)?reference_ids($value,true,false):[];
        type_conversion_lock($pdo,array_values(array_unique(array_merge($ids,$targets))));
        $user=current_user();
        if(!$user||(int)$user['id']!==$userId){throw new InvalidArgumentException('Сеанс изменился. Повторите предварительную проверку.');}
        $plan=bulk_field_plan($ids,$fieldId,$mode,$value,$user);
        if(!hash_equals($expected,$plan['token'])){throw new InvalidArgumentException('Материалы или значения полей изменились. Повторите предварительную проверку.');}
        $scalar=$pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE field_value=VALUES(field_value)');
        $delete=$pdo->prepare('DELETE FROM cms_material_references WHERE source_id=? AND field_id=?');
        $insert=$pdo->prepare('INSERT INTO cms_material_references(source_id,field_id,target_id,position) VALUES(?,?,?,?)');
        $touch=$pdo->prepare('UPDATE cms_materials SET updated_at=CURRENT_TIMESTAMP WHERE id=?');
        foreach($plan['items'] as $id=>$item){
            if($item['state']!=='changed'){continue;}
            $fid=$item['field_id'];$new=$item['new'];
            if(is_array($new)){
                $delete->execute([$id,$fid]);
                foreach($new as $position=>$target){$insert->execute([$id,$fid,$target,$position]);}
            }else{$scalar->execute([$id,$fid,$new]);}
            $touch->execute([$id]);
        }
        $pdo->commit();return $plan;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

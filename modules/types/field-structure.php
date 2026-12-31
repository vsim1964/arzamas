<?php
declare(strict_types=1);

// Settings of a field in exactly one content type. No changes to field kinds or values.
function field_structure_actions(): array
{
    return ['field_required','field_optional','field_position'];
}

function field_structure_missing(PDO $pdo,array $field): int
{
    $where=field_structure_missing_condition($field);
    $id=(int)$field['id'];
    $q=$pdo->prepare('SELECT COUNT(*) FROM cms_material_type_map m WHERE m.type_id=? AND '.$where);
    $q->execute([(int)$field['type_id'],$id]);return (int)$q->fetchColumn();
}

function field_structure_missing_condition(array $field): string
{
    return $field['field_type']==='entity_reference'
        ?'NOT EXISTS (SELECT 1 FROM cms_material_references r WHERE r.source_id=m.material_id AND r.field_id=?)'
        :"NOT EXISTS (SELECT 1 FROM cms_field_values v WHERE v.material_id=m.material_id AND v.field_id=? AND TRIM(v.field_value)<>'')";
}
function field_structure_missing_examples(PDO $pdo,array $field,array $user): array
{
    $q=$pdo->prepare('SELECT a.id,a.title,a.status,a.author_id FROM cms_material_type_map m JOIN cms_materials a ON a.id=m.material_id WHERE m.type_id=? AND '.field_structure_missing_condition($field).' ORDER BY a.id LIMIT 20');
    $q->execute([(int)$field['type_id'],(int)$field['id']]);
    $out=[];
    foreach($q->fetchAll() as $row){
        $type=(int)$field['type_id'];
        if(!material_can_read($user,$row,$type)){continue;}
        $out[]=['id'=>(int)$row['id'],'title'=>$row['title'],'edit'=>material_permission($user,'edit',$row,$type)];
    }
    return $out;
}

function field_structure_plan(PDO $pdo,int $scope,array $ids,string $action,string $position=''): array
{
    if(!in_array($action,field_structure_actions(),true)||!$ids||count($ids)>250||!content_type($scope)){
        throw new InvalidArgumentException('Выберите от 1 до 250 полей существующего типа.');
    }
    if($action==='field_position'&&!isset(field_display_positions()[$position])){
        throw new InvalidArgumentException('Выберите место автоматического отображения.');
    }
    $settings=site_settings();$rows=[];$changed=0;$blocked=0;$snapshot=[];
    foreach($ids as $id){
        $field=content_field($scope,$id);
        if(!$field){throw new InvalidArgumentException('Одно из выбранных полей отсутствует или относится к другому типу.');}
        $oldPosition=field_display_position($settings,$id);
        $oldRequired=(bool)$field['required_flag'];
        $missing=0;$error='';
        if($action==='field_position'){
            $old=field_display_positions()[$oldPosition];$new=field_display_positions()[$position];$change=$oldPosition!==$position;
        }else{
            $required=$action==='field_required';$old=$oldRequired?'Обязательное':'Необязательное';$new=$required?'Обязательное':'Необязательное';
            $change=$oldRequired!==$required;
            if($required&&$change){
                $missing=field_structure_missing($pdo,$field);
                if($missing){$error='Материалов без значения: '.$missing.'. Сначала заполните их.';$blocked++;}
            }
        }
        if($change&&!$error){$changed++;}
        $rows[]=['id'=>$id,'label'=>$field['label'],'old'=>$old,'new'=>$new,'change'=>$change,'error'=>$error];
        $snapshot[]=[$field,$oldPosition,$missing];
    }
    $digest=hash('sha256',serialize([$scope,$ids,$action,$position,$snapshot]));
    return compact('rows','changed','blocked','digest');
}

function field_structure_apply(PDO $pdo,int $scope,array $ids,string $action,string $position,string $digest): int
{
    $pdo->beginTransaction();
    try{
        // Same lock order as editing values, importing fields and deleting vocabulary terms.
        field_structure_lock($pdo);
        $plan=field_structure_plan($pdo,$scope,$ids,$action,$position);
        if($plan['blocked']||!hash_equals($digest,$plan['digest'])){
            throw new InvalidArgumentException('Настройки или заполненность полей изменились. Повторите предварительную проверку.');
        }
        foreach($plan['rows'] as $row){
            if(!$row['change']){continue;}
            if($action==='field_position'){field_display_save($pdo,$row['id'],$position);}
            else{$pdo->prepare('UPDATE cms_content_fields SET required_flag=? WHERE id=? AND type_id=?')->execute([(int)($action==='field_required'),$row['id'],$scope]);if($action==='field_required'){field_editor_save($pdo,(int)$row['id'],true);}}
        }
        $pdo->commit();return $plan['changed'];
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

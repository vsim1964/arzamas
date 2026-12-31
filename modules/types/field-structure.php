<?php
declare(strict_types=1);

// Structural settings, including validated scalar kind changes without rewriting values.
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
    if($action==='field_position'&&!isset(layout_field_position_options()[$position])){
        throw new InvalidArgumentException('Выберите место автоматического отображения.');
    }
    $settings=site_settings();$rows=[];$changed=0;$blocked=0;$snapshot=[];
    foreach($ids as $id){
        $field=content_field($scope,$id);
        if(!$field){throw new InvalidArgumentException('Одно из выбранных полей отсутствует или относится к другому типу.');}
        $oldPosition=layout_field_type_position($settings,$field);
        $oldRequired=(bool)$field['required_flag'];
        $missing=0;$error='';
        if($action==='field_position'){
            $old=layout_field_position_options()[$oldPosition];$new=layout_field_position_options()[$position];$change=$oldPosition!==$position;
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
            if($action==='field_position'){layout_field_type_position_save($pdo,content_field($scope,$row['id']),$position);}
            else{$pdo->prepare('UPDATE cms_content_fields SET required_flag=? WHERE id=? AND type_id=?')->execute([(int)($action==='field_required'),$row['id'],$scope]);if($action==='field_required'){field_editor_save($pdo,(int)$row['id'],true);}}
        }
        $pdo->commit();return $plan['changed'];
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}


// Only scalar formats that use the same storage and have no separate structure.
// Dictionaries, lists, links to materials and images require separate migrations.
function field_structure_kind_choices(string $kind): array
{
    $scalar=['text','textarea','integer','decimal','date','url','boolean'];
    $kinds=field_types();
    return in_array($kind,$scalar,true)?array_intersect_key($kinds,array_flip($scalar)):array_intersect_key($kinds,[$kind=>true]);
}
function field_structure_validate_kind_change(PDO $pdo,string $old,string $new,array $ids): void
{
    if($old===$new){return;}
    if(!isset(field_structure_kind_choices($old)[$new])){throw new InvalidArgumentException('Изменение между этими видами поля требует отдельного преобразования данных.');}
    $invalid=0;$q=$pdo->prepare('SELECT field_value FROM cms_field_values WHERE field_id=?');
    foreach($ids as $id){
        $q->execute([(int)$id]);
        while(($value=$q->fetchColumn())!==false){
            if(!valid_field_value(['field_type'=>$new,'required_flag'=>0],(string)$value)){$invalid++;}
        }
        $q->closeCursor();
    }
    if($invalid){throw new InvalidArgumentException('Новый вид несовместим с сохранёнными значениями: '.$invalid.'. Исправьте значения или выберите другой вид. Ничего не изменено.');}
    if(!$ids){return;}
    $keys=array_map(static fn($id)=>'f_'.(int)$id,$ids);
    $target=['kind'=>$new,'expr'=>'value'];
    foreach(views_list() as $view){
        try{$config=view_decode($view);}catch(Throwable $error){throw new InvalidArgumentException('Сначала исправьте повреждённые настройки массива «'.$view['label'].'».');}
        if(in_array($config['sort']??null,$keys,true)&&!view_sortable($target)){
            throw new InvalidArgumentException('Поле используется для сортировки в массиве «'.$view['label'].'». Сначала измените сортировку.');
        }
        foreach($config['conditions']??[] as $condition){
            if(!in_array($condition['field']??null,$keys,true)){continue;}
            if(!isset(view_operators($new)[$condition['op']??''])||!view_valid_value($target,(string)($condition['value']??''))){
                throw new InvalidArgumentException('Измените условие отбора поля в массиве «'.$view['label'].'».');
            }
        }
    }
}

<?php
declare(strict_types=1);

// Resolve a concrete storage scope. A common-field scope includes disabled
// attachments; a per-type scope never follows a reference to its target.
function field_clear_scope(string $key,int $typeId,int $fieldId): array
{
    $types=array_column(content_types(),'label','id');
    if($key!==''){
        if($typeId||$fieldId||!common_field_key($key)){throw new InvalidArgumentException('Некорректная область очистки.');}
        $entry=common_field_catalog()[$key]??null;
        if(!$entry||$entry['conflict']){throw new InvalidArgumentException('Общее поле отсутствует или имеет несовместимые определения.');}
        $label=$entry['definition']['label'];$fields=array_values($entry['attachments']);
        $back='admin/common-field.php?key='.$key;
    }else{
        $field=$typeId&&$fieldId?content_field($typeId,$fieldId,true):null;
        if(!$field){throw new InvalidArgumentException('Поле этого типа не найдено.');}
        $settings=site_settings();$field['attached']=field_attachment_enabled($settings,$fieldId);
        $label=$field['label'];$fields=[$field];
        $shared=field_shared_key($settings,$fieldId);
        $back=$shared!==''?'admin/common-field.php?key='.$shared:'admin/field-edit.php?type='.$typeId.'&id='.$fieldId;
    }
    usort($fields,static fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);
    return compact('label','fields','types','back');
}

function field_clear_plan(PDO $pdo,string $key,int $typeId,int $fieldId,bool $lock=false): array
{
    $scope=field_clear_scope($key,$typeId,$fieldId);
    $hash=hash_init('sha256');
    hash_update($hash,serialize([$key,$typeId,$fieldId,$scope]));
    $suffix=$lock?' FOR UPDATE':'';
    $scalar=$pdo->prepare('SELECT material_id,field_value FROM cms_field_values WHERE field_id=? ORDER BY material_id'.$suffix);
    $references=$pdo->prepare('SELECT source_id,target_id,position FROM cms_material_references WHERE field_id=? ORDER BY source_id,target_id'.$suffix);
    $items=[];$materials=[];$totalValues=0;$totalReferences=0;$blocked=[];
    foreach($scope['fields'] as $field){
        $fid=(int)$field['id'];$ids=[];$values=0;$links=0;
        $scalar->execute([$fid]);
        while($row=$scalar->fetch(PDO::FETCH_ASSOC)){
            $ids[(int)$row['material_id']]=true;$values++;
            hash_update($hash,serialize(['value',$fid,$row]));
        }
        $scalar->closeCursor();
        $references->execute([$fid]);
        while($row=$references->fetch(PDO::FETCH_ASSOC)){
            $ids[(int)$row['source_id']]=true;$links++;
            hash_update($hash,serialize(['reference',$fid,$row]));
        }
        $references->closeCursor();
        $type=$scope['types'][(int)$field['type_id']]??('№'.$field['type_id']);
        if($ids&&$field['attached']&&$field['required_flag']){$blocked[]=$type;}
        $items[]=['id'=>$fid,'type'=>$type,'attached'=>(bool)$field['attached'],'materials'=>count($ids),'values'=>$values,'references'=>$links];
        $materials+=$ids;$totalValues+=$values;$totalReferences+=$links;
    }
    $token=hash_final($hash);
    return $scope+compact('items','materials','totalValues','totalReferences','blocked','token');
}

function field_clear_apply(PDO $pdo,string $key,int $typeId,int $fieldId,string $expected): array
{
    if(!is_superadmin(current_user())){throw new InvalidArgumentException('Очистка доступна только администратору.');}
    $pdo->beginTransaction();
    try{
        // Serialize with edits, imports, changes of type and common-field settings.
        field_structure_lock($pdo);
        $plan=field_clear_plan($pdo,$key,$typeId,$fieldId,true);
        if(!hash_equals($plan['token'],$expected)){throw new InvalidArgumentException('Значения или настройки изменились. Проверьте новый предварительный просмотр.');}
        if($plan['blocked']){throw new InvalidArgumentException('Сначала снимите обязательность или отключите поле в типах: '.implode(', ',$plan['blocked']).'.');}
        $scalar=$pdo->prepare('DELETE FROM cms_field_values WHERE field_id=?');
        $references=$pdo->prepare('DELETE FROM cms_material_references WHERE field_id=?');
        foreach($plan['items'] as $item){
            $scalar->execute([$item['id']]);$references->execute([$item['id']]);
            if($scalar->rowCount()!==$item['values']||$references->rowCount()!==$item['references']){
                throw new InvalidArgumentException('Набор значений изменился. Очистка отменена.');
            }
        }
        foreach(array_chunk(array_keys($plan['materials']),500) as $ids){
            $pdo->prepare('UPDATE cms_materials SET updated_at=CURRENT_TIMESTAMP WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')')->execute($ids);
        }
        $pdo->commit();return $plan;
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

<?php
declare(strict_types=1);

// Archived definitions are deliberately independent of live field/type IDs.
// Deleting an unused definition must not destroy the historical value.
function type_conversion_snapshot(int $id,int $typeId): array
{
    $values=field_values($id);
    $fields=[];
    foreach(content_fields($typeId) as $field){
        $fid=(int)$field['id'];
        if(!array_key_exists($fid,$values)){continue;}
        $fields[$field['machine_name']]=[
            'label'=>$field['label'],'kind'=>$field['field_type'],'value'=>$values[$fid],
            'reference'=>$field['field_type']==='entity_reference'?reference_settings($fid):null
        ];
    }
    return ['fields'=>$fields,'terms'=>material_terms($id)];
}

function type_conversion_history(int $id): array
{
    $q=database()->prepare('SELECT * FROM cms_material_type_history WHERE material_id=? ORDER BY id DESC');
    $q->execute([$id]);$rows=$q->fetchAll();
    foreach($rows as &$row){$row['snapshot']=json_decode($row['snapshot_json'],true,512,JSON_THROW_ON_ERROR);unset($row['snapshot_json']);}
    unset($row);
    return $rows;
}

function type_conversion_compatible(array $field,array $entry): bool
{
    $kind=$field['field_type'];$old=$entry['kind']??'';
    if($kind===$old){return true;}
    return in_array($kind,['text','textarea'],true)&&in_array($old,['text','textarea'],true)
        ||in_array($kind,['integer','decimal'],true)&&in_array($old,['integer','decimal'],true);
}

function type_conversion_prefill(array $definitions,array $source,array $previous,int $id): array
{
    $result=[];
    foreach($definitions as $field){
        $fid=(int)$field['id'];$key=$field['machine_name'];
        // Current compatible value wins; otherwise restore the most recent snapshot of the target type.
        foreach([$source['fields'][$key]??null,$previous['fields'][$key]??null] as $entry){
            if(!is_array($entry)||!type_conversion_compatible($field,$entry)){continue;}
            $value=$entry['value']??null;
            if($field['field_type']==='entity_reference'){
                $settings=reference_settings($fid);
                if(!$settings||(int)($entry['reference']['target_type_id']??0)!==(int)$settings['target_type_id']){continue;}
                try{$result[$fid]=validate_reference_field($field,$value,$id);break;}
                catch(InvalidArgumentException $e){continue;}
            }
            if(is_string($value)&&valid_field_value($field,$value)){$result[$fid]=$value;break;}
        }
    }
    return $result;
}

function type_conversion_plan(int $id,array $source,array $target): array
{
    $snapshot=type_conversion_snapshot($id,(int)$source['id']);
    $history=type_conversion_history($id);$previous=[];
    foreach($history as $entry){
        if((int)$entry['source_type_id']===(int)$target['id']&&$entry['source_type_name']===$target['machine_name']){
            $previous=$entry['snapshot'];break;
        }
    }
    $definitions=content_fields((int)$target['id']);
    $groups=taxonomy_groups((int)$target['id']);
    $allowed=[];
    foreach($groups as $group){foreach($group['terms'] as $term){$allowed[(int)$term['id']]=(int)$group['id'];}}
    $terms=[];
    foreach(array_merge($snapshot['terms'],$previous['terms']??[]) as $term){
        $tid=(int)$term['id'];
        if(isset($allowed[$tid])&&$allowed[$tid]===(int)$term['vocabulary_id']){$terms[$tid]=$tid;}
    }
    $q=database()->prepare('SELECT COUNT(*) FROM cms_material_references r JOIN cms_reference_fields f ON f.field_id=r.field_id WHERE r.target_id=? AND f.target_type_id<>?');
    $q->execute([$id,(int)$target['id']]);
    $blocked=(int)$q->fetchColumn();
    $values=type_conversion_prefill($definitions,$snapshot,$previous,$id);
    $token=hash('sha256',json_encode([$source,$target,$snapshot,$previous,$definitions,$groups,$values,$blocked],JSON_THROW_ON_ERROR));
    return ['snapshot'=>$snapshot,'history'=>$history,'definitions'=>$definitions,'groups'=>$groups,'values'=>$values,'terms'=>array_values($terms),'blocked'=>$blocked,'token'=>$token];
}

function change_material_type(int $id,int $sourceId,int $targetId,string $token,mixed $rawFields,mixed $rawTerms): void
{
    if(!is_superadmin(current_user())){throw new InvalidArgumentException('Смена типа доступна администратору.');}
    if(!$id||!$sourceId||!$targetId||$sourceId===$targetId){throw new InvalidArgumentException('Выберите другой тип материала.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        $ids=[$sourceId,$targetId];sort($ids);
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');
        foreach($ids as $typeId){$q->execute([$typeId]);if(!$q->fetchColumn()){throw new InvalidArgumentException('Тип материала удалён.');}$q->closeCursor();}
        $q=$pdo->prepare('SELECT type_id FROM cms_material_type_map WHERE material_id=? FOR UPDATE');$q->execute([$id]);
        if((int)$q->fetchColumn()!==$sourceId){throw new InvalidArgumentException('Тип материала уже изменился. Откройте редактор заново.');}
        $q=$pdo->prepare('SELECT id FROM cms_materials WHERE id=? FOR UPDATE');$q->execute([$id]);
        if(!$q->fetchColumn()){throw new InvalidArgumentException('Материал удалён.');}
        $source=content_type($sourceId);$target=content_type($targetId);
        $plan=type_conversion_plan($id,$source,$target);
        if(!hash_equals($plan['token'],$token)){throw new InvalidArgumentException('Поля или классификация изменились. Проверьте обновлённую форму и повторите сохранение.');}
        if($plan['blocked']){throw new InvalidArgumentException('На материал ссылаются поля, требующие его прежний тип. Сначала измените эти связи.');}
        [$values,$errors]=submitted_fields($plan['definitions'],$rawFields,$id);
        if($errors){throw new InvalidArgumentException(implode(' ',$errors));}
        $terms=validated_term_ids($plan['groups'],$rawTerms);
        $q=$pdo->prepare('INSERT INTO cms_material_type_history(material_id,source_type_id,source_type_name,target_type_name,source_type_label,snapshot_json) VALUES(?,?,?,?,?,?)');
        $q->execute([$id,$sourceId,$source['machine_name'],$target['machine_name'],$source['label'],json_encode($plan['snapshot'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
        $pdo->prepare('UPDATE cms_material_type_map SET type_id=? WHERE material_id=?')->execute([$targetId,$id]);
        $pdo->prepare('DELETE FROM cms_field_values WHERE material_id=?')->execute([$id]);
        $q=$pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)');
        foreach($values as $fid=>$value){if(is_string($value)&&$value!==''){$q->execute([$id,$fid,$value]);}}
        save_material_references($pdo,$id,$plan['definitions'],$values);
        save_material_terms($pdo,$id,$targetId,$terms);
        // No write to cms_materials, aliases, images, rich HTML, keys or counters.
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function render_type_conversion_snapshot(array $snapshot): void
{
    if(empty($snapshot['fields'])&&empty($snapshot['terms'])){echo '<p>Нет заполненных дополнительных полей и терминов.</p>';return;}
    echo '<dl class="custom-values">';
    foreach($snapshot['fields']??[] as $key=>$entry){
        $value=$entry['value'];
        $display=is_array($value)?implode(', ',array_map(fn($id)=>'№'.$id,$value)):$value;
        echo '<dt>'.e($entry['label']).' ('.e($key).')</dt><dd class="article-body">'.e($display).'</dd>';
    }
    foreach($snapshot['terms']??[] as $term){echo '<dt>'.e($term['vocabulary_label']).'</dt><dd>'.e($term['label']).'</dd>';}
    echo '</dl>';
}

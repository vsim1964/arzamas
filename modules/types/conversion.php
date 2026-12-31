<?php
declare(strict_types=1);

// Archived definitions are deliberately independent of live field/type IDs.
// Deleting an unused definition must not destroy the historical value.
function type_conversion_snapshot(int $id,int $typeId): array
{
    $values=field_values($id);
    $fields=[];
    foreach(content_fields($typeId,true) as $field){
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

function type_conversion_prefill(array $definitions,array $source,array $previous,int $id,array $futureTypes=[]): array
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
                if(!$settings||!is_array($value)){continue;}
                // Keep only references permitted by the destination field and final types.
                $optional=$field;$optional['required_flag']=0;$kept=[];
                foreach($value as $linked){
                    try{$part=validate_reference_field($optional,[$linked],$id,$futureTypes);$kept=array_merge($kept,$part);}
                    catch(InvalidArgumentException $e){}
                }
                if(!$kept){continue;}
                try{$result[$fid]=validate_reference_field($field,$kept,$id,$futureTypes);break;}
                catch(InvalidArgumentException $e){continue;}
            }
            if(is_string($value)&&valid_field_value($field,$value)){$result[$fid]=$value;break;}
        }
    }
    return $result;
}

function type_conversion_plan(int $id,array $source,array $target,array $futureTypes=[]): array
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
    $incoming=type_conversion_incoming($id,(int)$target['id'],$futureTypes);
    $values=type_conversion_prefill($definitions,$snapshot,$previous,$id,$futureTypes);
    $settings=[];
    foreach($definitions as $field){
        if($field['field_type']==='entity_reference'){$settings[(int)$field['id']]=reference_settings((int)$field['id']);}
    }
    $blocked=count(array_filter($incoming,fn($r)=>!$r['compatible']));
    $token=hash('sha256',json_encode([$id,$source,$target,$snapshot,$previous,$definitions,$groups,$values,$incoming,$settings],JSON_THROW_ON_ERROR));
    return ['snapshot'=>$snapshot,'history'=>$history,'definitions'=>$definitions,'groups'=>$groups,'values'=>$values,'terms'=>array_values($terms),'incoming'=>$incoming,'blocked'=>$blocked,'token'=>$token];
}

// Incoming links from other selected materials are handled by their own destination fields.
function type_conversion_incoming(int $id,int $targetId,array $futureTypes=[]): array
{
    $q=database()->prepare('SELECT r.source_id,r.field_id,r.target_id,r.position,m.title,f.label AS field_label,f.required_flag,t.id AS expected_type,t.label AS expected_label FROM cms_material_references r JOIN cms_materials m ON m.id=r.source_id JOIN cms_content_fields f ON f.id=r.field_id JOIN cms_reference_fields rf ON rf.field_id=r.field_id JOIN cms_content_types t ON t.id=rf.target_type_id WHERE r.target_id=? ORDER BY r.source_id,r.field_id,r.target_id');
    $q->execute([$id]);$rows=[];
    foreach($q->fetchAll() as $row){
        if(isset($futureTypes[(int)$row['source_id']])){continue;}
        $row['compatible']=(int)$row['expected_type']===$targetId;
        // Include the complete field value in the preview token, including other links.
        $row['field_targets']=material_reference_values((int)$row['source_id'])[(int)$row['field_id']]??[];
        $rows[]=$row;
    }
    return $rows;
}

function type_conversion_batch_plan(array $ids,int $targetId): array
{
    if(!is_superadmin(current_user())){throw new InvalidArgumentException('Смена типа доступна администратору.');}
    if(!$ids||count($ids)>250||!($target=content_type($targetId))){throw new InvalidArgumentException('Выберите новый тип и от 1 до 250 материалов.');}
    $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
    $items=[];$future=[];$skipped=[];
    foreach($ids as $id){
        $row=material_find($id);$source=content_type_for_material($id);
        if(!$row||!$source){throw new InvalidArgumentException('Материал №'.$id.' не найден.');}
        if((int)$source['id']===$targetId){$skipped[$id]=$row['title'];continue;}
        $items[$id]=['title'=>$row['title'],'source'=>$source];
        $future[$id]=$targetId;
    }
    $incoming=[];$errors=[];
    foreach($items as $id=>&$item){
        $plan=type_conversion_plan($id,$item['source'],$target,$future);
        [, $issues]=submitted_fields($plan['definitions'],$plan['values'],$id,$future);
        try{validated_term_ids($plan['groups'],$plan['terms']);}catch(InvalidArgumentException $e){$issues[]=$e->getMessage();}
        foreach($issues as $issue){$errors[]=$item['title'].': '.$issue;}
        $item['plan']=$plan;
        $incoming=array_merge($incoming,$plan['incoming']);
    }
    unset($item);
    $tokens=array_map(fn($i)=>[$i['title'],$i['plan']['token']],$items);
    $token=hash('sha256',json_encode([$ids,$target,$tokens,$skipped],JSON_THROW_ON_ERROR));
    return compact('items','target','incoming','errors','token','skipped','future');
}

// All material writers lock their source type. Lock all types first, so an incoming
// reference cannot be inserted between the final check and the type change.
function type_conversion_lock(PDO $pdo,array $ids): void
{
    $pdo->query('SELECT id FROM cms_content_types ORDER BY id FOR UPDATE')->fetchAll();
    $pdo->query('SELECT id FROM cms_content_fields ORDER BY id FOR UPDATE')->fetchAll();
    $pdo->query('SELECT field_id FROM cms_reference_fields ORDER BY field_id FOR UPDATE')->fetchAll();
    $q=$pdo->prepare('SELECT id FROM cms_materials WHERE id=? FOR UPDATE');
    sort($ids,SORT_NUMERIC);
    foreach($ids as $id){$q->execute([$id]);$q->fetchColumn();$q->closeCursor();}
}

function type_conversion_remove_conflicts(PDO $pdo,array $incoming,bool $confirmed): array
{
    $removed=[];$kept=[];
    foreach($incoming as $row){
        if($row['compatible']){$kept[]=$row;continue;}
        if(!$confirmed){throw new InvalidArgumentException('Подтвердите удаление перечисленных несовместимых связей.');}
        $removed[]=$row;
    }
    $q=$pdo->prepare('DELETE FROM cms_material_references WHERE source_id=? AND field_id=? AND target_id=?');
    foreach($removed as $row){
        $q->execute([$row['source_id'],$row['field_id'],$row['target_id']]);
        if($q->rowCount()!==1){throw new InvalidArgumentException('Связи изменились. Повторите проверку.');}
    }
    return ['removed'=>$removed,'kept'=>$kept];
}

function type_conversion_write(PDO $pdo,int $id,array $source,array $target,array $plan,array $values,array $terms): void
{
    $q=$pdo->prepare('INSERT INTO cms_material_type_history(material_id,source_type_id,source_type_name,target_type_name,source_type_label,snapshot_json) VALUES(?,?,?,?,?,?)');
    $q->execute([$id,$source['id'],$source['machine_name'],$target['machine_name'],$source['label'],json_encode($plan['snapshot'],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);
    $pdo->prepare('DELETE FROM cms_field_values WHERE material_id=?')->execute([$id]);
    $q=$pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)');
    foreach($values as $fid=>$value){if(is_string($value)&&$value!==''){$q->execute([$id,$fid,$value]);}}
    $pdo->prepare('DELETE FROM cms_material_references WHERE source_id=?')->execute([$id]);
    save_material_references($pdo,$id,$plan['definitions'],$values);
    save_material_terms($pdo,$id,(int)$target['id'],$terms);
}

function change_material_type(int $id,int $sourceId,int $targetId,string $token,mixed $rawFields,mixed $rawTerms,bool $confirmed=false): array
{
    if(!is_superadmin(current_user())){throw new InvalidArgumentException('Смена типа доступна администратору.');}
    if(!$id||!$sourceId||!$targetId||$sourceId===$targetId){throw new InvalidArgumentException('Выберите другой тип материала.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        type_conversion_lock($pdo,[$id]);
        $source=content_type_for_material($id);$target=content_type($targetId);
        if(!$source||!$target||(int)$source['id']!==$sourceId){throw new InvalidArgumentException('Тип материала изменился или удалён. Повторите выбор.');}
        $plan=type_conversion_plan($id,$source,$target);
        if(!hash_equals($plan['token'],$token)){throw new InvalidArgumentException('Поля, связи или классификация изменились. Повторите предварительную проверку.');}
        [$values,$errors]=submitted_fields($plan['definitions'],$rawFields,$id);
        if($errors){throw new InvalidArgumentException(implode(' ',$errors));}
        $terms=validated_term_ids($plan['groups'],$rawTerms);
        $report=type_conversion_remove_conflicts($pdo,$plan['incoming'],$confirmed);
        $pdo->prepare('UPDATE cms_material_type_map SET type_id=? WHERE material_id=?')->execute([$targetId,$id]);
        type_conversion_write($pdo,$id,$source,$target,$plan,$values,$terms);
        $pdo->commit();return $report;
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

// Compare old reference values with the actual new field of the same machine name.
function type_conversion_outgoing(array $items): array
{
    $rows=[];
    foreach($items as $id=>$item){
        $plan=$item['plan'];$byName=[];
        foreach($plan['definitions'] as $field){
            if($field['field_type']==='entity_reference'){$byName[$field['machine_name']]=$plan['values'][(int)$field['id']]??[];}
        }
        foreach($plan['snapshot']['fields'] as $name=>$entry){
            if($entry['kind']!=='entity_reference'||!is_array($entry['value'])){continue;}
            foreach($entry['value'] as $linked){
                $rows[]=['source_id'=>$id,'title'=>$item['title'],'field_label'=>$entry['label'],'target_id'=>$linked,
                    'compatible'=>in_array((int)$linked,$byName[$name]??[],true)];
            }
        }
    }
    return $rows;
}

function render_type_conversion_outgoing(array $rows,bool $report=false): void
{
    if(!$rows){return;}
    echo '<div class="table-wrap"><table><thead><tr><th>Материал</th><th>Прежнее поле</th><th>Связанный материал</th><th>Результат</th></tr></thead><tbody>';
    foreach($rows as $row){
        echo '<tr><td>'.e($row['title']).'</td><td>'.e($row['field_label']).'</td><td><a href="'.e(url('admin/material-edit.php?id='.(int)$row['target_id'])).'">№'.(int)$row['target_id'].'</a></td><td>'.($row['compatible']?($report?'Перенесена':'Перенесётся'):($report?'В архиве':'Останется только в архиве')).'</td></tr>';
    }
    echo '</tbody></table></div>';
}

function change_material_types(array $ids,int $targetId,string $token,bool $confirmed): array
{
    if(!is_superadmin(current_user())){throw new InvalidArgumentException('Смена типа доступна администратору.');}
    if(!$ids||count($ids)>250){throw new InvalidArgumentException('Выберите от 1 до 250 материалов.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        type_conversion_lock($pdo,$ids);
        $batch=type_conversion_batch_plan($ids,$targetId);
        if(!hash_equals($batch['token'],$token)){throw new InvalidArgumentException('Материалы или связи изменились. Повторите предварительную проверку.');}
        if($batch['errors']){throw new InvalidArgumentException(implode(' ',$batch['errors']));}
        $report=type_conversion_remove_conflicts($pdo,$batch['incoming'],$confirmed);
        // Change every type before writing projected references (including cycles).
        $q=$pdo->prepare('UPDATE cms_material_type_map SET type_id=? WHERE material_id=?');
        foreach($batch['items'] as $id=>$item){$q->execute([$targetId,$id]);}
        foreach($batch['items'] as $id=>$item){
            $plan=$item['plan'];
            type_conversion_write($pdo,$id,$item['source'],$batch['target'],$plan,$plan['values'],$plan['terms']);
        }
        $pdo->commit();
        return $report+['outgoing'=>type_conversion_outgoing($batch['items']),'converted'=>array_map(fn($item)=>$item['title'],$batch['items']),'skipped'=>$batch['skipped']];
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function render_type_conversion_incoming(array $rows,bool $report=false): void
{
    if(!$rows){echo '<p>Входящих связей от других материалов нет.</p>';return;}
    echo '<div class="table-wrap"><table><thead><tr><th>Материал-источник</th><th>Поле</th><th>Связь с материалом</th><th>Допустимый тип</th><th>Результат</th></tr></thead><tbody>';
    foreach($rows as $row){
        echo '<tr><td><a href="'.e(url('admin/material-edit.php?id='.(int)$row['source_id'])).'">'.e($row['title']).'</a></td><td>'.e($row['field_label']).($row['required_flag']?' (обязательное)':'').'</td><td>№'.(int)$row['target_id'].'</td><td>'.e($row['expected_label']).'</td><td>'.($row['compatible']?($report?'Сохранена':'Сохранится'):($report?'Удалена':'Будет удалена после подтверждения')).'</td></tr>';
    }
    echo '</tbody></table></div>';
    if(array_filter($rows,fn($r)=>!$r['compatible']&&$r['required_flag'])){
        echo '<p class="notice">Среди несовместимых связей есть обязательные поля. Если поле останется пустым, его потребуется заполнить при следующем сохранении или публикации материала. Статус и текст материала не изменятся.</p>';
    }
}

function render_type_conversion_confirm(array $incoming): void
{
    if(array_filter($incoming,fn($r)=>!$r['compatible'])){
        echo '<label class="checkbox-label"><input type="checkbox" name="confirm_remove" value="1" required> Подтверждаю удаление всех перечисленных несовместимых входящих связей. Сами материалы не удаляются.</label>';
    }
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

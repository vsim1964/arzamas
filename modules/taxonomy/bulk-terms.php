<?php
declare(strict_types=1);

const BULK_TERM_LIMIT=250;

function bulk_term_actions(): array
{
    return ['term_add'=>'Добавить рубрику','term_remove'=>'Удалить рубрику','term_replace'=>'Заменить рубрику'];
}

// A vocabulary must be attached to every selected material type, and the
// current user must have the same edit permission as in the material editor.
function bulk_term_selection(array $ids,array $user): array
{
    if(!$ids||count($ids)>BULK_TERM_LIMIT){throw new InvalidArgumentException('Выберите от 1 до '.BULK_TERM_LIMIT.' материалов.');}
    $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
    $q=database()->prepare('SELECT m.id,m.title,m.status,m.author_id,m.updated_at,mm.type_id,t.label AS type_label FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id WHERE m.id=?');
    $rows=[];$types=[];
    foreach($ids as $id){
        $q->execute([$id]);$row=$q->fetch();$q->closeCursor();
        if(!$row||!material_permission($user,'edit',$row,(int)$row['type_id'])){
            throw new InvalidArgumentException('Материал №'.$id.' недоступен для редактирования. Вся группа оставлена без изменений.');
        }
        $rows[(int)$id]=$row;$types[(int)$row['type_id']]=true;
    }
    $common=null;
    foreach(array_keys($types) as $typeId){
        $choices=array_column(type_vocabularies($typeId),null,'id');
        $common=$common===null?$choices:array_intersect_key($common,$choices);
    }
    return ['ids'=>$ids,'rows'=>$rows,'vocabularies'=>$common??[]];
}

function bulk_term_plan(array $ids,string $action,int $vocabId,int $termId,int $replacementId,array $user): array
{
    if(!isset(bulk_term_actions()[$action])){throw new InvalidArgumentException('Неизвестная операция с рубриками.');}
    $selection=bulk_term_selection($ids,$user);
    $vocab=$selection['vocabularies'][$vocabId]??null;
    if(!$vocab){throw new InvalidArgumentException('Словарь не подключён ко всем выбранным типам материалов.');}
    $terms=array_column(taxonomy_tree(vocabulary_terms($vocabId)),null,'id');
    if(!isset($terms[$termId])){throw new InvalidArgumentException('Выберите термин указанного словаря.');}
    if($action==='term_replace'){
        if($termId===$replacementId||!isset($terms[$replacementId])){throw new InvalidArgumentException('Выберите другой термин того же словаря.');}
    }elseif($replacementId!==0){throw new InvalidArgumentException('Лишний термин замены.');}
    $items=[];$changed=0;$unchanged=0;$digest=[];$groupsByType=[];
    foreach($selection['rows'] as $id=>$row){
        $all=material_term_ids($id);
        $before=array_values(array_filter($all,fn($tid)=>isset($terms[$tid])));
        $after=$before;
        // Only the explicitly selected term is removed. Replacement never
        // inserts a new term unless the old term was actually present.
        if($action==='term_add'){
            if(!in_array($termId,$before,true)){$after[]=$termId;}
        }elseif(in_array($termId,$before,true)){
            $after=array_values(array_diff($before,[$termId]));
            if($action==='term_replace'&&!in_array($replacementId,$after,true)){$after[]=$replacementId;}
        }
        sort($after,SORT_NUMERIC);
        $remove=array_values(array_diff($before,$after));
        $add=array_values(array_diff($after,$before));
        $state=$remove||$add?'changed':'unchanged';
        $typeId=(int)$row['type_id'];
        $groups=$groupsByType[$typeId]??=taxonomy_groups($typeId);
        if($state==='changed'){
            try{validated_term_ids($groups,taxonomy_attached_term_ids($groups,array_merge(array_diff($all,$remove),$add)));}
            catch(InvalidArgumentException $e){throw new InvalidArgumentException('Материал «'.$row['title'].'»: '.$e->getMessage(),0,$e);}
        }
        if($state==='changed'){$changed++;}else{$unchanged++;}
        $items[$id]=['id'=>$id,'title'=>$row['title'],'type_label'=>$row['type_label'],'before'=>$before,'after'=>$after,'remove'=>$remove,'add'=>$add,'state'=>$state];
        $digest[]=[$row,$all,$remove,$add];
    }
    $token=hash('sha256',serialize([$selection['ids'],$action,$vocab,$terms,$termId,$replacementId,$digest,$groupsByType]));
    return compact('vocab','terms','items','changed','unchanged','token');
}

function bulk_term_apply(array $ids,string $action,int $vocabId,int $termId,int $replacementId,string $expected,int $userId): array
{
    $pdo=database();$pdo->beginTransaction();
    try{
        // Match the type-first locking protocol used by material editing,
        // type conversion, vocabulary attachment and taxonomy deletion.
        field_structure_lock($pdo);
        $q=$pdo->prepare('SELECT id FROM cms_vocabularies WHERE id=? FOR UPDATE');
        $q->execute([$vocabId]);
        if(!$q->fetchColumn()){throw new InvalidArgumentException('Словарь удалён. Повторите проверку.');}
        $q->closeCursor();
        $q=$pdo->prepare('SELECT id FROM cms_materials WHERE id=? FOR UPDATE');
        sort($ids,SORT_NUMERIC);
        foreach($ids as $id){$q->execute([$id]);$q->fetchColumn();$q->closeCursor();}
        $user=current_user();
        if(!$user||(int)$user['id']!==$userId){throw new InvalidArgumentException('Сеанс изменился. Повторите предварительную проверку.');}
        $plan=bulk_term_plan($ids,$action,$vocabId,$termId,$replacementId,$user);
        if(!hash_equals($expected,$plan['token'])){throw new InvalidArgumentException('Материалы, рубрики или словарь изменились. Повторите предварительную проверку.');}
        $delete=$pdo->prepare('DELETE FROM cms_material_terms WHERE material_id=? AND term_id=?');
        $insert=$pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?)');
        $touch=$pdo->prepare('UPDATE cms_materials SET updated_at=CURRENT_TIMESTAMP WHERE id=?');
        foreach($plan['items'] as $id=>$item){
            if($item['state']!=='changed'){continue;}
            foreach($item['remove'] as $tid){
                $delete->execute([$id,$tid]);
                if($delete->rowCount()!==1){throw new InvalidArgumentException('Рубрики изменились. Повторите проверку.');}
            }
            foreach($item['add'] as $tid){$insert->execute([$id,$tid]);}
            $touch->execute([$id]);
        }
        $pdo->commit();return $plan;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

function bulk_term_labels(array $terms,array $ids): string
{
    return $ids?implode(', ',array_map(fn($id)=>$terms[$id]['label']??('№'.$id),$ids)):'—';
}

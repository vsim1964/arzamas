<?php
declare(strict_types=1);

// These settings affect only the normal material editor, not the public classification.
function taxonomy_binding_hidden(array $settings,int $typeId,int $vocabId): bool
{
    return ($settings['type_taxonomy_hidden_'.$typeId.'_'.$vocabId]??'0')==='1';
}

function taxonomy_binding_set_hidden(PDO $pdo,int $typeId,int $vocabId,bool $hidden): void
{
    $key='type_taxonomy_hidden_'.$typeId.'_'.$vocabId;
    $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);
    if($hidden){$pdo->prepare('INSERT INTO cms_settings(name,value) VALUES(?,?)')->execute([$key,'1']);}
}

function taxonomy_binding_settings(PDO $pdo): array
{
    return $pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'type_taxonomy_hidden_%' ORDER BY name")->fetchAll(PDO::FETCH_KEY_PAIR);
}

function taxonomy_binding_actions(): array
{
    return ['attach'=>'Подключить','hide'=>'Скрыть в редакторе','show'=>'Показывать в редакторе',
        'detach_keep'=>'Отключить с сохранением связей','detach_clear'=>'Отключить с удалением связей'];
}

function taxonomy_binding_ids(mixed $raw): array
{
    if(!is_array($raw)||!$raw||count($raw)>5000){throw new InvalidArgumentException('Выберите от 1 до 5000 словарей.');}
    $ids=[];
    foreach($raw as $value){$id=material_id($value);if(!$id){throw new InvalidArgumentException('Некорректный словарь.');}$ids[$id]=$id;}
    sort($ids,SORT_NUMERIC);return $ids;
}

// Preview and write use the same plan. Hash all selected assignments, not only counts.
function taxonomy_binding_plan(PDO $pdo,int $typeId,array $rawIds,string $action): array
{
    if(!isset(taxonomy_binding_actions()[$action])||!content_type($typeId)){throw new InvalidArgumentException('Тип или действие не найдены.');}
    $ids=taxonomy_binding_ids($rawIds);
    $all=array_column(vocabularies(),null,'id');
    $attached=array_fill_keys(array_map('intval',array_column(type_vocabularies($typeId),'id')),true);
    $rules=taxonomy_dependency_rules($pdo);ksort($rules,SORT_NUMERIC);
    $settings=taxonomy_binding_settings($pdo);
    $final=$attached;
    foreach($ids as $id){
        if(!isset($all[$id])){throw new InvalidArgumentException('Словарь удалён.');}
        if(in_array($action,['hide','show'],true)&&!isset($attached[$id])){throw new InvalidArgumentException('Сначала подключите словарь «'.$all[$id]['label'].'».');}
        if($action==='attach'){$final[$id]=true;}
        if(in_array($action,['detach_keep','detach_clear'],true)){unset($final[$id]);}
    }
    // A controller may be removed together with all its attached dependents.
    if(in_array($action,['detach_keep','detach_clear'],true)){
        foreach($rules as $dependent=>$rule){
            if(isset($final[$dependent])&&in_array($rule['controller'],$ids,true)){
                throw new InvalidArgumentException('Выберите также зависимый словарь «'.($all[$dependent]['label']??$dependent).'» для отключения.');
            }
        }
    }
    $digest=hash_init('sha256');hash_update($digest,serialize([$typeId,$ids,$action,$attached,$rules,$settings]));
    $q=$pdo->prepare('SELECT mt.material_id,mt.term_id FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id JOIN cms_material_type_map m ON m.material_id=mt.material_id WHERE m.type_id=? AND t.vocabulary_id=? ORDER BY mt.material_id,mt.term_id');
    $items=[];
    foreach($ids as $id){
        $q->execute([$typeId,$id]);$count=0;$materials=0;$last=null;
        while($row=$q->fetch(PDO::FETCH_NUM)){
            $mid=(int)$row[0];$tid=(int)$row[1];
            if($last!==$mid){$materials++;$last=$mid;}
            $count++;hash_update($digest,"$id:$mid:$tid;");
        }
        $q->closeCursor();
        $items[$id]=['label'=>$all[$id]['label'],'materials'=>$materials,'links'=>$count,'attached'=>isset($attached[$id])];
        hash_update($digest,serialize($items[$id]));
    }
    return ['ids'=>$ids,'items'=>$items,'token'=>hash_final($digest)];
}

function taxonomy_binding_apply(int $typeId,array $ids,string $action,?string $expected=null,bool $confirmed=false): array
{
    if($action==='detach_clear'&&(!$confirmed||$expected===null)){throw new InvalidArgumentException('Подтвердите удаление назначенных терминов после предварительной проверки.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        // Match the existing type-first locking order. Rule writes and other term operations serialize here.
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$q->execute([$typeId]);
        if(!$q->fetchColumn()){throw new InvalidArgumentException('Тип материала удалён.');}
        $q->closeCursor();
        $ids=taxonomy_binding_ids($ids);
        $q=$pdo->prepare('SELECT id FROM cms_vocabularies WHERE id=? FOR UPDATE');
        foreach($ids as $id){$q->execute([$id]);if(!$q->fetchColumn()){throw new InvalidArgumentException('Словарь удалён.');}$q->closeCursor();}
        $plan=taxonomy_binding_plan($pdo,$typeId,$ids,$action);
        if($expected!==null&&!hash_equals($expected,$plan['token'])){throw new InvalidArgumentException('Словари или назначения изменились. Повторите предварительную проверку.');}
        foreach($plan['ids'] as $id){
            if($action==='attach'){
                if(!$plan['items'][$id]['attached']){
                    $pdo->prepare('INSERT INTO cms_type_vocabularies(type_id,vocabulary_id) VALUES(?,?)')->execute([$typeId,$id]);
                    taxonomy_binding_set_hidden($pdo,$typeId,$id,false);
                }
            }elseif($action==='hide'||$action==='show'){
                taxonomy_binding_set_hidden($pdo,$typeId,$id,$action==='hide');
            }else{
                if($action==='detach_clear'){
                    $q=$pdo->prepare('DELETE FROM cms_material_terms WHERE material_id IN (SELECT material_id FROM cms_material_type_map WHERE type_id=?) AND term_id IN (SELECT id FROM cms_terms WHERE vocabulary_id=?)');
                    $q->execute([$typeId,$id]);
                    if($q->rowCount()!==$plan['items'][$id]['links']){throw new InvalidArgumentException('Назначения изменились. Повторите проверку.');}
                }
                $pdo->prepare('DELETE FROM cms_type_vocabularies WHERE type_id=? AND vocabulary_id=?')->execute([$typeId,$id]);
                taxonomy_binding_set_hidden($pdo,$typeId,$id,false);
            }
        }
        $pdo->commit();return $plan;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

// Hidden controllers automatically hide their dependents for this editor only.
function taxonomy_editor_groups(array $groups,array $settings,int $typeId,?array $local=null, array $rules=[]): array
{
    $groups=array_values(array_filter($groups,static function($g)use($settings,$typeId){
        return !taxonomy_binding_hidden($settings,$typeId,(int)$g['id'])&&
            !taxonomy_binding_hidden($settings,$typeId,(int)($g['dependency']['controller']??0));
    }));
    $local??=[];
    foreach($groups as &$g){$config=free_tag_config($local,(int)$g['id']);if($config['enabled']&&free_tag_eligible((int)$g['id'],$g['terms'],$rules)){$g['free_tags']=$config;}}unset($g);
    return $groups;
}

function taxonomy_editor_revision(array $groups): string
{
    foreach($groups as &$g){if(isset($g['free_tags'])){unset($g['terms']);}}unset($g);
    return hash('sha256',serialize($groups));
}

function taxonomy_group_term_ids(array $groups): array
{
    $ids=[];foreach($groups as $g){foreach($g['terms'] as $term){$ids[]=(int)$term['id'];}}
    return $ids;
}

// Stored terms of detached vocabularies remain public but are outside editable scope.
function taxonomy_attached_term_ids(array $groups,array $ids): array
{
    return array_values(array_intersect($ids,taxonomy_group_term_ids($groups)));
}

function taxonomy_editor_selection(array $all,array $visible,array $old,array $submitted): array
{
    $new=validated_term_ids($visible,$submitted,false);
    $result=array_values(array_unique(array_merge(array_diff($old,taxonomy_group_term_ids($visible)),$new)));
    $active=taxonomy_attached_term_ids($all,$result);
    $visibleIds=array_map('intval',array_column($visible,'id'));
    foreach($all as $group){
        if(taxonomy_dependency_active($group,$all,$active)){continue;}
        $terms=taxonomy_group_term_ids([$group]);
        if(!array_intersect($active,$terms)){continue;}
        // An unchanged conflict in an invisible legacy vocabulary is not made worse by editing text.
        if(!in_array((int)$group['id'],$visibleIds,true)){
            $relevant=array_merge($terms,$group['dependency']['terms']??[]);
            $before=array_intersect($old,$relevant);$after=array_intersect($result,$relevant);
            if(!array_diff($before,$after)&&!array_diff($after,$before)){continue;}
        }
        throw new InvalidArgumentException('Словарь «'.$group['label'].'» недоступен. Проверьте управляющий термин; при необходимости покажите скрытый словарь и исправьте рубрики.');
    }
    return $result;
}

function taxonomy_replace_editor_terms(PDO $pdo,int $id,array $old,array $new): void
{
    $delete=$pdo->prepare('DELETE FROM cms_material_terms WHERE material_id=? AND term_id=?');
    foreach(array_diff($old,$new) as $tid){$delete->execute([$id,$tid]);}
    $insert=$pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?)');
    foreach(array_diff($new,$old) as $tid){$insert->execute([$id,$tid]);}
}

function taxonomy_binding_usage(PDO $pdo,int $typeId): array
{
    $q=$pdo->prepare('SELECT t.vocabulary_id,COUNT(*) AS links,COUNT(DISTINCT mt.material_id) AS materials FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id JOIN cms_material_type_map m ON m.material_id=mt.material_id WHERE m.type_id=? GROUP BY t.vocabulary_id');
    $q->execute([$typeId]);return array_column($q->fetchAll(),null,'vocabulary_id');
}

function taxonomy_binding_delete_vocabulary_settings(PDO $pdo,int $vocabId): void
{
    $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['free_tags_'.$vocabId]);
    foreach($pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'free_tag_pending_%'")->fetchAll() as $row){
        $pending=json_decode($row['value'],true);
        if(!isset($pending[$vocabId])||!preg_match('/\Afree_tag_pending_([1-9][0-9]*)\z/D',$row['name'],$m)){continue;}
        unset($pending[$vocabId]);free_tag_store_pending($pdo,(int)$m[1],$pending);
    }
    foreach(taxonomy_binding_settings($pdo) as $key=>$value){
        if(preg_match('/\Atype_taxonomy_hidden_[1-9][0-9]*_'. $vocabId .'\z/D',$key)){
            $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);
        }
    }
}

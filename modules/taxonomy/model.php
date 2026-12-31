<?php
declare(strict_types=1);
require_once __DIR__.'/dependencies.php';

function vocabularies(): array
{
    return database()->query('SELECT * FROM cms_vocabularies ORDER BY label,id')->fetchAll();
}

function vocabulary(int $id): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_vocabularies WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch()?:null;
}

function vocabulary_terms(int $id): array
{
    $stmt=database()->prepare('SELECT * FROM cms_terms WHERE vocabulary_id=? ORDER BY weight,label,id');
    $stmt->execute([$id]);
    return $stmt->fetchAll();
}

function taxonomy_term(int $id): ?array
{
    $stmt=database()->prepare('SELECT t.*,v.label AS vocabulary_label FROM cms_terms t JOIN cms_vocabularies v ON v.id=t.vocabulary_id WHERE t.id=?');
    $stmt->execute([$id]);
    return $stmt->fetch()?:null;
}

// Parent identifiers are local to the vocabulary. A visited set also handles
// an accidentally corrupted hierarchy without unbounded recursion.
function taxonomy_tree(array $terms): array
{
    $children=[];
    foreach($terms as $term){$children[(int)($term['parent_id']??0)][]=$term;}
    $out=[];$seen=[];$stack=[];
    foreach(array_reverse($children[0]??[]) as $term){$stack[]=[$term,0];}
    while($stack){
        [$term,$depth]=array_pop($stack);$id=(int)$term['id'];
        if(isset($seen[$id])){continue;}
        $seen[$id]=true;$term['depth']=$depth;$out[]=$term;
        foreach(array_reverse($children[$id]??[]) as $child){$stack[]=[$child,$depth+1];}
    }
    return $out;
}

function valid_term_parent(array $terms,int $id,int $parent): bool
{
    if(!$parent){return true;}
    $parents=[];
    foreach($terms as $term){$parents[(int)$term['id']]=(int)($term['parent_id']??0);}
    $seen=[];
    while($parent){
        if($parent===$id||isset($seen[$parent])||!array_key_exists($parent,$parents)){return false;}
        $seen[$parent]=true;$parent=$parents[$parent];
    }
    return true;
}

function taxonomy_save_term(int $vocabId,int $id,array $data): int
{
    if(!valid_label($data['label'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){throw new InvalidArgumentException('Проверьте название и описание термина.');}
    if(filter_var($data['weight'],FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]])===false){throw new InvalidArgumentException('Укажите порядок от −10000 до 10000.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        $lock=$pdo->prepare('SELECT id FROM cms_vocabularies WHERE id=? FOR UPDATE');$lock->execute([$vocabId]);
        if(!$lock->fetchColumn()){throw new InvalidArgumentException('Словарь не найден.');}
        $terms=vocabulary_terms($vocabId);
        if(!valid_term_parent($terms,$id,$data['parent'])){throw new InvalidArgumentException('Нельзя назначить термин его собственным родителем или выбрать его потомка.');}
        $parent=$data['parent']?:null;
        if($id){
            $existing=taxonomy_term($id);
            if(!$existing||(int)$existing['vocabulary_id']!==$vocabId){throw new InvalidArgumentException('Термин не найден в словаре.');}
            $pdo->prepare('UPDATE cms_terms SET label=?,description=?,parent_id=?,weight=? WHERE id=? AND vocabulary_id=?')->execute([$data['label'],$data['description'],$parent,$data['weight'],$id,$vocabId]);
        }else{
            $pdo->prepare('INSERT INTO cms_terms(vocabulary_id,parent_id,label,description,weight) VALUES(?,?,?,?,?)')->execute([$vocabId,$parent,$data['label'],$data['description'],$data['weight']]);
            $id=(int)$pdo->lastInsertId();
        }
        $pdo->commit();return $id;
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function type_vocabularies(int $typeId): array
{
    $stmt=database()->prepare('SELECT v.* FROM cms_vocabularies v JOIN cms_type_vocabularies tv ON tv.vocabulary_id=v.id WHERE tv.type_id=? ORDER BY v.label,v.id');
    $stmt->execute([$typeId]);return $stmt->fetchAll();
}

function taxonomy_groups(int $typeId): array
{
    $groups=type_vocabularies($typeId);
    if(!$groups){return [];}
    $rules=taxonomy_dependency_rules(database());
    foreach($groups as &$group){$group['terms']=taxonomy_tree(vocabulary_terms((int)$group['id']));$group['dependency']=$rules[(int)$group['id']]??null;}
    // Controlling and ordinary vocabularies precede dependent vocabularies.
    usort($groups,static fn($a,$b)=>(int)(bool)$a['dependency']<=>(int)(bool)$b['dependency']);
    unset($group);
    return $groups;
}

function material_term_ids(int $id): array
{
    $stmt=database()->prepare('SELECT term_id FROM cms_material_terms WHERE material_id=? ORDER BY term_id');
    $stmt->execute([$id]);return array_map('intval',$stmt->fetchAll(PDO::FETCH_COLUMN));
}

function validated_term_ids(array $groups,mixed $raw,bool $checkDependencies=true): array
{
    if(!is_array($raw)){throw new InvalidArgumentException('Некорректный выбор терминов.');}
    $allowed=[];
    foreach($groups as $group){foreach($group['terms'] as $term){$allowed[(int)$term['id']]=true;}}
    $ids=[];
    foreach($raw as $value){
        $id=material_id($value);
        if(!$id||!isset($allowed[$id])){throw new InvalidArgumentException('Выбранный термин не принадлежит словарям этого типа материала.');}
        $ids[$id]=$id;
    }
    $ids=array_values($ids);
    if($checkDependencies){taxonomy_dependency_validate_selection($groups,$ids);}
    return $ids;
}

// Called inside the same transaction as the material and custom fields.
function save_material_terms(PDO $pdo,int $id,int $typeId,array $termIds): void
{
    $ids=validated_term_ids(taxonomy_groups($typeId),$termIds);
    $pdo->prepare('DELETE FROM cms_material_terms WHERE material_id=?')->execute([$id]);
    $insert=$pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?)');
    foreach($ids as $termId){$insert->execute([$id,$termId]);}
}

function material_terms(int $id): array
{
    $stmt=database()->prepare('SELECT t.id,t.label,v.label AS vocabulary_label,v.id AS vocabulary_id FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id JOIN cms_vocabularies v ON v.id=t.vocabulary_id WHERE mt.material_id=? ORDER BY v.label,v.id,t.weight,t.label,t.id');
    $stmt->execute([$id]);return $stmt->fetchAll();
}

function taxonomy_set_binding(int $typeId,int $vocabId,bool $attach): void
{
    $pdo=database();$pdo->beginTransaction();
    try{
        // Same type lock as material save, so detach cannot race assignment.
        $stmt=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$stmt->execute([$typeId]);
        if(!$stmt->fetchColumn()||!vocabulary($vocabId)){throw new InvalidArgumentException('Тип или словарь не найден.');}
        if($attach){
            $pdo->prepare('INSERT INTO cms_type_vocabularies(type_id,vocabulary_id) VALUES(?,?) ON DUPLICATE KEY UPDATE type_id=VALUES(type_id)')->execute([$typeId,$vocabId]);
        }else{
            $rules=taxonomy_dependency_rules($pdo);
            foreach(type_vocabularies($typeId) as $attached){
                $rule=$rules[(int)$attached['id']]??null;
                if($rule&&$rule['controller']===$vocabId){throw new InvalidArgumentException('Сначала отключите зависимый словарь «'.$attached['label'].'».');}
            }
            $stmt=$pdo->prepare('SELECT 1 FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id JOIN cms_material_type_map m ON m.material_id=mt.material_id WHERE m.type_id=? AND t.vocabulary_id=? LIMIT 1');
            $stmt->execute([$typeId,$vocabId]);
            if($stmt->fetchColumn()){throw new InvalidArgumentException('Словарь уже используется в материалах этого типа. Сначала снимите назначенные термины.');}
            $pdo->prepare('DELETE FROM cms_type_vocabularies WHERE type_id=? AND vocabulary_id=?')->execute([$typeId,$vocabId]);
        }
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function published_term_materials(int $termId,int $page): array
{
    $stmt=database()->prepare("SELECT m.id,m.title,m.material_date,m.image_name,LEFT(m.body,360) AS excerpt,ct.label AS type_label FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types ct ON ct.id=mm.type_id WHERE m.status='published' AND (EXISTS(SELECT 1 FROM cms_material_terms mt WHERE mt.material_id=m.id AND mt.term_id=:term) OR EXISTS(SELECT 1 FROM cms_field_values fv JOIN cms_content_fields f ON f.id=fv.field_id AND f.type_id=mm.type_id WHERE fv.material_id=m.id AND f.public_flag=1 AND ".field_enabled_sql()." AND f.field_type='term_reference' AND fv.field_value=:fieldTerm)) ORDER BY m.material_date DESC,m.id DESC LIMIT 21 OFFSET :offset");
    $stmt->bindValue(':term',$termId,PDO::PARAM_INT);
    $stmt->bindValue(':fieldTerm',(string)$termId,PDO::PARAM_STR);
    $stmt->bindValue(':offset',(max(1,min($page,100000))-1)*20,PDO::PARAM_INT);
    $stmt->execute();return material_excerpts($stmt->fetchAll());
}

<?php
declare(strict_types=1);

// Site-local rules use stable database IDs, never labels or hard-coded encyclopedia names.
// The settings table is included in the existing full backup/restore mechanism.
function taxonomy_dependency_rules(PDO $pdo): array
{
    $rows=$pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'taxonomy_dependency_%'")->fetchAll(PDO::FETCH_KEY_PAIR);
    $rules=[];
    foreach($rows as $name=>$value){
        if(!preg_match('/\Ataxonomy_dependency_([1-9][0-9]*)\z/D',$name,$m)){continue;}
        $rule=json_decode($value,true,16,JSON_THROW_ON_ERROR);
        if(!is_array($rule)||!is_int($rule['controller']??null)||$rule['controller']<1||!is_array($rule['terms']??null)||!$rule['terms']){
            throw new RuntimeException('Некорректная настройка зависимого словаря.');
        }
        foreach($rule['terms'] as $term){if(!is_int($term)||$term<1){throw new RuntimeException('Некорректный управляющий термин.');}}
        $rules[(int)$m[1]]=$rule;
    }
    return $rules;
}

function taxonomy_dependency_validate_rule(array $rules,int $dependent,int $controller,array $termIds,array $allVocabularies,array $controllerTerms): array
{
    if(!in_array($dependent,$allVocabularies,true)){throw new InvalidArgumentException('Словарь не найден.');}
    if(!$controller){return [];}
    if($dependent===$controller||!in_array($controller,$allVocabularies,true)){
        throw new InvalidArgumentException('Выберите другой существующий управляющий словарь.');
    }
    // One level of dependencies: this prevents cycles and ambiguous chains.
    if(isset($rules[$controller])){throw new InvalidArgumentException('Управляющий словарь сам не может быть зависимым.');}
    foreach($rules as $id=>$rule){
        if((int)$id!==$dependent&&$rule['controller']===$dependent){throw new InvalidArgumentException('Этот словарь уже управляет другим словарём. Сначала измените его зависимость.');}
    }
    $ids=[];
    foreach($termIds as $raw){
        $id=material_id($raw);
        if(!$id||!in_array($id,$controllerTerms,true)){throw new InvalidArgumentException('Выберите термины управляющего словаря.');}
        $ids[$id]=$id;
    }
    if(!$ids||count($ids)>500){throw new InvalidArgumentException('Выберите от 1 до 500 управляющих терминов.');}
    sort($ids,SORT_NUMERIC);
    return ['controller'=>$controller,'terms'=>$ids];
}

function taxonomy_dependency_save(int $dependent,int $controller,array $termIds): void
{
    $pdo=database();$pdo->beginTransaction();
    try{
        // Serialize rule changes with material writes, type bindings and deletion.
        field_structure_lock($pdo);
        $vocabs=array_map('intval',$pdo->query('SELECT id FROM cms_vocabularies ORDER BY id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
        $rules=taxonomy_dependency_rules($pdo);
        $rule=taxonomy_dependency_validate_rule($rules,$dependent,$controller,$termIds,$vocabs,$controller?array_map('intval',array_column(vocabulary_terms($controller),'id')):[]);
        $name='taxonomy_dependency_'.$dependent;
        $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$name]);
        if($rule){$pdo->prepare('INSERT INTO cms_settings(name,value) VALUES(?,?)')->execute([$name,json_encode($rule,JSON_THROW_ON_ERROR)]);}
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function taxonomy_dependency_require_deletable(PDO $pdo,int $vocabId,int $termId=0): void
{
    foreach(taxonomy_dependency_rules($pdo) as $id=>$rule){
        if(!$termId&&($id===$vocabId||$rule['controller']===$vocabId)){
            throw new InvalidArgumentException('Словарь участвует в условии доступности. Сначала измените зависимость словаря.');
        }
        if($termId&&$rule['controller']===$vocabId&&in_array($termId,$rule['terms'],true)){
            throw new InvalidArgumentException('Термин управляет доступностью словаря. Сначала измените условие.');
        }
    }
}

// Any explicitly selected controlling term is sufficient. Descendants do not
// implicitly activate a rule, and an unattached controlling vocabulary never does.
function taxonomy_dependency_active(array $group,array $groups,array $selected): bool
{
    $rule=$group['dependency']??null;
    if(!$rule){return true;}
    foreach($groups as $candidate){
        if((int)$candidate['id']!==$rule['controller']){continue;}
        $available=array_map('intval',array_column($candidate['terms'],'id'));
        return (bool)array_intersect($rule['terms'],$available,$selected);
    }
    return false;
}

function taxonomy_dependency_validate_selection(array $groups,array $ids): void
{
    foreach($groups as $group){
        if(taxonomy_dependency_active($group,$groups,$ids)){continue;}
        if(array_intersect($ids,array_map('intval',array_column($group['terms'],'id')))){
            throw new InvalidArgumentException('Словарь «'.$group['label'].'» недоступен. Выберите подходящий управляющий термин или снимите выбранные термины этого словаря.');
        }
    }
}

<?php
declare(strict_types=1);

// Shared selection rules for preview and the existing transactional exporter.
function material_export_id_list(mixed $raw,int $limit=5000): array
{
    if(!is_array($raw)||!array_is_list($raw)||count($raw)>$limit){
        throw new InvalidArgumentException('Некорректный список выбранных идентификаторов.');
    }
    $out=[];
    foreach($raw as $value){
        $id=material_id($value);
        if(!$id){throw new InvalidArgumentException('Некорректный идентификатор в выборке.');}
        $out[$id]=$id;
    }
    return array_values($out);
}
function material_export_json_ids(string $raw,int $limit=5000): array
{
    try{$list=json_decode($raw,true,8,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Некорректный список выбранных идентификаторов.');}
    return material_export_id_list($list,$limit);
}
function material_export_marks(array $ids): string
{
    return implode(',',array_fill(0,count($ids),'?'));
}
function material_export_expand_terms(PDO $pdo,array $ids,bool $children): array
{
    $ids=material_export_id_list($ids);
    if(!$ids){throw new InvalidArgumentException('Выберите хотя бы один термин.');}
    $q=$pdo->prepare('SELECT id,vocabulary_id FROM cms_terms WHERE id IN ('.material_export_marks($ids).')');
    $q->execute($ids);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
    if(count($rows)!==count($ids)){throw new InvalidArgumentException('Один или несколько выбранных терминов удалены. Выберите их заново.');}
    if(!$children){return $ids;}
    $vocabularies=array_values(array_unique(array_column($rows,'vocabulary_id')));
    $q=$pdo->prepare('SELECT id,parent_id,vocabulary_id FROM cms_terms WHERE vocabulary_id IN ('.material_export_marks($vocabularies).')');
    $q->execute($vocabularies);
    $byParent=[];
    foreach($q as $row){if($row['parent_id']!==null){$byParent[(int)$row['parent_id']][]=(int)$row['id'];}}
    // Global term IDs and the composite vocabulary/parent FK keep traversal in its dictionary.
    // Visited set prevents cycles from hanging a damaged installation.
    $seen=[];$stack=$ids;
    while($stack){
        $id=array_pop($stack);if(isset($seen[$id])){continue;}
        $seen[$id]=$id;
        if(count($seen)>30000){throw new InvalidArgumentException('Слишком много дочерних терминов. Уточните выборку.');}
        foreach($byParent[$id]??[] as $child){if(!isset($seen[$child])){$stack[]=$child;}}
    }
    return array_values($seen);
}
function material_export_query(PDO $pdo,?array $ids,?int $type,?array $terms=null,bool $children=false): array
{
    $where=[];$params=[];
    if($ids!==null){
        $ids=material_export_id_list($ids);
        if(!$ids){throw new InvalidArgumentException('Выберите от 1 до 5000 материалов.');}
        $where[]='m.id IN ('.material_export_marks($ids).')';$params=$ids;
    }
    if($type!==null){
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=?');$q->execute([$type]);
        if(!$q->fetchColumn()){throw new InvalidArgumentException('Выбранный тип материала не найден.');}
        $where[]='t.id=?';$params[]=$type;
    }
    if($terms!==null){
        $expanded=material_export_expand_terms($pdo,$terms,$children);
        $where[]='EXISTS (SELECT 1 FROM cms_material_terms mtf WHERE mtf.material_id=m.id AND mtf.term_id IN ('.material_export_marks($expanded).'))';
        $params=array_merge($params,$expanded);
    }
    return [' FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id'.($where?' WHERE '.implode(' AND ',$where):''),$params];
}
function material_export_preview(PDO $pdo,?array $ids,?int $type,?array $terms=null,bool $children=false): array
{
    [$sql,$params]=material_export_query($pdo,$ids,$type,$terms,$children);
    $q=$pdo->prepare('SELECT COUNT(*)'.$sql);$q->execute($params);$count=(int)$q->fetchColumn();
    if($ids!==null&&$count!==count(array_unique($ids))){throw new InvalidArgumentException('Некоторые выбранные материалы удалены или недоступны. Выберите их заново.');}
    $q=$pdo->prepare('SELECT m.id,m.title,m.status,t.label AS type_label'.$sql.' ORDER BY m.title,m.id LIMIT 30');
    $q->execute($params);
    return ['count'=>$count,'rows'=>$q->fetchAll(PDO::FETCH_ASSOC)];
}
// Only titles are searched; use an explicit escape character so % and _ are literal.
function material_export_search(PDO $pdo,string $search,array $selected=[]): array
{
    $selected=material_export_id_list($selected);
    if(strlen($search)>1024||preg_match('//u',$search)!==1){throw new InvalidArgumentException('Слишком длинный или недопустимый поисковый запрос.');}
    $sql=' FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id';
    $columns='SELECT m.id,m.title,m.status,t.label AS type_label';
    $rows=[];
    if($selected){
        $q=$pdo->prepare($columns.$sql.' WHERE m.id IN ('.material_export_marks($selected).') ORDER BY m.title,m.id');
        $q->execute($selected);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row){$rows[(int)$row['id']]=$row;}
    }
    $search=trim($search);$params=[];$where='';
    if($search!==''){
        $where=" WHERE (m.title LIKE ? ESCAPE '!'";$params[]='%'.strtr($search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
        if($id=material_id($search)){$where.=' OR m.id=?';$params[]=$id;}
        $where.=')';
    }
    $q=$pdo->prepare($columns.$sql.$where.' ORDER BY m.title,m.id LIMIT 101');$q->execute($params);
    $found=$q->fetchAll(PDO::FETCH_ASSOC);$more=count($found)>100;
    foreach(array_slice($found,0,100) as $row){$rows[(int)$row['id']]=$row;}
    return ['rows'=>array_values($rows),'more'=>$more];
}

<?php
declare(strict_types=1);

const TAXONOMY_JSON_BYTES = 2097152;
const TAXONOMY_JSON_TERMS = 5000;
const TAXONOMY_JSON_DEPTH = 64;

function taxonomy_json_text(mixed $value, bool $name=false): string
{
    if(!is_string($value)||preg_match('//u',$value)!==1||str_contains($value,"\0")||
       ($name?!valid_label(trim($value)):strlen($value)>10000)){
        throw new InvalidArgumentException('Некорректное название или описание.');
    }
    return $name?trim($value):$value;
}

function taxonomy_json_terms(mixed $items,int $depth,int &$count): array
{
    if(!is_array($items)||!array_is_list($items)){throw new InvalidArgumentException('Термины должны быть массивом.');}
    if($items&&$depth>TAXONOMY_JSON_DEPTH){throw new InvalidArgumentException('Слишком глубокая иерархия (максимум 64 уровня).');}
    $out=[];
    foreach($items as $item){
        if(++$count>TAXONOMY_JSON_TERMS||!($item instanceof stdClass)){throw new InvalidArgumentException('Некорректный термин или превышен лимит 5000 терминов.');}
        $name=taxonomy_json_text($item->name??null,true);
        $description=property_exists($item,'description')?taxonomy_json_text($item->description):null;
        $weight=property_exists($item,'weight')?$item->weight:null;
        if(property_exists($item,'weight')&&(!is_int($weight)||$weight< -10000||$weight>10000)){throw new InvalidArgumentException('Порядок термина должен быть целым числом от −10000 до 10000.');}
        $children=property_exists($item,'children')?$item->children:[];
        $out[]=['name'=>$name,'description'=>$description,'weight'=>$weight,'children'=>taxonomy_json_terms($children,$depth+1,$count)];
    }
    return $out;
}

function taxonomy_json_decode(string $raw): array
{
    if(strlen($raw)>TAXONOMY_JSON_BYTES){throw new InvalidArgumentException('Размер файла превышает 2 МБ.');}
    if(str_starts_with($raw,"\xEF\xBB\xBF")){$raw=substr($raw,3);}
    try{$doc=json_decode($raw,false,256,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Некорректный JSON: '.$e->getMessage());}
    if(!($doc instanceof stdClass)||($doc->format??null)!=='arzamas-taxonomy'||($doc->version??null)!==1||
       !is_array($doc->vocabularies??null)||!array_is_list($doc->vocabularies)||count($doc->vocabularies)>200){
        throw new InvalidArgumentException('Ожидается формат arzamas-taxonomy версии 1 (до 200 словарей).');
    }
    $out=[];$count=0;$seen=[];
    foreach($doc->vocabularies as $item){
        if(!($item instanceof stdClass)||!is_string($item->slug??null)){throw new InvalidArgumentException('У словаря должно быть системное имя slug.');}
        $slug=str_replace('-','_',$item->slug);
        if(!valid_machine_name($slug)||isset($seen[$slug])){throw new InvalidArgumentException('Недопустимое или повторяющееся системное имя словаря: '.$slug);}
        $seen[$slug]=true;
        $out[]=['slug'=>$slug,'name'=>taxonomy_json_text($item->name??null,true),
            'description'=>property_exists($item,'description')?taxonomy_json_text($item->description):null,
            'terms'=>taxonomy_json_terms($item->terms??null,1,$count)];
    }
    return $out;
}

// Use the same comparison as the database (including Unicode case/accent equivalence).
function taxonomy_json_keyer(PDO $pdo): Closure
{
    $stmt=$pdo->prepare('SELECT HEX(WEIGHT_STRING(CAST(? AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_unicode_ci))');
    $cache=[];
    return static function(string $label) use($stmt,&$cache): string {
        $label=trim($label);
        if(!isset($cache[$label])){$stmt->execute([$label]);$cache[$label]=(string)$stmt->fetchColumn();$stmt->closeCursor();}
        return 'k'.$cache[$label];
    };
}

function taxonomy_json_plan_terms(array $input,array $existing,callable $key): array
{
    $byParent=[];$max=[];
    foreach($existing as $row){
        $parent=(int)($row['parent_id']??0);
        $byParent[$parent][$key($row['label'])][]=$row;
        $max[$parent]=max($max[$parent]??0,(int)$row['weight']);
    }
    $out=[];
    $walk=function(array $items,?int $parentIndex,?int $parentId,int $depth) use(&$walk,&$out,$byParent,$max,$key): void {
        $seen=[];$weight=$parentId===null?0:($max[$parentId]??0);
        foreach($items as $item){
            $k=$key($item['name']);
            if(isset($seen[$k])){throw new InvalidArgumentException('Повторяющийся термин среди соседних: '.$item['name']);}
            $seen[$k]=true;
            $matches=$parentId===null?[]:($byParent[$parentId][$k]??[]);
            if(count($matches)>1){throw new InvalidArgumentException('Неоднозначное совпадение существующих терминов: '.$item['name'].'. Устраните дубликаты вручную.');}
            $row=$matches[0]??null;
            $id=$row?(int)$row['id']:null;
            $order=$item['weight']??($row?(int)$row['weight']:min(10000,$weight+10));
            $weight=max($weight,$order);
            $different=$row&&($row['label']!==$item['name']||
                ($item['description']!==null&&$row['description']!==$item['description'])||
                ($item['weight']!==null&&(int)$row['weight']!==$item['weight']));
            $index=count($out);
            $out[]=['name'=>$item['name'],'description'=>$item['description']??'','weight'=>$order,
                'parent'=>$parentIndex,'depth'=>$depth,'id'=>$id,'different'=>(bool)$different];
            $walk($item['children'],$index,$id,$depth+1);
        }
    };
    $walk($input,null,0,0);
    return $out;
}

// The preview is derived from a snapshot; applying it rechecks the snapshot under locks.
function taxonomy_json_plan(PDO $pdo,array $input,bool $lock=false): array
{
    $suffix=$lock?' FOR UPDATE':'';
    $rows=$pdo->query('SELECT * FROM cms_vocabularies ORDER BY id'.$suffix)->fetchAll();
    $bySlug=[];foreach($rows as $row){$bySlug[$row['machine_name']]=$row;}
    $termsStmt=$pdo->prepare('SELECT * FROM cms_terms WHERE vocabulary_id=? ORDER BY id'.$suffix);
    $key=taxonomy_json_keyer($pdo);$plan=[];$snapshot=[];
    foreach($input as $item){
        $row=$bySlug[$item['slug']]??null;
        $terms=[];
        if($row){$termsStmt->execute([$row['id']]);$terms=$termsStmt->fetchAll();$termsStmt->closeCursor();}
        $snapshot[]=[$row,$terms];
        $different=$row&&($row['label']!==$item['name']||
            ($item['description']!==null&&$row['description']!==$item['description']));
        $plan[]=['slug'=>$item['slug'],'name'=>$item['name'],'description'=>$item['description']??'',
            'id'=>$row?(int)$row['id']:null,'different'=>(bool)$different,
            'terms'=>taxonomy_json_plan_terms($item['terms'],$terms,$key)];
    }
    return ['vocabularies'=>$plan,'hash'=>hash('sha256',serialize([$snapshot,$plan]))];
}

function taxonomy_json_counts(array $plan): array
{
    $counts=['new_vocabularies'=>0,'kept_vocabularies'=>0,'new_terms'=>0,'kept_terms'=>0,'differences'=>0];
    foreach($plan['vocabularies'] as $v){
        $counts[$v['id']===null?'new_vocabularies':'kept_vocabularies']++;
        if($v['different']){$counts['differences']++;}
        foreach($v['terms'] as $t){
            $counts[$t['id']===null?'new_terms':'kept_terms']++;
            if($t['different']){$counts['differences']++;}
        }
    }
    return $counts;
}

function taxonomy_json_apply(PDO $pdo,array $input,string $expected): array
{
    $pdo->beginTransaction();
    try{
        $plan=taxonomy_json_plan($pdo,$input,true);
        if(!hash_equals($expected,$plan['hash'])){throw new InvalidArgumentException('Таксономия изменилась после предпросмотра. Загрузите файл повторно.');}
        $vInsert=$pdo->prepare('INSERT INTO cms_vocabularies(machine_name,label,description) VALUES(?,?,?)');
        $tInsert=$pdo->prepare('INSERT INTO cms_terms(vocabulary_id,parent_id,label,description,weight) VALUES(?,?,?,?,?)');
        foreach($plan['vocabularies'] as $v){
            $id=$v['id'];
            if($id===null){$vInsert->execute([$v['slug'],$v['name'],$v['description']]);$id=(int)$pdo->lastInsertId();}
            $ids=[];
            foreach($v['terms'] as $index=>$t){
                if($t['id']!==null){$ids[$index]=$t['id'];continue;}
                $parent=$t['parent']===null?null:$ids[$t['parent']];
                $tInsert->execute([$id,$parent,$t['name'],$t['description'],$t['weight']]);
                $ids[$index]=(int)$pdo->lastInsertId();
            }
        }
        $pdo->commit();
        return taxonomy_json_counts($plan);
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function taxonomy_json_export_terms(array $rows,callable $key): array
{
    $children=[];$seen=[];$count=0;
    foreach($rows as $row){$children[(int)($row['parent_id']??0)][]=$row;}
    $walk=function(int $parent,int $depth) use(&$walk,&$seen,&$count,$children,$key): array {
        $out=[];$siblings=[];
        foreach($children[$parent]??[] as $row){
            $id=(int)$row['id'];$k=$key($row['label']);
            if($depth>TAXONOMY_JSON_DEPTH||isset($seen[$id])||isset($siblings[$k])){
                throw new InvalidArgumentException('Словарь содержит слишком глубокую иерархию, цикл или одинаковые названия на одном уровне.');
            }
            $seen[$id]=true;$siblings[$k]=true;$count++;
            $out[]=['name'=>$row['label'],'description'=>$row['description'],'weight'=>(int)$row['weight'],'children'=>$walk($id,$depth+1)];
        }
        return $out;
    };
    $out=$walk(0,1);
    if($count!==count($rows)){throw new InvalidArgumentException('Нарушена иерархия словаря. Экспорт остановлен.');}
    return $out;
}

function taxonomy_json_export(PDO $pdo,?int $only=null): string
{
    $pdo->beginTransaction();
    try{
        $rows=$pdo->query('SELECT * FROM cms_vocabularies ORDER BY label,id')->fetchAll();
        $stmt=$pdo->prepare('SELECT * FROM cms_terms WHERE vocabulary_id=? ORDER BY weight,label,id');
        $key=taxonomy_json_keyer($pdo);$out=[];
        foreach($rows as $row){
            if($only!==null&&(int)$row['id']!==$only){continue;}
            $stmt->execute([$row['id']]);$terms=$stmt->fetchAll();$stmt->closeCursor();
            $out[]=['name'=>$row['label'],'slug'=>$row['machine_name'],'description'=>$row['description'],
                'terms'=>taxonomy_json_export_terms($terms,$key)];
        }
        if($only!==null&&!$out){throw new InvalidArgumentException('Словарь не найден.');}
        $json=json_encode(['format'=>'arzamas-taxonomy','version'=>1,'vocabularies'=>$out],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        // Do not produce a file which the importer cannot read.
        taxonomy_json_decode($json);
        $pdo->commit();return $json;
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

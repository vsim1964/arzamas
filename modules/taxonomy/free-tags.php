<?php
declare(strict_types=1);

// Site-local editor options and unapproved requests use the existing backup-backed
// settings store. Approved tags are ordinary taxonomy terms, never a parallel taxonomy.
function free_tag_config(array $settings,int $vocab): array
{
    $raw=json_decode($settings['free_tags_'.$vocab]??'{}',true);
    return ['enabled'=>!empty($raw['enabled']),'moderate'=>!empty($raw['moderate']),
        'autocomplete'=>($raw['autocomplete']??true)===true,'multiple'=>($raw['multiple']??true)===true,
        'roles'=>array_map('intval',is_array($raw['roles']??null)?$raw['roles']:[])];
}

function free_tag_eligible(int $vocab,array $terms,array $rules): bool
{
    if(isset($rules[$vocab])){return false;}
    foreach($rules as $rule){if($rule['controller']===$vocab){return false;}}
    foreach($terms as $term){if(!empty($term['parent_id'])){return false;}}
    return true;
}

function free_tag_allowed(array $config,array $user): bool
{
    return $config['enabled']&&(is_superadmin($user)||boolval(array_intersect($config['roles'],user_role_ids((int)$user['id']))));
}

function free_tag_label(string $raw): string
{
    if(preg_match('//u',$raw)!==1){throw new InvalidArgumentException('Некорректная кодировка тега.');}
    $label=trim(preg_replace('/[\p{Z}\s]+/u',' ',$raw));
    if(!valid_label($label)||preg_match('/[\p{C},]/u',$label)){throw new InvalidArgumentException('Название тега должно содержать от 1 до 160 символов, без запятых и управляющих символов.');}
    return $label;
}

// Unicode caseless comparison, independent of mbstring and browser locale.
function free_tag_equal(string $a,string $b): bool
{
    $a=trim(preg_replace('/[\p{Z}\s]+/u',' ',$a));
    $b=trim(preg_replace('/[\p{Z}\s]+/u',' ',$b));
    return preg_match('/\A'.preg_quote($a,'/').'\z/iu',$b)===1;
}

function free_tag_parse(mixed $raw,bool $multiple): array
{
    if(!is_string($raw)||strlen($raw)>64000||preg_match('//u',$raw)!==1){throw new InvalidArgumentException('Некорректный список тегов.');}
    // Newlines represent repeated Enter; comma separation is configurable.
    $parts=preg_split($multiple?'/[,\r\n]+/u':'/[\r\n]+/u',$raw);
    if(count($parts)>101){throw new InvalidArgumentException('Допускается до 100 новых тегов на словарь за одно сохранение.');}
    $out=[];
    foreach($parts as $part){
        if(trim(preg_replace('/[\p{Z}\s]+/u',' ',$part))===''){continue;}
        $label=free_tag_label($part);
        foreach($out as $known){if(free_tag_equal($known,$label)){continue 2;}}
        $out[]=$label;
    }
    if(count($out)>100){throw new InvalidArgumentException('Допускается до 100 новых тегов на словарь.');}
    return $out;
}

function free_tag_match(array $terms,string $label): int
{
    $ids=[];foreach($terms as $term){if(free_tag_equal($term['label'],$label)){$ids[]=(int)$term['id'];}}
    return $ids?min($ids):0;
}

function free_tag_pending(array $settings,int $material): array
{
    $raw=json_decode($settings['free_tag_pending_'.$material]??'{}',true);
    return is_array($raw)?$raw:[];
}

function free_tag_store_pending(PDO $pdo,int $material,array $pending): void
{
    $key='free_tag_pending_'.$material;
    if(!$pending){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    else{
        $json=json_encode($pending,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        if(strlen($json)>60000){throw new InvalidArgumentException('Слишком много заявок на новые теги в материале.');}
        theme_setting_set($pdo,$key,$json);
    }
}

function free_tag_revision(array $pending,array $selected): string
{
    sort($selected,SORT_NUMERIC);ksort($pending,SORT_NUMERIC);
    return hash('sha256',serialize([$pending,$selected]));
}

function free_tag_lock_vocab(PDO $pdo,int $id): array
{
    $q=$pdo->prepare('SELECT id FROM cms_vocabularies WHERE id=? FOR UPDATE');$q->execute([$id]);
    if(!$q->fetchColumn()){throw new InvalidArgumentException('Словарь удалён.');}
    $q->closeCursor();
    $q=$pdo->prepare('SELECT * FROM cms_terms WHERE vocabulary_id=? ORDER BY id FOR UPDATE');$q->execute([$id]);
    return $q->fetchAll();
}

function free_tag_insert(PDO $pdo,int $vocab,string $label): int
{
    $q=$pdo->prepare("INSERT INTO cms_terms(vocabulary_id,parent_id,label,description,weight) VALUES(?,NULL,?,'',0)");
    $q->execute([$vocab,$label]);return (int)$pdo->lastInsertId();
}

// Only the regular editor passes these names; imports and type conversion continue
// to use IDs, and hidden/detached vocabularies never become writable via a crafted POST.
function free_tag_submission(array $groups,mixed $raw,array $user): array
{
    if(!is_array($raw)||count($raw)>100){throw new InvalidArgumentException('Некорректный список словарей тегов.');}
    $allowed=array_column($groups,null,'id');$out=[];
    foreach($raw as $key=>$value){
        $vid=material_id($key);$g=$allowed[$vid]??null;
        if(!$g||!isset($g['free_tags'])||!free_tag_allowed($g['free_tags'],$user)){throw new InvalidArgumentException('Нет разрешения на создание терминов в этом словаре.');}
        $out[$vid]=free_tag_parse($value,$g['free_tags']['multiple']);
    }
    return $out;
}

// Called inside the material transaction, with the type locks already held.
function free_tag_apply(PDO $pdo,int $material,array $groups,array $raw,array $user,array $selected): array
{
    $names=free_tag_submission($groups,$raw,$user);
    if(!$names){return [$groups,$selected];}
    $pending=free_tag_pending(site_settings(),$material);
    foreach($groups as &$g){
        $vid=(int)$g['id'];if(!array_key_exists($vid,$names)){continue;}
        $terms=free_tag_lock_vocab($pdo,$vid);
        if(!free_tag_eligible($vid,$terms,taxonomy_dependency_rules($pdo))){throw new InvalidArgumentException('Свободные теги доступны только в плоских независимых словарях.');}
        unset($pending[$vid]);
        foreach($names[$vid] as $label){
            $tid=free_tag_match($terms,$label);
            if(!$tid&&$g['free_tags']['moderate']&&!has_permission($user,'manage_taxonomy')){
                $pending[$vid][]=$label;continue;
            }
            if(!$tid){
                $tid=free_tag_insert($pdo,$vid,$label);
                $terms[]=['id'=>$tid,'vocabulary_id'=>$vid,'parent_id'=>null,'label'=>$label,'description'=>'','weight'=>0];
            }
            $selected[]=$tid;
        }
        $g['terms']=taxonomy_tree($terms);
    }
    unset($g);
    free_tag_store_pending($pdo,$material,$pending);
    return [$groups,array_values(array_unique($selected))];
}

function free_tag_requests(int $vocab): array
{
    $rows=database()->query("SELECT s.name,s.value,m.id FROM cms_settings s JOIN cms_materials m ON s.name=CONCAT('free_tag_pending_',m.id) WHERE s.name LIKE 'free_tag_pending_%'")->fetchAll();
    $out=[];
    foreach($rows as $row){
        $pending=json_decode($row['value'],true);
        foreach($pending[$vocab]??[] as $label){
            $found=false;
            foreach($out as &$request){if(free_tag_equal($request['label'],$label)){$request['count']++;$found=true;break;}}
            unset($request);
            if(!$found){$out[]=['label'=>$label,'count'=>1];}
        }
    }
    return $out;
}

// Approval applies to all current requests for the same case-insensitive label.
function free_tag_decide(int $vocab,string $label,bool $approve): int
{
    $label=free_tag_label($label);$pdo=database();$pdo->beginTransaction();
    try{
        field_structure_lock($pdo);$terms=free_tag_lock_vocab($pdo,$vocab);
        if($approve&&!free_tag_eligible($vocab,$terms,taxonomy_dependency_rules($pdo))){throw new InvalidArgumentException('Словарь больше не подходит для свободных тегов.');}
        $rows=$pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'free_tag_pending_%' ORDER BY name FOR UPDATE")->fetchAll();
        $tid=free_tag_match($terms,$label);$count=0;
        $check=$pdo->prepare('SELECT m.id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_type_vocabularies tv ON tv.type_id=mm.type_id WHERE m.id=? AND tv.vocabulary_id=? FOR UPDATE');
        foreach($rows as $row){
            if(!preg_match('/\Afree_tag_pending_([1-9][0-9]*)\z/D',$row['name'],$match)){continue;}
            $mid=(int)$match[1];$pending=json_decode($row['value'],true,32,JSON_THROW_ON_ERROR);
            if(empty($pending[$vocab])){continue;}
            $remaining=array_values(array_filter($pending[$vocab],fn($name)=>!free_tag_equal($name,$label)));
            if(count($remaining)===count($pending[$vocab])){continue;}
            if($approve){
                $check->execute([$mid,$vocab]);$valid=$check->fetchColumn();$check->closeCursor();
                if(!$valid){continue;} // detached requests are retained until rejection or reattachment
                if(!$tid){$tid=free_tag_insert($pdo,$vocab,$label);}
                $pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?) ON DUPLICATE KEY UPDATE term_id=VALUES(term_id)')->execute([$mid,$tid]);
            }
            if($remaining){$pending[$vocab]=$remaining;}else{unset($pending[$vocab]);}
            free_tag_store_pending($pdo,$mid,$pending);$count++;
        }
        $pdo->commit();return $count;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

// Merge regular flat terms, including typed term references and array conditions.
// Hierarchical/dependency terms are deliberately excluded: merging them requires
// a separate semantic decision about children and access conditions.
function free_tag_merge(int $vocab,int $source,int $target): int
{
    if(!$source||!$target||$source===$target){throw new InvalidArgumentException('Выберите два разных термина.');}
    $pdo=database();$pdo->beginTransaction();
    try{
        field_structure_lock($pdo);$terms=free_tag_lock_vocab($pdo,$vocab);$byId=array_column($terms,null,'id');
        if(!isset($byId[$source],$byId[$target])||!free_tag_eligible($vocab,$terms,taxonomy_dependency_rules($pdo))){throw new InvalidArgumentException('Объединение доступно для терминов одного плоского независимого словаря.');}
        $q=$pdo->prepare('SELECT COUNT(*) FROM cms_material_terms WHERE term_id=?');$q->execute([$source]);$count=(int)$q->fetchColumn();$q->closeCursor();
        $pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) SELECT material_id,? FROM cms_material_terms WHERE term_id=? ON DUPLICATE KEY UPDATE term_id=VALUES(term_id)')->execute([$target,$source]);
        $pdo->prepare('DELETE FROM cms_material_terms WHERE term_id=?')->execute([$source]);
        $v=vocabulary($vocab);$keys=['v_'.$vocab=>true];
        foreach($pdo->query("SELECT * FROM cms_content_fields WHERE field_type='term_reference'")->fetchAll() as $f){
            if((field_options($f)[0]??null)!==$v['machine_name']){continue;}
            $keys['f_'.$f['id']]=true;
            $pdo->prepare('UPDATE cms_field_values SET field_value=? WHERE field_id=? AND field_value=?')->execute([(string)$target,$f['id'],(string)$source]);
        }
        foreach($pdo->query('SELECT id,config_json FROM cms_views FOR UPDATE')->fetchAll() as $view){
            $config=view_decode($view);$changed=false;
            foreach($config['conditions']??[] as $i=>$condition){
                if(isset($keys[$condition['field']??''])&&(string)($condition['value']??'')===(string)$source){$config['conditions'][$i]['value']=(string)$target;$changed=true;}
            }
            if($changed){$pdo->prepare('UPDATE cms_views SET config_json=? WHERE id=?')->execute([json_encode($config,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$view['id']]);}
        }
        // Resolve any outstanding proposals for the removed label on future approval
        // to the surviving spelling instead of recreating the old term.
        foreach($pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'free_tag_pending_%' FOR UPDATE")->fetchAll() as $row){
            $pending=json_decode($row['value'],true,32,JSON_THROW_ON_ERROR);
            if(empty($pending[$vocab])){continue;}$changed=false;
            foreach($pending[$vocab] as &$name){if(free_tag_equal($name,$byId[$source]['label'])){$name=$byId[$target]['label'];$changed=true;}}
            unset($name);
            if($changed){$pdo->prepare('UPDATE cms_settings SET value=? WHERE name=?')->execute([json_encode($pending,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$row['name']]);}
        }
        theme_setting_set($pdo,'free_tag_redirect_'.$source,(string)$target);
        $pdo->prepare('DELETE FROM cms_terms WHERE id=? AND vocabulary_id=?')->execute([$source,$vocab]);
        $pdo->commit();return $count;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

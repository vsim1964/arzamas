<?php
declare(strict_types=1);

function material_id(mixed $value): int
{
    if (!is_string($value) && !is_int($value)) {
        return 0;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? 0 : $id;
}

function valid_material_date(string $value): bool
{
    if (!preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)) {
        return false;
    }
    return (int) $parts[1] >= 1000 && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
}

function material_statuses(): array
{
    return ['draft'=>'Черновик','review'=>'Редактура','published'=>'Опубликовано'];
}

// A new material is not a status transition of an existing record.
function material_creation_statuses(?array $user,int $typeId): array
{
    if($typeId<1||!has_permission($user,'create',$typeId)){return [];}
    $options=['draft'=>'Создать черновик','review'=>'Отправить на редактуру'];
    return has_permission($user,'publish',$typeId)?['published'=>'Опубликовать материал']+$options:$options;
}

function material_status_message(string $status): string
{
    return match($status){
        'draft'=>'Материал в черновиках',
        'review'=>'Материал на редактуре',
        'published'=>'Материал опубликован',
        default=>'Неизвестный статус',
    };
}

// Single transition graph shared by the editor, page actions and bulk operations.
function material_status_targets(string $status): array
{
    return match($status){
        'draft'=>['review'=>'Отправить на редактуру'],
        'review'=>['draft'=>'Перевести в черновик','published'=>'Опубликовать'],
        'published'=>['review'=>'Снять с публикации'],
        default=>[],
    };
}

function material_status_transition_allowed(string $from,string $to): bool
{
    return isset(material_status_targets($from)[$to]);
}

function material_has_status_action(?array $user,array $row,int $typeId): bool
{
    foreach(material_status_targets($row['status']) as $target=>$label){
        if(material_can_change_status($user,$row,$typeId,$target)){return true;}
    }
    return false;
}

function validate_material(array $data): array
{
    $errors = [];
    if ($data['title'] === '' || preg_match('/\A.{1,255}\z/us', $data['title']) !== 1) {
        $errors[] = 'Заголовок обязателен и не должен превышать 255 символов.';
    }
    if (strlen($data['body']) > 1000000 || preg_match('//u', $data['body']) !== 1) {
        $errors[] = 'Текст материала должен быть корректным и не превышать 1 МБ.';
    }
    $summary=$data['summary']??'';
    if(!is_string($summary)||strlen($summary)>20000||preg_match('//u',$summary)!==1){$errors[]='Анонс должен быть текстом UTF-8 до 20 000 байт.';}
    if (!valid_material_date($data['material_date'])) {
        $errors[] = 'Введите корректную дату.';
    }
    if (!in_array($data['status'], ['draft', 'review', 'published'], true)) {
        $errors[] = 'Некорректный статус.';
    }
    return $errors;
}

function material_find(int $id, bool $publishedOnly = false): ?array
{
    $stmt = database()->prepare('SELECT * FROM cms_materials WHERE id = ?' . ($publishedOnly ? " AND status = 'published'" : ''));
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function material_list(bool $publishedOnly = false, int $page = 1, string $filter = '', int $typeId = 0): array
{
    $conditions=[];
    if($publishedOnly){$conditions[]="m.status = 'published'";}
    elseif(in_array($filter,['draft','review','published'],true)){$conditions[]='m.status = :status';}
    if($typeId){$conditions[]='t.id = :type';}
    $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
    $stmt=database()->prepare('SELECT m.id,m.title,m.material_date,m.status,m.image_name,m.summary,LEFT(m.body,360) AS excerpt,t.label AS type_label,t.id AS type_id FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id'.$where.' ORDER BY m.material_date DESC,m.id DESC LIMIT 21 OFFSET :offset');
    if(!$publishedOnly&&in_array($filter,['draft','review','published'],true)){$stmt->bindValue(':status',$filter);}
    if($typeId){$stmt->bindValue(':type',$typeId,PDO::PARAM_INT);}
    $stmt->bindValue(':offset', (max(1, min($page, 100000)) - 1) * 20, PDO::PARAM_INT);
    $stmt->execute();
    return material_excerpts($stmt->fetchAll());
}

function material_save(int $id, array $data, ?string $image, int $author): int
{
    $pdo = database();
    if ($id) {
        $stmt = $pdo->prepare('UPDATE cms_materials SET title=?,body=?,summary=?,material_date=?,status=?,image_name=? WHERE id=?');
        $stmt->execute([$data['title'], $data['body'], $data['summary']??null, $data['material_date'], $data['status'], $image, $id]);
        material_ensure_alias($pdo,$id,$data['title']);
        return $id;
    }
    $stmt = $pdo->prepare('INSERT INTO cms_materials (title,body,summary,material_date,status,image_name,author_id) VALUES (?,?,?,?,?,?,?)');
    $stmt->execute([$data['title'], $data['body'], $data['summary']??null, $data['material_date'], $data['status'], $image, $author]);
    $id=(int)$pdo->lastInsertId();
    material_ensure_alias($pdo,$id,$data['title']);
    return $id;
}

function material_delete(int $id): void
{
    database()->prepare('DELETE FROM cms_settings WHERE name IN (?,?)')->execute(['set_hidden_'.$id,'free_tag_pending_'.$id]);
    $stmt = database()->prepare('DELETE FROM cms_materials WHERE id=?');
    $stmt->execute([$id]);
}

function managed_material_list(array $user,int $page,string $filter='',int $typeId=0): array
{
    [$condition,$params]=material_access_sql($user);
    $conditions=[$condition];
    if(in_array($filter,['draft','review','published'],true)){$conditions[]='m.status=?';$params[]=$filter;}
    if($typeId){$conditions[]='t.id=?';$params[]=$typeId;}
    $offset=(max(1,min(100000,$page))-1)*20;
    $stmt=database()->prepare('SELECT m.id,m.title,m.material_date,m.status,m.author_id,u.username,t.label AS type_label,t.id AS type_id FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id JOIN cms_users u ON u.id=m.author_id WHERE '.implode(' AND ',$conditions).' ORDER BY m.material_date DESC,m.id DESC LIMIT 21 OFFSET '.$offset);
    $stmt->execute($params);return $stmt->fetchAll();
}

function delete_managed_material(int $id): ?string
{
    $pdo=database();$pdo->beginTransaction();
    try{
        $q=$pdo->prepare('SELECT m.*,mm.type_id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id WHERE m.id=? FOR UPDATE');
        $q->execute([$id]);$row=$q->fetch();$actor=current_user();
        if(!$row||!material_permission($actor,'delete',$row,(int)$row['type_id'])){throw new InvalidArgumentException('Нет разрешения на удаление материала.');}
        $sidebar=material_sidebar_image($id);
        material_remove_incoming_references($pdo,[$id]);
        material_delete($id);$pdo->commit();remove_image($sidebar);return $row['image_name'];
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}


function material_can_change_status(?array $user,array $row,int $typeId,string $target='published'): bool
{
    return material_status_transition_allowed($row['status'],$target)&&$typeId>0&&material_permission($user,'edit',$row,$typeId)
        &&($target!=='published'||has_permission($user,'publish',$typeId));
}

function material_display_path(int $id,string $status): string
{
    return $status==='published'?'material.php?id='.$id:'admin/material-preview.php?id='.$id;
}

// Change only publication status. Never rewrite text, images, fields or relations.
function material_change_status(int $id,string $target): void
{
    if(!in_array($target,['draft','review','published'],true)){throw new InvalidArgumentException('Некорректный статус.');}
    $type=content_type_for_material($id);
    if(!$type){throw new OutOfBoundsException('Материал не найден.');}
    $typeId=(int)$type['id'];
    $pdo=database();$pdo->beginTransaction();
    try{
        // Use the same lock order as save_typed_material.
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');
        $q->execute([$typeId]);if(!$q->fetchColumn()){throw new OutOfBoundsException('Тип не найден.');}
        $q=$pdo->prepare('SELECT type_id FROM cms_material_type_map WHERE material_id=? FOR UPDATE');
        $q->execute([$id]);if((int)$q->fetchColumn()!==$typeId){throw new OutOfBoundsException('Материал не найден.');}
        $q=$pdo->prepare('SELECT * FROM cms_materials WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch();
        if(!$row){throw new OutOfBoundsException('Материал не найден.');}
        if(!material_status_transition_allowed($row['status'],$target)){throw new InvalidArgumentException('Недопустимый переход: публикация возможна только после редактуры.');}
        if(!material_can_change_status(current_user(),$row,$typeId,$target)){throw new DomainException('Нет разрешения на смену статуса.');}
        if($row['status']!==$target){
            if($target==='published'){
                $errors=validate_material($row);
                [, $fieldErrors]=submitted_fields(content_fields($typeId),field_values($id),$id);
                $errors=array_merge($errors,$fieldErrors);
                $groups=taxonomy_groups($typeId);
                validated_term_ids($groups,taxonomy_attached_term_ids($groups,material_term_ids($id)));
                if($errors){throw new InvalidArgumentException(implode(' ',$errors));}
            }
            $pdo->prepare('UPDATE cms_materials SET status=? WHERE id=?')->execute([$target,$id]);
        }
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

// Aggregate only: no visitor identifiers or request metadata are stored.
function material_record_view(int $id): void
{
    try{
        $q=database()->prepare("INSERT INTO cms_material_views(material_id,view_count) SELECT id,1 FROM cms_materials WHERE id=? AND status='published' ON DUPLICATE KEY UPDATE view_count=LEAST(view_count+1,9223372036854775807)");
        $q->execute([$id]);
    }catch(Throwable $error){error_log('CMS material views: '.get_class($error));}
}

// Management catalogue: OR within each selected group, AND between groups.
function managed_filter_ids(mixed $raw): array
{
    if(!is_array($raw)){$raw=[$raw];}
    $out=[];
    foreach($raw as $value){$id=material_id($value);if($id){$out[$id]=$id;}}
    return array_values($out);
}
function managed_filter_statuses(mixed $raw): array
{
    if(!is_array($raw)){$raw=[$raw];}
    return array_values(array_filter(array_keys(material_statuses()),static fn($status)=>in_array($status,$raw,true)));
}
function managed_catalog_query(array $user,array $types,array $terms,array $statuses): array
{
    [$access,$params]=material_access_sql($user);
    $where=[$access];
    $types=managed_filter_ids($types);$terms=managed_filter_ids($terms);$statuses=managed_filter_statuses($statuses);
    foreach([['t.id',$types],['m.status',$statuses]] as [$column,$values]){
        if($values){$where[]=$column.' IN ('.implode(',',array_fill(0,count($values),'?')).')';$params=array_merge($params,$values);}
    }
    if($terms){
        $where[]='EXISTS (SELECT 1 FROM cms_material_terms mtf WHERE mtf.material_id=m.id AND mtf.term_id IN ('.implode(',',array_fill(0,count($terms),'?')).'))';
        $params=array_merge($params,$terms);
    }
    return [' FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id WHERE '.implode(' AND ',$where),$params];
}
function managed_catalog_sorts(): array
{
    return ['title'=>'По алфавиту (А–Я)','title_desc'=>'По алфавиту (Я–А)','created_desc'=>'По созданию (сначала новые)','created_asc'=>'По созданию (сначала старые)'];
}
function managed_catalog_sort(mixed $raw): string
{
    return is_string($raw)&&isset(managed_catalog_sorts()[$raw])?$raw:'title';
}
function managed_catalog_order(mixed $raw): string
{
    return match(managed_catalog_sort($raw)){
        'title_desc'=>'m.title DESC,m.id DESC',
        'created_desc'=>'m.created_at DESC,m.id DESC',
        'created_asc'=>'m.created_at ASC,m.id ASC',
        default=>'m.title,m.id'
    };
}
function managed_catalog(array $user,array $types,array $terms,array $statuses,int $page,string $size,string $sort='title'): array
{
    [$sql,$params]=managed_catalog_query($user,$types,$terms,$statuses);
    $pdo=database();$q=$pdo->prepare('SELECT COUNT(*)'.$sql);$q->execute($params);$total=(int)$q->fetchColumn();
    $size=in_array($size,['100','250','all'],true)?$size:'100';
    $limit=$size==='all'?max(1,$total):(int)$size;
    $pages=max(1,(int)ceil($total/$limit));$page=max(1,min($page,$pages));$offset=($page-1)*$limit;
    $q=$pdo->prepare('SELECT m.id,m.title,m.status,m.author_id,m.created_at,t.id AS type_id,t.label AS type_label'.$sql.' ORDER BY '.managed_catalog_order($sort).($size==='all'?'':' LIMIT '.$limit.' OFFSET '.$offset));
    $q->execute($params);$rows=$q->fetchAll();
    $byMaterial=[];
    // Batch fetch only the terms belonging to returned, authorized rows.
    foreach(array_chunk(array_column($rows,'id'),500) as $ids){
        $q=$pdo->prepare('SELECT mt.material_id,t.id,t.label,v.label AS vocabulary_label,v.id AS vocabulary_id FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id JOIN cms_vocabularies v ON v.id=t.vocabulary_id WHERE mt.material_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY v.label,v.id,t.weight,t.label,t.id');
        $q->execute($ids);
        foreach($q->fetchAll() as $term){$byMaterial[(int)$term['material_id']][]=$term;}
    }
    return ['rows'=>$rows,'terms'=>$byMaterial,'total'=>$total,'page'=>$page,'pages'=>$pages,'offset'=>$offset];
}

// Build a local catalogue URL from whitelisted filter values, never from an arbitrary redirect URL.
function material_catalog_return_path(string $query): string
{
    $raw=[];parse_str($query,$raw);
    $size=is_string($raw['size']??null)&&in_array($raw['size'],['100','250','all'],true)?$raw['size']:'100';
    $params=['type'=>managed_filter_ids($raw['type']??[]),'term'=>managed_filter_ids($raw['term']??[]),'status'=>managed_filter_statuses($raw['status']??[]),'size'=>$size,'page'=>max(1,material_id($raw['page']??'1'))];
    if(managed_catalog_sort($raw['sort']??null)!=='title'){$params['sort']=managed_catalog_sort($raw['sort']);}
    return 'admin/materials.php?'.http_build_query($params);
}

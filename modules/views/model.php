<?php
declare(strict_types=1);

function views_list(bool $public=false): array
{
    return database()->query('SELECT * FROM cms_views'.($public?' WHERE enabled=1':'').' ORDER BY label,id')->fetchAll();
}

function view_find(int $id): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_views WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch()?:null;
}

function view_find_public(string $name): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_views WHERE machine_name=? AND enabled=1');
    $stmt->execute([$name]);
    return $stmt->fetch()?:null;
}

// Only fields explicitly marked public are available, including for sorting and filters.
function view_catalog(): array
{
    $fields=[
        'title'=>['label'=>'Заголовок','kind'=>'text','expr'=>'m.title'],
        'author'=>['label'=>'Публикатор (имя учётной записи)','kind'=>'text','expr'=>'(SELECT u.username FROM cms_users u WHERE u.id=m.author_id)'],
        'status'=>['label'=>'Статус материала','kind'=>'text','expr'=>'m.status'],
        'date'=>['label'=>'Дата публикации','kind'=>'date','expr'=>'m.material_date'],
        'created_at'=>['label'=>'Время создания','kind'=>'datetime','expr'=>'m.created_at'],
        'updated_at'=>['label'=>'Время изменения','kind'=>'datetime','expr'=>'m.updated_at'],
        'views'=>['label'=>'Количество просмотров','kind'=>'integer','expr'=>'COALESCE(mv.view_count,0)'],
        'type'=>['label'=>'Тип материала','kind'=>'select','expr'=>'t.id','options'=>[]],
        'summary'=>['label'=>'Анонс','kind'=>'textarea','expr'=>"COALESCE(NULLIF(m.summary,''),m.body)"],
        'body'=>['label'=>'Текст (анонс)','kind'=>'textarea','expr'=>'m.body'],
        'image'=>['label'=>'Изображение','kind'=>'image'],
    ];
    foreach(content_types() as $type){$fields['type']['options'][]=['value'=>(string)$type['id'],'label'=>$type['label']];}
    $rows=database()->query('SELECT f.*,t.label AS type_label FROM cms_content_fields f JOIN cms_content_types t ON t.id=f.type_id WHERE f.public_flag=1 AND '.field_enabled_sql().' ORDER BY t.label,f.weight,f.id')->fetchAll();
    foreach($rows as $f){
        $id=(int)$f['id'];
        if($f['field_type']==='entity_reference'){
            $settings=reference_settings($id);if(!$settings){continue;}
            $options=array_map(fn($r)=>['value'=>(string)$r['id'],'label'=>$r['title'].' (№'.$r['id'].')'],reference_candidates((int)$settings['target_type_id'],true));
            $fields['f_'.$id]=['label'=>$f['type_label'].' — '.$f['label'],'kind'=>'entity_reference','reference'=>$id,'options'=>$options];
            continue;
        }
        $expr='(SELECT fv.field_value FROM cms_field_values fv WHERE fv.material_id=m.id AND fv.field_id='.$id.')';
        $entry=['label'=>$f['type_label'].' — '.$f['label'],'kind'=>$f['field_type'],'expr'=>$expr,'custom'=>true];
        if($f['field_type']==='select'){$entry['options']=array_map(fn($v)=>['value'=>(string)$v,'label'=>(string)$v],field_options($f));}
        if($f['field_type']==='term_reference'){$entry['options']=[];foreach(field_term_choices($f) as $key=>$label){$entry['options'][]=['value'=>(string)$key,'label'=>$label];}}
        $fields['f_'.$id]=$entry;
    }
    foreach(vocabularies() as $vocab){
        $id=(int)$vocab['id'];$options=[];
        foreach(taxonomy_tree(vocabulary_terms($id)) as $term){$options[]=['value'=>(string)$term['id'],'label'=>str_repeat('— ',min(20,$term['depth'])).$term['label']];}
        $fields['v_'.$id]=['label'=>'Рубрика — '.$vocab['label'],'kind'=>'term','vocab'=>$id,'options'=>$options];
    }
    return $fields;
}

function view_operators(string $kind): array
{
    return match($kind){
        'text','textarea','url'=>['contains'=>'Содержит','eq'=>'Равно','neq'=>'Не равно'],
        'integer','decimal','date'=>['eq'=>'Равно','neq'=>'Не равно','gte'=>'Не меньше','lte'=>'Не больше','gt'=>'Больше','lt'=>'Меньше'],
        'entity_reference'=>['eq'=>'Ссылается на','neq'=>'Не ссылается на'],
        'select','boolean','term','term_reference'=>['eq'=>'Равно / содержит термин','neq'=>'Не равно / не содержит термин'],
        default=>[]
    };
}

function view_sortable(array $field): bool
{
    return isset($field['expr']) && !in_array($field['kind'],['textarea','image','term','term_reference'],true);
}

function view_valid_value(array $field,string $value): bool
{
    if($value===''||strlen($value)>2048||preg_match('//u',$value)!==1){return false;}
    if(in_array($field['kind'],['term','select','entity_reference','term_reference'],true)){
        return in_array($value,array_column($field['options']??[],'value'),true);
    }
    if($field['kind']==='boolean'){return in_array($value,['0','1'],true);}
    if(in_array($field['kind'],['integer','decimal','date'],true)){return valid_field_value(['field_type'=>$field['kind'],'required_flag'=>1],$value);}
    return in_array($field['kind'],['text','textarea','url'],true);
}

function view_string(mixed $v): string{return is_string($v)?trim($v):'';}

function view_default_config(): array
{
    return ['types'=>[],'columns'=>['title','date','body'],'conditions'=>[],'filters'=>[],'sort'=>'date','direction'=>'desc','format'=>'list','page_size'=>'all','excerpt_length'=>360,'excerpt_mode'=>'words','excerpt_ellipsis'=>true];
}

function view_normalize_config(array $raw,array $catalog,array $types): array
{
    $config=view_default_config();
    $known=array_map('strval',array_column($types,'id'));
    $typeIds=$raw['types']??[];
    if(!is_array($typeIds)){throw new InvalidArgumentException('Некорректный выбор типов.');}
    $config['types']=[];
    foreach($typeIds as $id){
        if(!is_scalar($id)||!in_array((string)$id,$known,true)){throw new InvalidArgumentException('Тип материала не найден.');}
        $config['types'][]=(int)$id;
    }
    $config['types']=array_values(array_unique($config['types']));
    $columns=$raw['columns']??[];
    if(!is_array($columns)||!$columns||count($columns)>30){throw new InvalidArgumentException('Выберите от 1 до 30 полей для вывода.');}
    $config['columns']=[];
    foreach($columns as $key){
        if(!is_string($key)||!isset($catalog[$key])){throw new InvalidArgumentException('Поле для вывода недоступно.');}
        if(!in_array($key,$config['columns'],true)){$config['columns'][]=$key;}
    }
    $config['conditions']=[];
    $conditions=$raw['conditions']??[];
    if(!is_array($conditions)||count($conditions)>8){throw new InvalidArgumentException('Допускается до восьми условий.');}
    foreach($conditions as $c){
        if(!is_array($c)){throw new InvalidArgumentException('Некорректное условие.');}
        $key=view_string($c['field']??'');if($key===''){continue;}
        $op=view_string($c['op']??'');$value=view_string($c['value']??'');
        if(!isset($catalog[$key])||!isset(view_operators($catalog[$key]['kind'])[$op])||!view_valid_value($catalog[$key],$value)){
            throw new InvalidArgumentException('Проверьте поле, оператор и значение условия: '.($catalog[$key]['label']??$key).'.');
        }
        $config['conditions'][]=['field'=>$key,'op'=>$op,'value'=>$value];
    }
    $config['filters']=[];
    $filters=$raw['filters']??[];
    if(!is_array($filters)||count($filters)>12){throw new InvalidArgumentException('Допускается до двенадцати публичных фильтров.');}
    foreach($filters as $key){
        if(!is_string($key)||!isset($catalog[$key])||!view_operators($catalog[$key]['kind'])){throw new InvalidArgumentException('Некорректный публичный фильтр.');}
        if(!in_array($key,$config['filters'],true)){$config['filters'][]=$key;}
    }
    $sort=view_string($raw['sort']??'');
    if(!isset($catalog[$sort])||!view_sortable($catalog[$sort])){throw new InvalidArgumentException('Поле сортировки недоступно.');}
    $config['sort']=$sort;
    $config['direction']=view_string($raw['direction']??'');
    $config['format']=view_string($raw['format']??'');
    if(!in_array($config['direction'],['asc','desc'],true)||!in_array($config['format'],['list','table','cards'],true)){throw new InvalidArgumentException('Проверьте формат и направление сортировки.');}
    $config['page_size']=view_page_size($raw['page_size']??'all');
    $length=$raw['excerpt_length']??360;
    $length=filter_var($length,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>10000]]);
    if($length===false||($length!==0&&$length<20)){throw new InvalidArgumentException('Длина анонса: 0 (полностью) либо 20–10000 символов.');}
    $mode=$raw['excerpt_mode']??'words';
    if(!in_array($mode,['words','sentences'],true)){throw new InvalidArgumentException('Выберите способ сокращения анонса.');}
    $ellipsis=$raw['excerpt_ellipsis']??true;
    if(!in_array($ellipsis,[true,false,0,1,'0','1'],true)){throw new InvalidArgumentException('Некорректная настройка многоточия.');}
    $config['excerpt_length']=$length;
    $config['excerpt_mode']=$mode;
    $config['excerpt_ellipsis']=in_array($ellipsis,[true,1,'1'],true);
    return $config;
}

// Existing numeric settings stay valid; the new sentinel means no SQL LIMIT.
function view_page_size(mixed $raw): int|string
{
    if($raw==='all'){return 'all';}
    if(!is_int($raw)&&!is_string($raw)){throw new InvalidArgumentException('Выберите все материалы или число от 1 до 100.');}
    $size=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
    if($size===false){throw new InvalidArgumentException('Выберите все материалы или число от 1 до 100.');}
    return $size;
}

function view_page_number(array $config,int $page): int
{
    return $config['page_size']==='all'?1:max(1,min(100000,$page));
}

function view_decode(array $row): array
{
    $config=json_decode($row['config_json'],true);
    if(!is_array($config)){throw new InvalidArgumentException('Настройки массива повреждены.');}
    return $config;
}

function view_value_expr(array $field): string
{
    return match($field['kind']){
        'integer','decimal'=>'CAST('.$field['expr'].' AS DECIMAL(23,8))',
        default=>$field['expr']
    };
}

// All SQL identifiers/expressions originate in the trusted catalog, never in request text.
function view_condition_sql(array $field,string $op,string $value,array &$params): string
{
    if(!isset(view_operators($field['kind'])[$op])||!view_valid_value($field,$value)){throw new InvalidArgumentException('Недопустимое условие массива.');}
    if($field['kind']==='term'){
        $params[]=(int)$value;
        return ($op==='neq'?'NOT ':'').'EXISTS (SELECT 1 FROM cms_material_terms x WHERE x.material_id=m.id AND x.term_id=?)';
    }
    if($field['kind']==='entity_reference'){
        $params[]=(int)$field['reference'];$params[]=(int)$value;
        return ($op==='neq'?'NOT ':'')."EXISTS (SELECT 1 FROM cms_material_references x JOIN cms_materials target ON target.id=x.target_id AND target.status='published' WHERE x.source_id=m.id AND x.field_id=? AND x.target_id=?)";
    }
    $expr=view_value_expr($field);
    if($op==='contains'){$params[]=$value;return 'LOCATE(?, '.$expr.') > 0';}
    $operator=['eq'=>'=','neq'=>'<>','gte'=>'>=','lte'=>'<=','gt'=>'>','lt'=>'<'][$op];
    $params[]=$value;
    $placeholder=in_array($field['kind'],['integer','decimal'],true)?'CAST(? AS DECIMAL(23,8))':'?';
    return $expr.' '.$operator.' '.$placeholder;
}

function view_public_filters(array $config,array $catalog,array $query): array
{
    $active=[];$raw=$query['filter']??[];
    if(!is_array($raw)){throw new InvalidArgumentException('Некорректный фильтр.');}
    foreach($config['filters'] as $key){
        if(!isset($raw[$key])){continue;}
        if(!is_string($raw[$key])){throw new InvalidArgumentException('Некорректное значение фильтра.');}
        $value=trim($raw[$key]);if($value===''){continue;}
        if(!view_valid_value($catalog[$key],$value)){throw new InvalidArgumentException('Некорректное значение фильтра «'.$catalog[$key]['label'].'».');}
        $active[$key]=$value;
    }
    return $active;
}

function view_query_plan(array $config,array $catalog,array $active,int $page): array
{
    $conditions=["m.status='published'"];$params=[];
    if($config['types']){
        $conditions[]='t.id IN ('.implode(',',array_fill(0,count($config['types']),'?')).')';
        foreach($config['types'] as $id){$params[]=$id;}
    }
    foreach($config['conditions'] as $c){$conditions[]=view_condition_sql($catalog[$c['field']],$c['op'],$c['value'],$params);}
    foreach($active as $key=>$value){
        if(!in_array($key,$config['filters'],true)){continue;}
        $field=$catalog[$key];
        $op=in_array($field['kind'],['text','textarea','url'],true)?'contains':'eq';
        $conditions[]=view_condition_sql($field,$op,$value,$params);
    }
    $sort=$config['sort']==='type'?'t.label':view_value_expr($catalog[$config['sort']]);
    $dir=$config['direction']==='asc'?'ASC':'DESC';
    $size=view_page_size($config['page_size']);
    $limit=$size==='all'?'':' LIMIT '.($size+1).' OFFSET '.((view_page_number($config,$page)-1)*$size);
    $excerpt=in_array('body',$config['columns'],true)||in_array('summary',$config['columns'],true)?'m.body':"''";
    $select='m.id,m.title,m.material_date,m.created_at,m.updated_at,COALESCE(mv.view_count,0) AS view_count,m.image_name,m.summary,m.status,(SELECT u.username FROM cms_users u WHERE u.id=m.author_id) AS author_name,'.$excerpt.' AS excerpt,t.label AS type_label,'.$sort.' AS sort_value';
    $sql='SELECT '.$select.' FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id LEFT JOIN cms_material_views mv ON mv.material_id=m.id WHERE '.implode(' AND ',$conditions).' ORDER BY (sort_value IS NULL) ASC,sort_value '.$dir.',m.id DESC'.$limit;
    return [$sql,$params];
}

function view_results(array $config,array $catalog,array $active,int $page): array
{
    [$sql,$params]=view_query_plan($config,$catalog,$active,$page);
    $stmt=database()->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
    $size=view_page_size($config['page_size']);
    $more=$size!=='all'&&count($rows)>$size;
    if($size!=='all'){$rows=array_slice($rows,0,$size);}
    if(!$rows){return [$rows,$more];}
    if(in_array('body',$config['columns'],true)||in_array('summary',$config['columns'],true)){$rows=material_excerpts($rows,$config+view_default_config());}
    // Batch-load only selected public values and taxonomy links.
    $ids=array_map('intval',array_column($rows,'id'));
    $custom=[];$vocabs=[];$referenceFields=[];
    foreach($config['columns'] as $key){
        if(isset($catalog[$key]['custom'])){$custom[]=(int)substr($key,2);}
        if(isset($catalog[$key]['reference'])){$referenceFields[]=$catalog[$key]['reference'];}
        if(isset($catalog[$key]['vocab'])){$vocabs[]=$catalog[$key]['vocab'];}
    }
    $values=[];$terms=[];$references=[];
    // Unbounded pages may contain thousands of rows. Keep IN lists bounded.
    if($custom||$vocabs||$referenceFields){
        foreach(array_chunk($ids,500) as $batch){
            $marks=implode(',',array_fill(0,count($batch),'?'));
            if($custom){
                $stmt=database()->prepare('SELECT fv.material_id,fv.field_id,CASE WHEN f.field_type=\'image\' THEN COALESCE(JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(fv.field_value),fv.field_value,\'{}\'),\'$.alt\')),\'\') ELSE fv.field_value END AS field_value FROM cms_field_values fv JOIN cms_content_fields f ON f.id=fv.field_id AND f.public_flag=1 AND '.field_enabled_sql().' WHERE fv.material_id IN ('.$marks.') AND fv.field_id IN ('.implode(',',array_fill(0,count($custom),'?')).')');
                $stmt->execute(array_merge($batch,$custom));
                foreach($stmt->fetchAll() as $v){$values[$v['material_id']]['f_'.$v['field_id']]=$v['field_value'];}
            }
            if($vocabs){
                $stmt=database()->prepare('SELECT mt.material_id,t.id,t.label,t.vocabulary_id FROM cms_material_terms mt JOIN cms_terms t ON t.id=mt.term_id WHERE mt.material_id IN ('.$marks.') AND t.vocabulary_id IN ('.implode(',',array_fill(0,count($vocabs),'?')).') ORDER BY t.weight,t.label,t.id');
                $stmt->execute(array_merge($batch,$vocabs));
                foreach($stmt->fetchAll() as $t){$terms[$t['material_id']]['v_'.$t['vocabulary_id']][]=$t;}
            }
            if($referenceFields){foreach(public_reference_rows($batch,$referenceFields) as $ref){$references[$ref['source_id']]['f_'.$ref['field_id']][]=$ref;}}
        }
    }
    foreach($rows as &$row){$row['values']=$values[$row['id']]??[];$row['terms']=$terms[$row['id']]??[];$row['references']=$references[$row['id']]??[];}
    unset($row);
    return [$rows,$more];
}

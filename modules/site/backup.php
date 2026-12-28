<?php
declare(strict_types=1);

// Full logical snapshot, not executable SQL or an archive of PHP code.
function backup_tables(): array
{
    return ['cms_schema_migrations','cms_settings','cms_users','cms_login_attempts','cms_materials','cms_content_types','cms_content_fields','cms_material_type_map','cms_field_values','cms_vocabularies','cms_terms','cms_type_vocabularies','cms_material_terms','cms_views','cms_reference_fields','cms_material_references','cms_blocks','cms_block_placements','cms_theme_settings','cms_roles','cms_role_permissions','cms_role_type_permissions','cms_user_roles','cms_user_state','cms_aliases','cms_menus','cms_menu_items','cms_rich_materials','cms_material_keys','cms_material_sidebar','cms_material_views','cms_material_type_history'];
}
function backup_limit(): int{return 32*1024*1024;}

function backup_asset_names(array $tables,?array $snapshotNames=null): array
{
    $names=[];
    foreach($tables['cms_materials'] as $row){if(!empty($row['image_name'])){$names[]=$row['image_name'];}}
    foreach($tables['cms_material_sidebar']??[] as $row){if(!empty($row['image_name'])){$names[]=$row['image_name'];}}
    // Include legacy image references stored as canonical upload names in settings.
    // This works even if the originating user theme is no longer installed.
    foreach($tables['cms_settings'] as $row){$value=$row['value']??'';if(is_string($value)&&$value!==''&&($row['name']==='site_logo'||($snapshotNames===null?image_path($value)!==null:in_array($value,$snapshotNames,true)))){$names[]=$value;}}
    foreach($tables['cms_blocks']??[] as $row){if(($row['kind']??'')==='image_block'&&!empty($row['body'])){$names[]=$row['body'];}}
    foreach($names as $name){if(!is_string($name)||!storage_image_name($name)){throw new InvalidArgumentException('В данных найдено недопустимое имя изображения.');}}
    return array_values(array_unique($names));
}

function backup_create(): string
{
    if(!materials_ready()){throw new InvalidArgumentException('Сначала обновите базу данных.');}
    $pdo=database();$tables=[];$files=[];$bytes=0;
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
    $pdo->beginTransaction();
    try{
        foreach(backup_tables() as $table){
            $tables[$table]=[];
            if($table==='cms_login_attempts'){continue;}
            $q=$pdo->query('SELECT * FROM `'.$table.'`');
            while($row=$q->fetch()){
                $bytes+=strlen(json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE))+1;
                if($bytes>backup_limit()){throw new InvalidArgumentException('Объём данных превышает лимит встроенного экспорта 32 МБ.');}
                $tables[$table][]=$row;
            }
            $q->closeCursor();
        }
        foreach(backup_asset_names($tables) as $name){
            $path=image_path($name);
            if(!$path||!is_file($path)||!is_readable($path)||is_link($path)){throw new InvalidArgumentException('Отсутствует загруженное изображение: '.$name);}
            $size=filesize($path);
            if(!$size||$size>5*1024*1024||($bytes+=4*(int)ceil($size/3))>backup_limit()){throw new InvalidArgumentException('Объём резервной копии превышает допустимый лимит.');}
            $content=file_get_contents($path);
            if($content===false||strlen($content)!==$size){throw new InvalidArgumentException('Изображение изменилось во время экспорта. Повторите без параллельных изменений.');}
            $files[$name]=['data'=>base64_encode($content),'sha256'=>hash('sha256',$content)];
        }
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
    $json=json_encode(['format'=>'cms-snapshot-v1','version'=>CMS_VERSION,'schema'=>CMS_SCHEMA_VERSION,'created_at'=>gmdate('c'),'tables'=>$tables,'files'=>$files],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    if(strlen($json)>backup_limit()){throw new InvalidArgumentException('Резервная копия превышает 32 МБ.');}
    return $json;
}

function backup_parent_order(array $rows,string $scope): array
{
    // Self-referencing tables must be imported parent first, with FK checks on.
    $pending=[];$done=[];$result=[];
    foreach($rows as $row){
        $id=material_id($row['id']??null);$group=material_id($row[$scope]??null);
        if(!$id||!$group||isset($pending[$id])){throw new InvalidArgumentException('Некорректная иерархия в резервной копии.');}
        $pending[$id]=$row;
    }
    while($pending){
        $before=count($pending);
        foreach($pending as $id=>$row){
            $parent=$row['parent_id']??null;
            if($parent===null||(isset($done[(int)$parent])&&$done[(int)$parent]===(int)$row[$scope])){
                $result[]=$row;$done[$id]=(int)$row[$scope];unset($pending[$id]);
            }
        }
        if(count($pending)===$before){throw new InvalidArgumentException('Иерархия содержит цикл или отсутствующего родителя.');}
    }
    return $result;
}

function backup_read(string $filename): array
{
    if(!is_file($filename)||!is_readable($filename)||filesize($filename)>backup_limit()){throw new InvalidArgumentException('Файл резервной копии недоступен или больше 32 МБ.');}
    $json=file_get_contents($filename);
    if($json===false){throw new InvalidArgumentException('Не удалось прочитать резервную копию.');}
    $data=json_decode($json,true,512,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING);
    unset($json);
    // The only schema-11 change is a new table. A schema-10 snapshot can be upgraded without modifying any prior row.
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===10&&CMS_SCHEMA_VERSION>=11&&is_array($data['tables']??null)&&!array_key_exists('cms_rich_materials',$data['tables'])&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(10,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_rich_materials']=[];
        $data['tables']['cms_schema_migrations'][]=['version'=>11,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=11;
    }
    // Upgrade the data-only migration in earlier snapshots, preserving custom type labels.
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===11&&CMS_SCHEMA_VERSION>=12&&is_array($data['tables']['cms_schema_migrations']??null)&&is_array($data['tables']['cms_content_types']??null)&&in_array(11,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        foreach($data['tables']['cms_content_types'] as &$typeRow){
            if(is_array($typeRow)&&($typeRow['machine_name']??null)==='material'&&($typeRow['label']??null)==='Материал'){$typeRow['label']='Статья';}
        }
        unset($typeRow);
        $data['tables']['cms_schema_migrations'][]=['version'=>12,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=12;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===12&&CMS_SCHEMA_VERSION>=13&&is_array($data['tables']??null)&&!array_key_exists('cms_material_keys',$data['tables'])&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(12,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_material_keys']=[];
        $data['tables']['cms_schema_migrations'][]=['version'=>13,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=13;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===13&&CMS_SCHEMA_VERSION>=14&&is_array($data['tables']??null)&&!array_key_exists('cms_material_sidebar',$data['tables'])&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(13,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_material_sidebar']=[];
        $data['tables']['cms_schema_migrations'][]=['version'=>14,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=14;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===14&&CMS_SCHEMA_VERSION>=15&&is_array($data['tables']??null)&&!array_key_exists('cms_material_views',$data['tables'])&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(14,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_material_views']=[];
        $data['tables']['cms_schema_migrations'][]=['version'=>15,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=15;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===15&&CMS_SCHEMA_VERSION>=16&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(15,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_schema_migrations'][]=['version'=>16,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=16;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===16&&CMS_SCHEMA_VERSION>=17&&is_array($data['tables']['cms_schema_migrations']??null)&&is_array($data['tables']['cms_content_types']??null)&&in_array(16,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        foreach($data['tables']['cms_content_types'] as &$typeRow){
            if(is_array($typeRow)&&($typeRow['machine_name']??null)==='material'){
                $typeRow['label']='Страница';
                if(($typeRow['description']??null)==='Базовый тип для обычных публикаций.'){$typeRow['description']='Базовый тип для уникальных страниц сайта.';}
            }
        }
        unset($typeRow);
        $data['tables']['cms_schema_migrations'][]=['version'=>17,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=17;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===17&&CMS_SCHEMA_VERSION>=18&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(17,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        // Missing aliases are generated by restore_snapshot after all rows are loaded.
        $data['tables']['cms_schema_migrations'][]=['version'=>18,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=18;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===18&&CMS_SCHEMA_VERSION>=19&&is_array($data['tables']??null)&&!array_key_exists('cms_material_type_history',$data['tables'])&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(18,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_material_type_history']=[];
        $data['tables']['cms_schema_migrations'][]=['version'=>19,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=19;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===19&&CMS_SCHEMA_VERSION>=20&&is_array($data['tables']??null)&&!array_key_exists('cms_block_placements',$data['tables'])&&is_array($data['tables']['cms_blocks']??null)&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(19,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $data['tables']['cms_block_placements']=[];
        foreach($data['tables']['cms_blocks'] as &$row){
            if(!is_array($row)){throw new InvalidArgumentException('Некорректный блок в копии.');}
            $data['tables']['cms_block_placements'][]=block_legacy_placement($row);
            $row=array_replace($row,['region'=>'left','weight'=>10,'page_scope'=>'all','page_key'=>'','material_type_id'=>null]);
        }
        unset($row);
        $data['tables']['cms_schema_migrations'][]=['version'=>20,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=20;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===20&&CMS_SCHEMA_VERSION>=21&&is_array($data['tables']['cms_content_types']??null)&&is_array($data['tables']['cms_settings']??null)&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(20,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        $names=array_column($data['tables']['cms_content_types'],'machine_name');
        if(count(array_keys($names,'material',true))!==1||in_array('page',$names,true)){throw new InvalidArgumentException('Невозможно переименовать базовый тип в резервной копии: отсутствует material или имя page занято.');}
        foreach($data['tables']['cms_content_types'] as &$typeRow){
            if(($typeRow['machine_name']??null)==='material'){$typeRow['machine_name']='page';}
        }
        unset($typeRow);
        foreach($data['tables']['cms_settings'] as &$setting){
            if(($setting['name']??null)==='catalog_config'){$setting['value']=migration_page_catalog((string)$setting['value']);}
        }
        unset($setting);
        $data['tables']['cms_schema_migrations'][]=['version'=>21,'applied_at'=>gmdate('Y-m-d H:i:s')];
        $data['schema']=21;
    }
    if(is_array($data)&&($data['format']??null)==='cms-snapshot-v1'&&($data['schema']??null)===21&&CMS_SCHEMA_VERSION>=22&&is_array($data['tables']['cms_materials']??null)&&is_array($data['tables']['cms_schema_migrations']??null)&&in_array(21,array_map('intval',array_column($data['tables']['cms_schema_migrations'],'version')),true)){
        foreach($data['tables']['cms_materials'] as &$row){if(!is_array($row)){throw new InvalidArgumentException('Некорректный материал.');}$row['summary']??=null;}
        unset($row);
        $data['tables']['cms_schema_migrations'][]=['version'=>22,'applied_at'=>gmdate('Y-m-d H:i:s')];$data['schema']=22;
    }
    if(!is_array($data)||($data['format']??null)!=='cms-snapshot-v1'||($data['schema']??null)!==CMS_SCHEMA_VERSION||!is_array($data['tables']??null)||!is_array($data['files']??null)){throw new InvalidArgumentException('Неподдерживаемый формат или версия схемы.');}
    $tables=$data['tables'];
    if(count($tables)!==count(backup_tables())||array_diff(backup_tables(),array_keys($tables))){throw new InvalidArgumentException('Неполный набор таблиц.');}
    foreach($tables as $rows){
        if(!is_array($rows)||!array_is_list($rows)){throw new InvalidArgumentException('Некорректная таблица.');}
        foreach($rows as $row){if(!is_array($row)||array_is_list($row)){throw new InvalidArgumentException('Некорректная строка таблицы.');}foreach($row as $v){if($v!==null&&!is_string($v)&&!is_int($v)){throw new InvalidArgumentException('Некорректное значение в таблице.');}}}
    }
    if(!in_array(CMS_SCHEMA_VERSION,array_map('intval',array_column($tables['cms_schema_migrations'],'version')),true)){throw new InvalidArgumentException('Отсутствует текущая миграция.');}
    $admins=array_filter($tables['cms_users'],fn($u)=>($u['role']??null)==='administrator');
    if(!$admins){throw new InvalidArgumentException('В копии отсутствует администратор.');}
    $expected=backup_asset_names($tables,array_keys($data['files']));
    if(count($expected)!==count($data['files'])||array_diff($expected,array_keys($data['files']))){throw new InvalidArgumentException('Неполный или лишний набор изображений.');}
    foreach($data['files'] as $name=>$file){
        if(!is_array($file)||!is_string($file['data']??null)||!is_string($file['sha256']??null)){throw new InvalidArgumentException('Некорректное изображение.');}
        $raw=base64_decode($file['data'],true);
        $mime=['jpg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp','gif'=>'image/gif'][pathinfo($name,PATHINFO_EXTENSION)]??'';
        $info=$raw===false?false:@getimagesizefromstring($raw);
        if($raw===false||strlen($raw)>5*1024*1024||!hash_equals($file['sha256'],hash('sha256',$raw))||!$info||($info['mime']??'')!==$mime||$info[0]>10000||$info[1]>10000){throw new InvalidArgumentException('Повреждённое изображение: '.$name);}
    }
    foreach($data['tables']['cms_rich_materials'] as &$richRow){
        if(!is_string($richRow['html']??null)){throw new InvalidArgumentException('Некорректный форматированный материал в копии.');}
        $record=longread_unpack($richRow['html']);
        $richRow['html']=longread_pack(rich_clean($record['html']),$record['longread']);
    }
    unset($richRow);
    foreach($data['tables']['cms_blocks'] as &$blockRow){
        if(($blockRow['kind']??null)==='html'){
            if(!is_string($blockRow['body']??null)){throw new InvalidArgumentException('Некорректный HTML-блок.');}
            $blockRow['body']=rich_clean($blockRow['body']);
            if(strlen($blockRow['body'])>60000){throw new InvalidArgumentException('HTML-блок превышает допустимый объём.');}
        }
    }
    unset($blockRow);
    $data['tables']['cms_terms']=backup_parent_order($tables['cms_terms'],'vocabulary_id');
    $data['tables']['cms_menu_items']=backup_parent_order($tables['cms_menu_items'],'menu_id');
    return $data;
}

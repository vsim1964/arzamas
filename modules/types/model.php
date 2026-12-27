<?php
declare(strict_types=1);

function content_types(): array
{
    return database()->query('SELECT * FROM cms_content_types ORDER BY label,id')->fetchAll();
}

function content_type(int $id): ?array
{
    $stmt = database()->prepare('SELECT * FROM cms_content_types WHERE id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function default_content_type_id(): int
{
    return (int) database()->query("SELECT id FROM cms_content_types WHERE machine_name='page'")->fetchColumn();
}

function content_type_for_material(int $id): ?array
{
    $stmt = database()->prepare('SELECT t.* FROM cms_content_types t JOIN cms_material_type_map m ON m.type_id=t.id WHERE m.material_id=?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

// Display options are independent of storage and validation of the standard fields.
function type_metadata_options(array $settings,int $typeId): array
{
    return [
        'show_type'=>($settings['type_metadata_'.$typeId.'_type']??'0')==='1',
        'show_date'=>($settings['type_metadata_'.$typeId.'_date']??'0')==='1',
    ];
}

function type_metadata_save(PDO $pdo,int $typeId,bool $showType,bool $showDate): void
{
    theme_setting_set($pdo,'type_metadata_'.$typeId.'_type',$showType?'1':'0');
    theme_setting_set($pdo,'type_metadata_'.$typeId.'_date',$showDate?'1':'0');
}

// Explicit automatic positions are opt-in. Legacy fields retain their manual/template output.
function field_display_positions(): array
{
    return ['legacy'=>'Как раньше (шаблон или блоки)','header'=>'Под заголовком','before'=>'Перед основным текстом','after'=>'После основного текста','sidebar'=>'В правой колонке материала'];
}

function field_display_position(array $settings,int $fieldId): string
{
    $position=$settings['field_display_'.$fieldId]??'legacy';
    return is_string($position)&&isset(field_display_positions()[$position])?$position:'legacy';
}

function field_display_save(PDO $pdo,int $fieldId,string $position): void
{
    if($fieldId<1||!isset(field_display_positions()[$position])){throw new InvalidArgumentException('Выберите допустимое место отображения поля.');}
    if($position==='legacy'){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['field_display_'.$fieldId]);}
    else{theme_setting_set($pdo,'field_display_'.$fieldId,$position);}
}

function field_display_groups(array $fields,array $settings): array
{
    $groups=array_fill_keys(array_keys(field_display_positions()),[]);
    foreach($fields as $field){
        $groups[field_display_position($settings,(int)$field['id'])][]=$field;
    }
    return $groups;
}

function content_fields(int $typeId): array
{
    $stmt = database()->prepare('SELECT * FROM cms_content_fields WHERE type_id=? ORDER BY weight,id');
    $stmt->execute([$typeId]);
    return $stmt->fetchAll();
}

function content_field(int $typeId, int $fieldId): ?array
{
    $stmt = database()->prepare('SELECT * FROM cms_content_fields WHERE type_id=? AND id=?');
    $stmt->execute([$typeId,$fieldId]);
    return $stmt->fetch() ?: null;
}

function field_values(int $materialId): array
{
    $stmt = database()->prepare('SELECT field_id,field_value FROM cms_field_values WHERE material_id=?');
    $stmt->execute([$materialId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR)+material_reference_values($materialId);
}

function field_types(): array
{
    return ['text'=>'Короткий текст','textarea'=>'Длинный текст','integer'=>'Целое число','decimal'=>'Десятичное число','date'=>'Дата','url'=>'Ссылка','select'=>'Список значений','boolean'=>'Да / нет','entity_reference'=>'Ссылка на материал'];
}

function valid_machine_name(string $value): bool
{
    return preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D', $value) === 1;
}

function valid_label(string $value): bool
{
    return trim($value) !== '' && preg_match('/\A.{1,160}\z/us', $value) === 1;
}

function field_options(array $field): array
{
    $options = json_decode($field['options_json'], true);
    return is_array($options) ? $options : [];
}

function parse_field_options(string $input): array
{
    $options = [];
    foreach (preg_split('/\R/u', $input) ?: [] as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        if (!valid_label($line)) { throw new InvalidArgumentException('Каждый вариант должен содержать от 1 до 160 символов.'); }
        if (!in_array($line,$options,true)) { $options[] = $line; }
    }
    if (!$options || count($options)>100) { throw new InvalidArgumentException('Укажите от 1 до 100 вариантов списка.'); }
    return $options;
}

function valid_field_value(array $field, string $value): bool
{
    if ($value === '') { return !(bool) $field['required_flag']; }
    if (strlen($value)>100000 || preg_match('//u',$value)!==1) { return false; }
    return match ($field['field_type']) {
        'text' => preg_match('/\A[^\r\n]{1,255}\z/u',$value)===1,
        'textarea' => true,
        'integer' => preg_match('/\A-?\d{1,15}\z/D',$value)===1,
        'decimal' => preg_match('/\A-?\d{1,15}(?:\.\d{1,8})?\z/D',$value)===1,
        'date' => valid_material_date($value),
        'url' => strlen($value)<=2048 && filter_var($value,FILTER_VALIDATE_URL)!==false && in_array(strtolower((string) parse_url($value,PHP_URL_SCHEME)),['http','https'],true),
        'select' => in_array($value,field_options($field),true),
        'boolean' => in_array($value,['0','1'],true),
        default => false
    };
}

function submitted_fields(array $fields, mixed $raw, int $sourceId=0,array $futureTypes=[]): array
{
    $raw = is_array($raw) ? $raw : [];
    $values = [];
    $errors = [];
    foreach ($fields as $field) {
        $id = (int) $field['id'];
        if($field['field_type']==='entity_reference'){
            $values[$id]=[];
            try{$values[$id]=validate_reference_field($field,$raw[$id]??[],$sourceId,$futureTypes);}
            catch(InvalidArgumentException $error){$errors[]=$field['label'].': '.$error->getMessage();}
            continue;
        }
        $value = $raw[$id] ?? '';
        if (!is_string($value)) {
            $errors[] = 'Некорректное поле: ' . $field['label'];
            $value = '';
        }
        $value = $field['field_type']==='textarea' && trim($value)!=='' ? $value : trim($value);
        $values[$id] = $value;
        if (!valid_field_value($field,$value)) {
            $errors[] = 'Заполните корректное значение поля «' . $field['label'] . '».';
        }
    }
    return [$values,$errors];
}

function save_typed_material(int $id, array $data, ?string $image, int $author, int $typeId, array $values, array $termIds): int
{
    $pdo=database();
    $pdo->beginTransaction();
    $oldSidebar=null;$changeSidebar=false;
    try {
        $typeLock=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');
        $typeLock->execute([$typeId]);
        if (!$typeLock->fetchColumn()) { throw new InvalidArgumentException('Тип материала удалён.'); }
        $definitions=content_fields($typeId);
        [$checked,$errors]=submitted_fields($definitions,$values,$id);
        if ($errors) { throw new InvalidArgumentException(implode(' ',$errors)); }
        if ($id) {
            $stmt=$pdo->prepare('SELECT type_id FROM cms_material_type_map WHERE material_id=? FOR UPDATE');
            $stmt->execute([$id]);
            if ((int)$stmt->fetchColumn()!==$typeId) { throw new InvalidArgumentException('Материал больше не существует или его тип изменился.'); }
        }
        $actor=current_user();
        if(!$actor||(int)$actor['id']!==$author){throw new InvalidArgumentException('Сеанс завершён.');}
        if($id){
            $lock=$pdo->prepare('SELECT * FROM cms_materials WHERE id=? FOR UPDATE');$lock->execute([$id]);$original=$lock->fetch();
            if(!$original||!material_permission($actor,'edit',$original,$typeId)){throw new InvalidArgumentException('Нет разрешения на редактирование материала.');}
        }elseif(!has_permission($actor,'create',$typeId)){throw new InvalidArgumentException('Нет разрешения на создание материала.');}
        if(!isset(material_statuses()[$data['status']])){throw new InvalidArgumentException('Некорректный статус.');}
        $from=$id?$original['status']:'draft';
        if(!$id&&$data['status']!=='draft'){throw new InvalidArgumentException('Новый материал сначала сохраняется как черновик.');}
        if($data['status']!==$from&&!material_status_transition_allowed($from,$data['status'])){throw new InvalidArgumentException('Недопустимый переход между статусами.');}
        if($data['status']==='published'&&!has_permission($actor,'publish',$typeId)){throw new InvalidArgumentException('Нет разрешения на публикацию.');}
        $saved=material_save($id,$data,$image,$author);
        if(array_key_exists('sidebar_image',$data)){
            $oldSidebar=material_sidebar_image($saved);
            $changeSidebar=$oldSidebar!==$data['sidebar_image'];
            if($changeSidebar){material_sidebar_save($pdo,$saved,$data['sidebar_image']);}
        }
        if(array_key_exists('rich_html',$data)){rich_save($pdo,$saved,$data['rich_html']);}
        if (!$id) {
            $pdo->prepare('INSERT INTO cms_material_type_map (material_id,type_id) VALUES (?,?)')->execute([$saved,$typeId]);
        }
        $pdo->prepare('DELETE FROM cms_field_values WHERE material_id=?')->execute([$saved]);
        $insert=$pdo->prepare('INSERT INTO cms_field_values (material_id,field_id,field_value) VALUES (?,?,?)');
        foreach ($checked as $fieldId=>$value) {
            if (is_string($value) && $value!=='') { $insert->execute([$saved,$fieldId,$value]); }
        }
        save_material_references($pdo,$saved,$definitions,$checked);
        save_material_terms($pdo,$saved,$typeId,$termIds);
        $pdo->commit();
        if($changeSidebar&&empty($data['keep_old_sidebar'])){remove_image($oldSidebar);}
        return $saved;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $error;
    }
}

function public_field_values(int $materialId): array
{
    $stmt=database()->prepare('SELECT f.id,f.weight,f.label,f.machine_name,f.field_type,v.field_value FROM cms_field_values v JOIN cms_content_fields f ON f.id=v.field_id JOIN cms_material_type_map m ON m.material_id=v.material_id AND m.type_id=f.type_id WHERE v.material_id=? AND f.public_flag=1 ORDER BY f.weight,f.id');
    $stmt->execute([$materialId]);
    $fields=$stmt->fetchAll();$groups=[];
    foreach(public_reference_rows([$materialId]) as $ref){
        $key=(int)$ref['field_id'];
        if(!isset($groups[$key])){$groups[$key]=['id'=>$key,'weight'=>$ref['weight'],'label'=>$ref['label'],'field_type'=>'entity_reference','links'=>[]];}
        $groups[$key]['links'][]=$ref;
    }
    $fields=array_merge($fields,array_values($groups));
    usort($fields,fn($a,$b)=>[(int)$a['weight'],(int)$a['id']]<=>[(int)$b['weight'],(int)$b['id']]);
    return $fields;
}

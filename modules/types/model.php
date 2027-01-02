<?php
declare(strict_types=1);
require_once __DIR__."/field-image.php";
require_once __DIR__."/group-display.php";
require_once __DIR__."/common-fields.php";
require_once __DIR__."/editor-fields.php";
require_once __DIR__."/field-sets.php";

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

// Editor-only taxonomy visibility; an absent setting preserves legacy behavior.
function type_taxonomy_editor_visible(array $settings,int $typeId): bool
{
    return ($settings['type_taxonomy_editor_hidden_'.$typeId]??'0')!=='1';
}

function type_taxonomy_editor_save(PDO $pdo,int $typeId,bool $visible): void
{
    // Caller holds the content type lock in a transaction.
    $key='type_taxonomy_editor_hidden_'.$typeId;
    $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);
    if(!$visible){$pdo->prepare('INSERT INTO cms_settings(name,value) VALUES(?,?)')->execute([$key,'1']);}
}

function type_taxonomy_editor_check(bool $visible,string $marker): void
{
    if($marker!==($visible?'1':'0')){
        throw new InvalidArgumentException('Настройка таксономии изменилась. Скопируйте правки и откройте редактор заново.');
    }
}

// The material save already holds the type lock. Never replace assignments when hidden.
function type_taxonomy_editor_apply_terms(PDO $pdo,int $id,int $typeId,array $termIds,?string $marker,?string $revision=null,?array $freeNames=null,?array $actor=null,?string $freeRevision=null): void
{
    $stmt=$pdo->prepare('SELECT value FROM cms_settings WHERE name=? FOR UPDATE');
    $stmt->execute(['type_taxonomy_editor_hidden_'.$typeId]);
    $visible=$stmt->fetchColumn()!=='1';
    if($marker!==null){type_taxonomy_editor_check($visible,$marker);}
    if(!$visible&&!empty($freeNames)){throw new InvalidArgumentException('Таксономия скрыта в редакторе.');}
    if($visible){
        $all=taxonomy_groups($typeId);
        $groups=taxonomy_editor_groups($all,taxonomy_binding_settings($pdo),$typeId,$freeNames!==null?site_settings():null,$freeNames!==null?taxonomy_dependency_rules($pdo):[]);
        if($revision!==null&&!hash_equals(taxonomy_editor_revision($groups),$revision)){
            throw new InvalidArgumentException('Состав словарей изменился. Скопируйте правки и откройте редактор заново.');
        }
        if($freeRevision!==null&&$freeRevision!==''){
            $fresh=free_tag_revision(free_tag_pending(site_settings(),$id),material_term_ids($id));
            if(!hash_equals($fresh,$freeRevision)){throw new InvalidArgumentException('Теги или заявки изменились в другом сеансе. Откройте редактор заново.');}
        }
        if($freeNames!==null){
            [$groups,$termIds]=free_tag_apply($pdo,$id,$groups,$freeNames,$actor??[],$termIds);
            $byId=array_column($groups,null,'id');
            foreach($all as &$g){if(isset($byId[$g['id']])){$g=$byId[$g['id']];}}unset($g);
        }
        $old=material_term_ids($id);
        $new=taxonomy_editor_selection($all,$groups,$old,$termIds);
        taxonomy_replace_editor_terms($pdo,$id,$old,$new);
    }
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
    return ['legacy'=>'Штатный вывод или блоки','header'=>'Под заголовком','before'=>'Перед основным текстом','after'=>'После основного текста','sidebar'=>'В правой колонке материала'];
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

function content_fields(int $typeId,bool $includeDisabled=false): array
{
    $stmt = database()->prepare('SELECT * FROM cms_content_fields WHERE type_id=?'.($includeDisabled?'':' AND '.field_enabled_sql('cms_content_fields')).' ORDER BY weight,id');
    $stmt->execute([$typeId]);
    return $stmt->fetchAll();
}

function content_field(int $typeId, int $fieldId,bool $includeDisabled=false): ?array
{
    $stmt = database()->prepare('SELECT * FROM cms_content_fields WHERE type_id=? AND id=?'.($includeDisabled?'':' AND '.field_enabled_sql('cms_content_fields')));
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
    return ['text'=>'Короткий текст','textarea'=>'Длинный текст','integer'=>'Целое число','decimal'=>'Десятичное число','date'=>'Дата','url'=>'Ссылка','select'=>'Список значений','boolean'=>'Да / нет','entity_reference'=>'Ссылка на материал','term_reference'=>'Термин словаря','image'=>'Изображение'];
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
    if($field['field_type']==='image'){return field_image_decode($value)!==null;}
    if (strlen($value)>100000 || preg_match('//u',$value)!==1) { return false; }
    return match ($field['field_type']) {
        'text' => preg_match('/\A[^\r\n]{1,255}\z/u',$value)===1,
        'textarea' => true,
        'integer' => preg_match('/\A-?\d{1,15}\z/D',$value)===1,
        'decimal' => preg_match('/\A-?\d{1,15}(?:\.\d{1,8})?\z/D',$value)===1,
        'date' => valid_material_date($value),
        'url' => strlen($value)<=2048 && filter_var($value,FILTER_VALIDATE_URL)!==false && in_array(strtolower((string) parse_url($value,PHP_URL_SCHEME)),['http','https'],true),
        'select' => in_array($value,field_options($field),true),
        'term_reference' => field_term_value($field,$value)!==null,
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
    $imageBytes=0;foreach($fields as $field){if($field['field_type']==='image'){$imageBytes+=strlen($values[(int)$field['id']]??'');}}
    if($imageBytes>4200000){$errors[]='Общий объём дополнительных изображений превышает 3 МБ. Уменьшите изображения.';}
    return [$values,$errors];
}

function field_form_revision(array $definitions): string{return hash('sha256',serialize($definitions));}

function save_active_scalar_fields(PDO $pdo,int $id,array $definitions,array $values): void
{
    $delete=$pdo->prepare('DELETE FROM cms_field_values WHERE material_id=? AND field_id=?');
    $insert=$pdo->prepare('INSERT INTO cms_field_values (material_id,field_id,field_value) VALUES (?,?,?)');
    foreach($definitions as $definition){
        $fid=(int)$definition['id'];$delete->execute([$id,$fid]);$value=$values[$fid]??null;
        if(is_string($value)&&$value!==''){$insert->execute([$id,$fid,$value]);}
    }
}

function save_typed_material(int $id, array $data, ?string $image, int $author, int $typeId, array $values, array $termIds): int
{
    $pdo=database();
    $pdo->beginTransaction();
    $oldSidebar=null;$changeSidebar=false;
    try {
        if(!empty($data['free_tags'])){field_structure_lock($pdo);}
        $typeLock=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');
        $typeLock->execute([$typeId]);
        if (!$typeLock->fetchColumn()) { throw new InvalidArgumentException('Тип материала удалён.'); }
        $definitions=content_fields($typeId);
        $hiddenStandard=[];
        if(isset($data['field_revision'])){
            $settings=site_settings();
            if(!hash_equals(editor_form_revision($definitions,$settings,$typeId),$data['field_revision'])){throw new InvalidArgumentException('Состав полей редактора изменился. Откройте редактор заново.');}
            $hiddenStandard=type_editor_hidden_standard($settings,$typeId);
            $definitions=editor_visible_fields($definitions,$settings);
        }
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
        [$data,$image]=editor_preserve_standard($hiddenStandard,$data,$original??null,$image);
        if(!isset(material_statuses()[$data['status']])){throw new InvalidArgumentException('Некорректный статус.');}
        if(!$id&&!isset(material_creation_statuses($actor,$typeId)[$data['status']])){throw new InvalidArgumentException('Нет разрешения на выбранный статус нового материала.');}
        if($id&&$data['status']!==$original['status']&&!material_status_transition_allowed($original['status'],$data['status'])){throw new InvalidArgumentException('Недопустимый переход между статусами.');}
        if($data['status']==='published'&&!has_permission($actor,'publish',$typeId)){throw new InvalidArgumentException('Нет разрешения на публикацию.');}
        $record=$id?rich_record($id,true):null;$longread=$record['longread']??null;
        $changeLongread=array_key_exists('longread',$data);
        if($changeLongread){
            if(!is_superadmin($actor)){throw new InvalidArgumentException('Управление лонгридом доступно только администратору.');}
            if(!is_string($data['longread_version']??null)||!hash_equals(longread_version($longread),$data['longread_version'])){
                throw new InvalidArgumentException('Лонгрид изменён в другом сеансе. Скопируйте свои правки, обновите страницу и повторите сохранение.');
            }
            $longread=$data['longread']===null?null:longread_validate($data['longread']);
        }
        $saveRich=!in_array('body',$hiddenStandard,true)&&(array_key_exists('rich_html',$data)||($changeLongread&&($longread!==null||($record['longread']??null)!==null))||$longread!==null);
        if($saveRich){
            $html=$data['rich_html']??($record['html']??plain_to_rich($data['body']));
            $ordinary=rich_plain($html);
            if(strlen($ordinary)>1000000){throw new InvalidArgumentException('Текст материала превышает 1 МБ.');}
            $data['body']=longread_index_text($ordinary,$longread);
        }
        $saved=material_save($id,$data,$image,$author);
        if(array_key_exists('sidebar_image',$data)){
            $oldSidebar=material_sidebar_image($saved);
            $changeSidebar=$oldSidebar!==$data['sidebar_image'];
            if($changeSidebar){material_sidebar_save($pdo,$saved,$data['sidebar_image']);}
        }
        if($saveRich){rich_save($pdo,$saved,$html,$longread);}
        if (!$id) {
            $pdo->prepare('INSERT INTO cms_material_type_map (material_id,type_id) VALUES (?,?)')->execute([$saved,$typeId]);
        }
        if(isset($data['set_visible'])){
            field_set_visibility($pdo,$saved,$definitions,site_settings(),$typeId,$data['set_visible']);
        }
        save_active_scalar_fields($pdo,$saved,$definitions,$checked);
        save_material_references($pdo,$saved,$definitions,$checked);
        type_taxonomy_editor_apply_terms($pdo,$saved,$typeId,$termIds,$data['taxonomy_editor']??null,$data['taxonomy_revision']??null,$data['free_tags']??null,$actor,$data['free_revision']??null);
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
    $stmt=database()->prepare('SELECT f.id,f.weight,f.label,f.machine_name,f.field_type,f.options_json,v.material_id,v.field_value FROM cms_field_values v JOIN cms_content_fields f ON f.id=v.field_id JOIN cms_material_type_map m ON m.material_id=v.material_id AND m.type_id=f.type_id WHERE v.material_id=? AND f.public_flag=1 AND '.field_enabled_sql().' ORDER BY f.weight,f.id');
    $stmt->execute([$materialId]);
    $fields=$stmt->fetchAll();$groups=[];
    foreach(public_reference_rows([$materialId]) as $ref){
        $key=(int)$ref['field_id'];
        if(!isset($groups[$key])){$groups[$key]=['id'=>$key,'weight'=>$ref['weight'],'label'=>$ref['label'],'field_type'=>'entity_reference','links'=>[]];}
        $groups[$key]['links'][]=$ref;
    }
    $fields=array_merge($fields,array_values($groups));
    $settings=site_settings();
    $hidden=field_set_hidden($settings,$materialId);
    if($hidden){$fields=array_values(array_filter($fields,static fn($f)=>!isset($hidden[field_shared_key($settings,(int)$f['id'])])));}
    usort($fields,fn($a,$b)=>[(int)$a['weight'],(int)$a['id']]<=>[(int)$b['weight'],(int)$b['id']]);
    return $fields;
}

// The vocabulary is identified by its portable machine name, not by a local ID.
function field_term_vocabulary(array $field): ?array
{
    $name=field_options($field)[0]??'';
    $q=database()->prepare('SELECT * FROM cms_vocabularies WHERE machine_name=?');
    $q->execute([$name]);return $q->fetch()?:null;
}
function field_term_choices(array $field): array
{
    $v=field_term_vocabulary($field);$out=[];
    if($v){foreach(taxonomy_tree(vocabulary_terms((int)$v['id'])) as $t){$out[(int)$t['id']]=str_repeat('— ',min(20,$t['depth'])).$t['label'];}}
    return $out;
}
function field_term_value(array $field,string $value): ?array
{
    if(!preg_match('/\A[1-9][0-9]{0,18}\z/D',$value)||(string)(int)$value!==$value){return null;}
    $v=field_term_vocabulary($field);$t=taxonomy_term((int)$value);
    return $v&&$t&&(int)$t['vocabulary_id']===(int)$v['id']?$t:null;
}
// All type rows are locked first, like the structure importer, so a term
// cannot disappear between validation and persisting a field value.
function field_structure_lock(PDO $pdo): void
{
    $pdo->query('SELECT id FROM cms_content_types ORDER BY id FOR UPDATE')->fetchAll();
}
function field_term_require_deletable(PDO $pdo,int $vocabId,int $termId=0): void
{
    taxonomy_dependency_require_deletable($pdo,$vocabId,$termId);
    $v=vocabulary($vocabId);if(!$v){throw new InvalidArgumentException('Словарь не найден.');}
    if(!$termId){foreach(common_field_stored(site_settings()) as $d){if($d['field_type']==='term_reference'&&($d['options'][0]??null)===$v['machine_name']){throw new InvalidArgumentException('Словарь используется общим полем «'.$d['label'].'».');}}}
    $q=$pdo->query("SELECT * FROM cms_content_fields WHERE field_type='term_reference'");
    foreach($q->fetchAll() as $f){
        if((field_options($f)[0]??null)!==$v['machine_name']){continue;}
        if(!$termId){throw new InvalidArgumentException('Словарь используется полем «'.$f['label'].'».');}
        $used=$pdo->prepare('SELECT 1 FROM cms_field_values WHERE field_id=? AND field_value=? LIMIT 1');
        $used->execute([$f['id'],(string)$termId]);
        if($used->fetchColumn()){throw new InvalidArgumentException('Термин используется полем «'.$f['label'].'».');}
    }
}
function field_shared_key(array $settings,int $fieldId): string
{
    $key=$settings['field_shared_'.$fieldId]??'';
    return is_string($key)&&preg_match('/\A[a-f0-9]{32}\z/D',$key)?$key:'';
}
function field_shared_save(PDO $pdo,int $fieldId,string $key): void
{
    if($key===''){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['field_shared_'.$fieldId]);}
    else{theme_setting_set($pdo,'field_shared_'.$fieldId,$key);}
}
function field_shared_update(PDO $pdo,int $fieldId,string $label,string $help): void
{
    $settings=site_settings();$key=field_shared_key($settings,$fieldId);if($key===''){return;}
    $master=common_field_stored($settings)[$key]??null;if($master){$master['label']=$label;$master['help_text']=$help;common_field_store($pdo,$key,$master);}
    $q=$pdo->prepare("SELECT name FROM cms_settings WHERE name LIKE 'field_shared_%' AND value=?");$q->execute([$key]);
    $update=$pdo->prepare('UPDATE cms_content_fields SET label=?,help_text=? WHERE id=?');
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $name){if(preg_match('/\Afield_shared_([1-9][0-9]*)\z/D',$name,$m)){$update->execute([$label,$help,(int)$m[1]]);}}
}
function field_shared_attach(PDO $pdo,int $sourceId,int $targetTypeId): int
{
    $pdo->beginTransaction();
    try{
        field_structure_lock($pdo);$key=common_field_promote_locked($pdo,$sourceId);$entry=common_field_catalog()[$key]??null;
        if(!$entry||$entry['conflict']){throw new InvalidArgumentException('Общее поле несовместимо.');}
        common_field_store($pdo,$key,$entry['definition']);
        $id=common_field_attach_locked($pdo,$key,$entry['definition'],$targetTypeId);
        $pdo->commit();return $id;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

<?php
declare(strict_types=1);
require_once __DIR__.'/../taxonomy/bindings.php';

const TYPE_JSON_BYTES=2097152;
const TYPE_JSON_FIELDS=5000;

function type_json_name(mixed $value): string
{
    if(!is_string($value)||!valid_machine_name($value)){throw new InvalidArgumentException('Недопустимое системное имя.');}
    return $value;
}
function type_json_text(mixed $value,bool $label=false): string
{
    if(!is_string($value)||preg_match('//u',$value)!==1||str_contains($value,"\0")||
       ($label?!valid_label(trim($value)):strlen($value)>10000)){
        throw new InvalidArgumentException('Некорректное название, описание или подсказка.');
    }
    return $label?trim($value):$value;
}
function type_json_bool(stdClass $row,string $key,bool $default): bool
{
    if(!property_exists($row,$key)){return $default;}
    if(!is_bool($row->$key)){throw new InvalidArgumentException('Параметр '.$key.' должен быть true или false.');}
    return $row->$key;
}
function type_json_list(mixed $value,string $name,int $max): array
{
    if(!is_array($value)||!array_is_list($value)||count($value)>$max){throw new InvalidArgumentException('Некорректный массив '.$name.'.');}
    return $value;
}
function type_json_field(stdClass $f,string $name,string $key,int &$order): array
{
    $kind=$f->field_type??null;
    if(!is_string($kind)||!isset(field_types()[$kind])){throw new InvalidArgumentException('Неизвестный вид поля: '.$name.'.'.$key);}
    $weight=property_exists($f,'weight')?$f->weight:min(10000,$order+10);
    if(!is_int($weight)||$weight< -10000||$weight>10000){throw new InvalidArgumentException('Недопустимый порядок поля: '.$key);}
    $order=max($order,$weight);
    $options=type_json_list($f->options??[],'options',100);
    if($kind==='select'){
        if(!$options){throw new InvalidArgumentException('Список значений должен содержать варианты: '.$key);}
        foreach($options as $v){if(!is_string($v)||!valid_label($v)||trim($v)!==$v||preg_match('/\R/u',$v)){throw new InvalidArgumentException('Некорректный вариант списка: '.$key);}}
        if(count(array_unique($options,SORT_STRING))!==count($options)){throw new InvalidArgumentException('Повтор вариантов списка: '.$key);}
    }elseif($kind==='term_reference'){if(count($options)!==1){throw new InvalidArgumentException('Укажите словарь: '.$key);}$options=[type_json_name($options[0])];}elseif($options){throw new InvalidArgumentException('Варианты допустимы только для списка: '.$key);}
    $target=null;$multiple=false;
    if($kind==='entity_reference'){
        $target=type_json_name($f->target_type??null);$multiple=type_json_bool($f,'multiple',false);
    }elseif(property_exists($f,'target_type')||property_exists($f,'multiple')){throw new InvalidArgumentException('Настройки связи допустимы только для ссылки: '.$key);}
    $position=$f->display_position??'legacy';
    if(!is_string($position)||!isset(field_display_positions()[$position])){throw new InvalidArgumentException('Недопустимое место отображения поля: '.$key);}
    $shared=$f->shared_key??'';if(!is_string($shared)||($shared!==''&&!preg_match('/\A[a-f0-9]{32}\z/D',$shared))){throw new InvalidArgumentException('Некорректный ключ общего поля.');}
    return ['machine_name'=>$key,'label'=>type_json_text($f->label??null,true),'field_type'=>$kind,
        'required'=>type_json_bool($f,'required',false),'public'=>type_json_bool($f,'public',true),'weight'=>$weight,
        'options'=>$options,'help_text'=>type_json_text($f->help_text??''),'target_type'=>$target,'multiple'=>$multiple,'display_position'=>$position,'shared_key'=>$shared,'group_included'=>type_json_bool($f,'group_included',true),'attached'=>type_json_bool($f,'attached',true),'editor_visible'=>type_json_bool($f,'required',false)||type_json_bool($f,'editor_visible',true)];
}
function type_json_decode(string $raw): array
{
    if(strlen($raw)>TYPE_JSON_BYTES){throw new InvalidArgumentException('Размер JSON превышает 2 МиБ.');}
    if(str_starts_with($raw,"\xEF\xBB\xBF")){$raw=substr($raw,3);}
    try{$doc=json_decode($raw,false,64,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Некорректный JSON: '.$e->getMessage());}
    if(!($doc instanceof stdClass)||($doc->format??null)!=='arzamas-content-types'||($doc->version??null)!==1){throw new InvalidArgumentException('Ожидается формат arzamas-content-types версии 1.');}
    $types=type_json_list($doc->types??null,'types',200);
    $out=[];$count=0;
    foreach($types as $row){
        if(!($row instanceof stdClass)){throw new InvalidArgumentException('Некорректный тип материала.');}
        $name=type_json_name($row->machine_name??null);
        if(isset($out[$name])){throw new InvalidArgumentException('Повтор типа: '.$name);}
        $fields=[];$order=0;
        foreach(type_json_list($row->fields??[],'fields',TYPE_JSON_FIELDS) as $f){
            if(++$count>TYPE_JSON_FIELDS||!($f instanceof stdClass)){throw new InvalidArgumentException('Некорректное поле или превышен лимит полей.');}
            $key=type_json_name($f->machine_name??null);
            if(isset($fields[$key])){throw new InvalidArgumentException('Повтор поля: '.$name.'.'.$key);}
            $fields[$key]=type_json_field($f,$name,$key,$order);
            if(!$fields[$key]['attached']&&$fields[$key]['shared_key']===''){throw new InvalidArgumentException('Отключить можно только общее поле.');}
        }
        $vocabs=[];
        foreach(type_json_list($row->vocabularies??[],'vocabularies',200) as $v){
            $v=type_json_name($v);
            if(isset($vocabs[$v])){throw new InvalidArgumentException('Повтор словаря: '.$v);}
            $vocabs[$v]=$v;
        }
        $display=$row->display??new stdClass();
        if(!($display instanceof stdClass)){throw new InvalidArgumentException('Некорректные настройки отображения.');}
        $hidden=[];
        foreach(type_json_list($display->hidden_vocabularies??[],'hidden_vocabularies',200) as $v){
            $v=type_json_name($v);
            if(!isset($vocabs[$v])){throw new InvalidArgumentException('Скрытый словарь должен быть подключён к типу: '.$v);}
            $hidden[$v]=$v;
        }
        $out[$name]=['machine_name'=>$name,'label'=>type_json_text($row->label??null,true),
            'description'=>type_json_text($row->description??''),
            'display'=>['show_type'=>type_json_bool($display,'show_type',false),'show_date'=>type_json_bool($display,'show_date',false),'taxonomy_editor'=>type_json_bool($display,'taxonomy_editor',true),'hidden_vocabularies'=>array_values($hidden),'editor_hidden_standard'=>type_editor_standard_normalize($display->editor_hidden_standard??[]),'group_standard'=>isset($display->group_standard)?type_group_standard_normalize($display->group_standard):null],
            'fields'=>$fields,'vocabularies'=>array_values($vocabs)];
    }
    $commons=[];
    foreach(type_json_list($doc->common_fields??[],'common_fields',TYPE_JSON_FIELDS) as $f){
        if(++$count>TYPE_JSON_FIELDS||!($f instanceof stdClass)){throw new InvalidArgumentException('Некорректное общее поле.');}
        $key=type_json_name($f->machine_name??null);$order=0;$d=type_json_field($f,'common',$key,$order);
        $shared=$d['shared_key'];if(!common_field_key($shared)||isset($commons[$shared])){throw new InvalidArgumentException('Некорректный или повторный ключ общего поля.');}
        unset($d['shared_key'],$d['attached'],$d['editor_visible']);$d['auto_attach']=type_json_bool($f,'auto_attach',false);
        $commons[$shared]=$d;
    }
    if($commons){$out['@common']=$commons;}
    return $out;
}

// Snapshot of configuration only. Never read or write material data.
function type_json_snapshot(PDO $pdo,bool $lock=false): array
{
    $suffix=$lock?' FOR UPDATE':'';
    $types=$pdo->query('SELECT * FROM cms_content_types ORDER BY id'.$suffix)->fetchAll();
    $vocabs=$pdo->query('SELECT id,machine_name FROM cms_vocabularies ORDER BY id'.$suffix)->fetchAll();
    $fields=$pdo->query('SELECT * FROM cms_content_fields ORDER BY id'.$suffix)->fetchAll();
    $refs=$pdo->query('SELECT * FROM cms_reference_fields ORDER BY field_id'.$suffix)->fetchAll();
    $bindings=$pdo->query('SELECT * FROM cms_type_vocabularies ORDER BY type_id,vocabulary_id'.$suffix)->fetchAll();
    $settings=$pdo->query("SELECT name,value FROM cms_settings WHERE name LIKE 'type_metadata_%' OR name LIKE 'field_display_%' OR name LIKE 'field_shared_%' OR name LIKE 'common_field_%' OR name LIKE 'field_disabled_%' OR name LIKE 'field_group_hidden_%' OR name LIKE 'type_group_standard_%' OR name LIKE 'type_taxonomy_editor_hidden_%' OR name LIKE 'type_taxonomy_hidden_%' OR name LIKE 'type_editor_hidden_%' OR name LIKE 'field_editor_hidden_%' ORDER BY name".$suffix)->fetchAll(PDO::FETCH_KEY_PAIR);
    return compact('types','vocabs','fields','refs','bindings','settings');
}
function type_json_catalog(array $snapshot): array
{
    $types=[];$byId=[];$vocabs=[];$vById=[];$refs=[];
    foreach($snapshot['types'] as $t){
        $id=(int)$t['id'];$name=$t['machine_name'];$byId[$id]=$name;
        $types[$name]=['id'=>$id,'machine_name'=>$name,'label'=>$t['label'],'description'=>$t['description'],
            'display'=>type_metadata_options($snapshot['settings'],$id)+['taxonomy_editor'=>type_taxonomy_editor_visible($snapshot['settings'],$id),'hidden_vocabularies'=>[],'editor_hidden_standard'=>type_editor_hidden_standard($snapshot['settings'],$id),'group_standard'=>type_group_standard_config($snapshot['settings'],$id)],'fields'=>[],'vocabularies'=>[]];
    }
    foreach($snapshot['vocabs'] as $v){$vocabs[$v['machine_name']]=(int)$v['id'];$vById[(int)$v['id']]=$v['machine_name'];}
    foreach($snapshot['refs'] as $r){$refs[(int)$r['field_id']]=$r;}
    foreach($snapshot['fields'] as $f){
        $name=$byId[(int)$f['type_id']];$id=(int)$f['id'];$r=$refs[$id]??null;
        $types[$name]['fields'][$f['machine_name']]=['machine_name'=>$f['machine_name'],'label'=>$f['label'],'field_type'=>$f['field_type'],
            'required'=>(bool)$f['required_flag'],'public'=>(bool)$f['public_flag'],'weight'=>(int)$f['weight'],
            'options'=>field_options($f),'help_text'=>$f['help_text'],
            'target_type'=>$r?($byId[(int)$r['target_type_id']]??null):null,'multiple'=>$r?(bool)$r['multiple_flag']:false,
            'display_position'=>field_display_position($snapshot['settings'],$id),'shared_key'=>field_shared_key($snapshot['settings'],$id),'group_included'=>field_group_included($snapshot['settings'],$id),'attached'=>field_attachment_enabled($snapshot['settings'],$id),'editor_visible'=>field_editor_visible($snapshot['settings'],$f)];
    }
    foreach($snapshot['bindings'] as $b){
        $tid=(int)$b['type_id'];$vid=(int)$b['vocabulary_id'];$name=$byId[$tid];$v=$vById[$vid];
        $types[$name]['vocabularies'][]=$v;
        if(taxonomy_binding_hidden($snapshot['settings'],$tid,$vid)){$types[$name]['display']['hidden_vocabularies'][]=$v;}
    }
    return ['types'=>$types,'vocabs'=>$vocabs];
}
function type_json_plan(array $input,array $snapshot): array
{
    $catalog=type_json_catalog($snapshot);$types=$catalog['types'];$vocabs=$catalog['vocabs'];
    $sharedDefs=[];$commonPlan=[];$commonInput=$input['@common']??[];$typeInput=$input;unset($typeInput['@common']);
    $definition=static fn($f)=>common_field_shape($f);
    $commonCatalog=common_field_catalog_snapshot($snapshot['settings'],$snapshot['fields'],$snapshot['refs'],$snapshot['types']);
    foreach($commonCatalog as $key=>$entry){if($entry['conflict']){throw new InvalidArgumentException('Несовместимые прежние определения общего поля.');}$sharedDefs[$key]=$definition($entry['definition']);}
    foreach($commonInput as $key=>$d){
        if($d['target_type']!==null&&!isset($types[$d['target_type']])&&!isset($typeInput[$d['target_type']])){throw new InvalidArgumentException('Не найден тип назначения общего поля '.$d['machine_name'].'.');}
        if($d['field_type']==='term_reference'&&!isset($vocabs[$d['options'][0]])){throw new InvalidArgumentException('Сначала импортируйте словарь '.$d['options'][0].'.');}
        if(isset($sharedDefs[$key])&&$sharedDefs[$key]!=$definition($d)){throw new InvalidArgumentException('Конфликт общего поля '.$d['machine_name'].'.');}
        foreach($sharedDefs as $other=>$def){if($other!==$key&&$def['machine_name']===$d['machine_name']){throw new InvalidArgumentException('Другое общее поле с именем '.$d['machine_name'].' уже существует.');}}
        $sharedDefs[$key]=$definition($d);$commonPlan[$key]=!isset($commonCatalog[$key]);
    }

    $plan=[];$counts=['types_new'=>0,'types_kept'=>0,'fields_new'=>0,'fields_kept'=>0,'bindings_new'=>0,'bindings_kept'=>0,'differences'=>0];
    foreach($typeInput as $name=>$row){
        $old=$types[$name]??null;
        $different=$old&&($old['label']!==$row['label']||$old['description']!==$row['description']||$old['display']!==$row['display']);
        $p=['id'=>$old['id']??null,'different'=>(bool)$different,'fields'=>[],'vocabularies'=>[]];
        $counts[$old?'types_kept':'types_new']++;
        if($different){$counts['differences']++;}
        foreach($row['fields'] as $key=>$f){
            if($f['target_type']!==null&&!isset($types[$f['target_type']])&&!isset($input[$f['target_type']])){
                throw new InvalidArgumentException('Не найден тип назначения '.$f['target_type'].' для '.$name.'.'.$key.'. Импортируйте его вместе с файлом или заранее создайте.');
            }
            $prior=$old['fields'][$key]??null;
            if($f['field_type']==='term_reference'&&!isset($vocabs[$f['options'][0]])){throw new InvalidArgumentException('Сначала импортируйте словарь '.$f['options'][0].'.');}
            if($f['shared_key']!==''){
                if(isset($sharedDefs[$f['shared_key']])&&$sharedDefs[$f['shared_key']]!=$definition($f)){throw new InvalidArgumentException('Несовместимое определение общего поля '.$key.'.');}
                if($prior&&$prior['shared_key']!==$f['shared_key']){throw new InvalidArgumentException('Общее поле конфликтует с существующим полем '.$key.'.');}
                foreach($sharedDefs as $other=>$def){if($other!==$f['shared_key']&&$def['machine_name']===$f['machine_name']){throw new InvalidArgumentException('Другое общее поле с именем '.$f['machine_name'].' уже существует.');}}
                $sharedDefs[$f['shared_key']]=$definition($f);
            }
            // Immutable field settings must agree; do not silently bind the wrong type.
            if($prior&&($prior['field_type']!==$f['field_type']||$prior['target_type']!==$f['target_type']||
                $prior['multiple']!==$f['multiple']||$prior['options']!==$f['options'])){
                throw new InvalidArgumentException('Несовместимое существующее поле '.$name.'.'.$key.' (вид, связь или варианты списка). Импорт остановлен.');
            }
            $diff=$prior&&$prior!==$f;
            $p['fields'][$key]=['new'=>$prior===null,'different'=>(bool)$diff];
            $counts[$prior?'fields_kept':'fields_new']++;
            if($diff){$counts['differences']++;}
        }
        foreach($row['vocabularies'] as $v){
            if(!isset($vocabs[$v])){throw new InvalidArgumentException('Словарь '.$v.' не найден. Сначала импортируйте таксономию.');}
            $new=!in_array($v,$old['vocabularies']??[],true);
            $p['vocabularies'][$v]=$new;
            $counts[$new?'bindings_new':'bindings_kept']++;
        }
        $plan[$name]=$p;
    }
    return ['types'=>$plan,'common'=>$commonPlan,'counts'=>$counts,'hash'=>hash('sha256',serialize([$input,$snapshot]))];
}
function type_json_preview(PDO $pdo,array $input): array
{
    $pdo->beginTransaction();
    try{$plan=type_json_plan($input,type_json_snapshot($pdo));$pdo->commit();return $plan;}
    catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function type_json_apply(PDO $pdo,array $input,string $expected): array
{
    $pdo->beginTransaction();
    try{
        $snapshot=type_json_snapshot($pdo,true);$catalog=type_json_catalog($snapshot);
        $plan=type_json_plan($input,$snapshot);
        $commonInput=$input['@common']??[];$typeInput=$input;unset($typeInput['@common']);
        if(!hash_equals($expected,$plan['hash'])){throw new InvalidArgumentException('Структура изменилась после предпросмотра. Загрузите файл снова.');}
        $ids=array_map(static fn($t)=>$t['id'],$catalog['types']);
        $create=$pdo->prepare('INSERT INTO cms_content_types(machine_name,label,description) VALUES(?,?,?)');
        // Create all types first so forward and cyclic references work.
        foreach($typeInput as $name=>$row){
            if(isset($ids[$name])){continue;}
            $create->execute([$name,$row['label'],$row['description']]);$ids[$name]=(int)$pdo->lastInsertId();
            if(is_array($row['display']['group_standard']??null)){type_group_standard_save($pdo,$ids[$name],$row['display']['group_standard']);}
            else{type_metadata_save($pdo,$ids[$name],$row['display']['show_type'],$row['display']['show_date']);}
            type_taxonomy_editor_save($pdo,$ids[$name],$row['display']['taxonomy_editor']??true);
            type_editor_standard_save($pdo,$ids[$name],$row['display']['editor_hidden_standard']??[]);
        }
        foreach($commonInput as $key=>$d){if($plan['common'][$key]||!isset(common_field_stored(site_settings())[$key])){common_field_store($pdo,$key,$d);}}
        $insert=$pdo->prepare('INSERT INTO cms_content_fields(type_id,machine_name,label,field_type,required_flag,public_flag,weight,options_json,help_text) VALUES(?,?,?,?,?,?,?,?,?)');
        $ref=$pdo->prepare('INSERT INTO cms_reference_fields(field_id,target_type_id,multiple_flag) VALUES(?,?,?)');
        $binding=$pdo->prepare('INSERT INTO cms_type_vocabularies(type_id,vocabulary_id) VALUES(?,?)');
        foreach($typeInput as $name=>$row){
            $p=$plan['types'][$name];$id=$ids[$name];
            foreach($row['fields'] as $key=>$f){
                if(!$p['fields'][$key]['new']){continue;}
                $insert->execute([$id,$key,$f['label'],$f['field_type'],(int)$f['required'],(int)$f['public'],$f['weight'],
                    json_encode($f['options'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$f['help_text']]);
                $fieldId=(int)$pdo->lastInsertId();
                field_display_save($pdo,$fieldId,$f['display_position']??'legacy');
                field_group_save($pdo,$fieldId,$f['group_included']??true);
                field_shared_save($pdo,$fieldId,$f['shared_key']??'');
                field_attachment_save($pdo,$fieldId,$f['attached']??true);
                field_editor_save($pdo,$fieldId,$f['required']||($f['editor_visible']??true));
                if($f['target_type']!==null){$ref->execute([$fieldId,$ids[$f['target_type']],(int)$f['multiple']]);}
            }
            foreach($p['vocabularies'] as $v=>$new){if($new){$binding->execute([$id,$catalog['vocabs'][$v]]);
                if(in_array($v,$row['display']['hidden_vocabularies']??[],true)){taxonomy_binding_set_hidden($pdo,$id,$catalog['vocabs'][$v],true);}
            }}
        }
        $pdo->commit();return $plan['counts'];
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function type_json_export(PDO $pdo,?int $only=null): string
{
    $pdo->beginTransaction();
    try{
        $snapshot=type_json_snapshot($pdo);$catalog=type_json_catalog($snapshot);$out=[];
        foreach($catalog['types'] as $t){
            if($only!==null&&$t['id']!==$only){continue;}
            unset($t['id']);
            $fields=array_values($t['fields']);
            usort($fields,static fn($a,$b)=>$a['weight']<=>$b['weight']);
            foreach($fields as &$f){if($f['field_type']!=='entity_reference'){unset($f['target_type'],$f['multiple']);}}
            unset($f);
            $t['fields']=$fields;$out[]=$t;
        }
        if($only!==null&&!$out){throw new InvalidArgumentException('Тип материала не найден.');}
        $commons=[];
        foreach(common_field_catalog_snapshot($snapshot['settings'],$snapshot['fields'],$snapshot['refs'],$snapshot['types']) as $key=>$entry){
            if($only!==null&&!isset($entry['attachments'][$only])){continue;}
            if($entry['conflict']){throw new InvalidArgumentException('Несовместимые определения общего поля.');}
            $d=$entry['definition'];if($d['field_type']!=='entity_reference'){unset($d['target_type'],$d['multiple']);}
            $commons[]=$d+['shared_key'=>$key];
        }
        $json=json_encode(['format'=>'arzamas-content-types','version'=>1,'types'=>$out,'common_fields'=>$commons],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)."\n";
        type_json_decode($json);
        $pdo->commit();return $json;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

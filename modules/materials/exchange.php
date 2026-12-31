<?php
declare(strict_types=1);

require_once __DIR__.'/exchange-media.php';

const MATERIAL_JSON_BYTES=16777216;
const MATERIAL_JSON_COUNT=5000;
const MATERIAL_JSON_BATCH_FILES=10;
const MATERIAL_JSON_BATCH_BYTES=33554432;
const MATERIAL_JSON_BATCH_COUNT=5000;

function material_json_key(mixed $v): string
{
    if(!is_string($v)||!valid_machine_name($v)){throw new InvalidArgumentException('Недопустимое системное имя материала, типа, поля или словаря.');}
    return $v;
}
function material_json_object(mixed $v,string $label): array
{
    if(!($v instanceof stdClass)){throw new InvalidArgumentException('Ожидается объект '.$label.'.');}
    return get_object_vars($v);
}
function material_json_list(mixed $v,int $limit,string $label): array
{
    if(!is_array($v)||!array_is_list($v)||count($v)>$limit){throw new InvalidArgumentException('Некорректный массив '.$label.'.');}
    return $v;
}
function material_json_decode(string $raw,string $today): array
{
    if(strlen($raw)>MATERIAL_JSON_BYTES){throw new InvalidArgumentException('Размер файла превышает 16 МиБ.');}
    if(str_starts_with($raw,"\xEF\xBB\xBF")){$raw=substr($raw,3);}
    try{$doc=json_decode($raw,false,64,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new InvalidArgumentException('Некорректный JSON: '.$e->getMessage());}
    if(!($doc instanceof stdClass)||($doc->format??null)!=='arzamas-materials'||($doc->version??null)!==1){throw new InvalidArgumentException('Ожидается формат arzamas-materials версии 1.');}
    $rows=material_json_list($doc->materials??null,MATERIAL_JSON_COUNT,'materials');$out=[];
    if(!$rows){throw new InvalidArgumentException('Файл не содержит материалов.');}
    foreach($rows as $r){
        $r=material_json_object($r,'material');
        if(array_diff(array_keys($r),['key','type','title','status','body','body_format','material_date','summary','fields','taxonomy','retained_taxonomy','longread'])){
            throw new InvalidArgumentException('Неизвестное свойство материала; изображения обложки пока не импортируются.');
        }
        $key=material_json_key($r['key']??null);
        if(isset($out[$key])){throw new InvalidArgumentException('Повтор ключа '.$key.'.');}
        $type=material_json_key($r['type']??null);
        $title=$r['title']??null;$body=$r['body']??null;$date=$r['material_date']??$today;
        $format=$r['body_format']??'html';$status=$r['status']??'draft';
        if(!is_string($title)||!is_string($body)||!is_string($date)||!valid_material_date($date)||
           !in_array($format,['html','text'],true)||!isset(material_statuses()[is_string($status)?$status:''])||
           !preg_match('/\A.{1,255}\z/us',trim($title))||strlen($body)>rich_limit()||str_contains($body,"\0")||str_contains($title,"\0")){
            throw new InvalidArgumentException('Проверьте заголовок, текст, формат и дату: '.$key);
        }
        // Imported HTML goes through exactly the same filter as the editor.
        $html=$format==='html'?rich_clean($body):null;
        $plain=$html===null?$body:rich_plain($html);
        $longread=array_key_exists('longread',$r)?longread_validate(material_json_object($r['longread'],'longread')):null;
        if($longread!==null){
            if(strlen($plain)>1000000){throw new InvalidArgumentException('Текст материала превышает 1 МБ: '.$key);}
            $html=$html??plain_to_rich($plain);
            $plain=longread_index_text($plain,$longread);
        }
        $data=['title'=>trim($title),'body'=>$plain,'summary'=>$r['summary']??'','material_date'=>$date,'status'=>'draft'];
        if($errors=validate_material($data)){throw new InvalidArgumentException($key.': '.implode(' ',$errors));}
        $fields=material_json_object($r['fields']??new stdClass(),'fields');$taxonomy=material_json_object($r['taxonomy']??new stdClass(),'taxonomy');
        $retained=material_json_object($r['retained_taxonomy']??new stdClass(),'retained_taxonomy');
        if(array_intersect_key($taxonomy,$retained)){throw new InvalidArgumentException('Словарь повторяется в обычной и сохранённой таксономии.');}
        foreach($fields as $name=>$value){material_json_key($name);}
        foreach($taxonomy+$retained as $name=>$paths){
            material_json_key($name);
            foreach(material_json_list($paths,5000,'термины') as $path){
                if(!material_json_list($path,64,'путь термина')){throw new InvalidArgumentException('Пустой путь термина.');}
                foreach($path as $part){if(!is_string($part)||!valid_label($part)){throw new InvalidArgumentException('Некорректное название термина.');}}
            }
        }
        $out[$key]=['key'=>$key,'type'=>$type,'data'=>$data,'html'=>$html,'longread'=>$longread,'fields'=>$fields,'taxonomy'=>$taxonomy,'requested_status'=>$status];
        if($retained){$out[$key]['retained_taxonomy']=$retained;}
    }
    return $out;
}

// Keep the version-1 format and limits of each container. Only the decoded rows
// are merged, before any database lookup, so references are independent of file order.
function material_json_batch(array $files,string $today): array
{
    if(!$files||count($files)>MATERIAL_JSON_BATCH_FILES){
        throw new InvalidArgumentException('Выберите от 1 до 10 JSON-файлов.');
    }
    $input=[];$sources=[];$reports=[];$totalBytes=0;
    foreach(array_values($files) as $i=>$file){
        $label='Файл №'.($i+1).' «'.$file['name'].'»';
        $totalBytes+=strlen($file['raw']);
        if($totalBytes>MATERIAL_JSON_BATCH_BYTES){throw new InvalidArgumentException('Общий размер пакета превышает 32 МиБ.');}
        try{$rows=material_json_decode($file['raw'],$today);}
        catch(InvalidArgumentException $e){throw new InvalidArgumentException($label.': '.$e->getMessage(),0,$e);}
        if(count($input)+count($rows)>MATERIAL_JSON_BATCH_COUNT){throw new InvalidArgumentException('В пакете не может быть более 5000 материалов.');}
        foreach($rows as $key=>$row){
            if(isset($input[$key])){
                throw new InvalidArgumentException('Повтор ключа '.$key.': '.$sources[$key].' и '.$label.'.');
            }
            $input[$key]=$row;$sources[$key]=$label;
        }
        $reports[]=['label'=>$label,'keys'=>array_keys($rows)];
    }
    return ['input'=>$input,'sources'=>$sources,'files'=>$reports];
}

// PHP may silently discard uploads above max_file_uploads. Compare the received
// list with the count sent by the picker; never plan a truncated batch.
function material_json_upload_list(mixed $upload,int $expected): array
{
    if(!is_array($upload)||$expected<1||$expected>MATERIAL_JSON_BATCH_FILES){
        throw new InvalidArgumentException('Выберите от 1 до 10 JSON-файлов.');
    }
    $columns=[];
    foreach(['name','error','tmp_name','size'] as $field){
        $value=$upload[$field]??null;
        $columns[$field]=is_array($value)?$value:[$value];
        if(!array_is_list($columns[$field])||count($columns[$field])!==$expected){
            throw new InvalidArgumentException('Получены не все выбранные файлы. Проверьте лимиты PHP и повторите загрузку.');
        }
    }
    $files=[];$total=0;
    for($i=0;$i<$expected;$i++){
        $name=$columns['name'][$i];$error=$columns['error'][$i];$tmp=$columns['tmp_name'][$i];$size=$columns['size'][$i];
        if(!is_string($name)||!is_int($error)||$error!==UPLOAD_ERR_OK||!is_string($tmp)||
            !is_int($size)||$size<1||$size>MATERIAL_JSON_BYTES){
            throw new InvalidArgumentException('Файл №'.($i+1).': ошибка загрузки или превышен лимит 16 МиБ. Проверьте лимиты PHP.');
        }
        $total+=$size;
        if($total>MATERIAL_JSON_BATCH_BYTES){throw new InvalidArgumentException('Общий размер пакета превышает 32 МиБ.');}
        $files[]=['name'=>$name,'tmp_name'=>$tmp,'size'=>$size];
    }
    return $files;
}

function material_json_batch_report(array $files,array $plan): array
{
    $report=[];
    foreach($files as $file){
        $new=0;$skipped=0;$fields=0;$terms=0;$references=0;
        foreach($file['keys'] as $key){
            $p=$plan['rows'][$key];
            if($p['existing']!==null){$skipped++;continue;}
            $new++;$fields+=count($p['values'])+count($p['refs']);
            $terms+=count($p['terms']);$references+=array_sum(array_map('count',$p['refs']));
        }
        $report[]=['label'=>$file['label'],'new'=>$new,'skipped'=>$skipped,'fields'=>$fields,'terms'=>$terms,'references'=>$references];
    }
    return $report;
}

function material_json_scalar(array $f,mixed $value): string
{
    if($value===null){$value='';}
    if(is_int($value)&&in_array($f['field_type'],['integer','decimal'],true)){$value=(string)$value;}
    if(is_bool($value)&&$f['field_type']==='boolean'){$value=$value?'1':'0';}
    if(!is_string($value)||str_contains($value,"\0")||preg_match('//u',$value)!==1||!valid_field_value($f,$value)){
        throw new InvalidArgumentException('Некорректное значение поля '.$f['machine_name'].'.');
    }
    return $value;
}
function material_json_reference_keys(array $f,mixed $value,bool $multiple): array
{
    if($value===null||$value===''){$value=[];}
    if(is_string($value)){$value=[$value];}
    $keys=material_json_list($value,100,'ссылки');
    if((!$multiple&&count($keys)>1)||($f['required_flag']&&!$keys)){throw new InvalidArgumentException('Неверное количество ссылок: '.$f['machine_name']);}
    foreach($keys as $key){material_json_key($key);}
    if(count(array_unique($keys))!==count($keys)){throw new InvalidArgumentException('Повтор ссылки: '.$f['machine_name']);}
    return $keys;
}
function material_json_term_path(array $terms,array $path): int
{
    $parent=0;
    foreach($path as $label){
        $matches=[];
        foreach($terms as $t){if((int)($t['parent_id']??0)===$parent&&$t['label']===$label){$matches[]=(int)$t['id'];}}
        if(count($matches)!==1){throw new InvalidArgumentException('Термин не найден или неоднозначен: '.implode(' / ',$path));}
        $parent=$matches[0];
    }
    return $parent;
}
function material_json_term_names(array $terms,int $id): array
{
    $byId=[];foreach($terms as $t){$byId[(int)$t['id']]=$t;}
    $path=[];$seen=[];
    while($id){
        if(!isset($byId[$id])||isset($seen[$id])||count($path)>=64){throw new InvalidArgumentException('Некорректная иерархия термина.');}
        $seen[$id]=true;$t=$byId[$id];array_unshift($path,$t['label']);$id=(int)($t['parent_id']??0);
    }
    return $path;
}

function material_json_plan(PDO $pdo,array $input,bool $lock=false,array $sources=[]): array
{
    $suffix=$lock?' FOR UPDATE':'';
    // Lock type rows first, consistently with ordinary material editing.
    $types=$pdo->query('SELECT * FROM cms_content_types ORDER BY id'.$suffix)->fetchAll();
    $byName=[];foreach($types as $t){$byName[$t['machine_name']]=$t;}
    $keyRows=$pdo->query('SELECT k.machine_name,k.material_id,mm.type_id FROM cms_material_keys k JOIN cms_material_type_map mm ON mm.material_id=k.material_id ORDER BY k.machine_name'.$suffix)->fetchAll();
    $keys=[];foreach($keyRows as $r){$keys[$r['machine_name']]=$r;}
    $plan=[];$new=0;$skipped=0;$references=0;$termsCount=0;$fieldCount=0;$titles=[];
    $titleQuery=$pdo->prepare('SELECT m.id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id WHERE mm.type_id=? AND m.title=?'.$suffix);
    $titleWeight=$pdo->prepare('SELECT HEX(WEIGHT_STRING(CONVERT(? USING utf8mb4) COLLATE utf8mb4_unicode_ci))');
    foreach($input as $key=>$r){
        try{
        $t=$byName[$r['type']]??null;
        if(!$t){throw new InvalidArgumentException('Тип не найден: '.$r['type']);}
        $typeId=(int)$t['id'];$existing=$keys[$key]??null;
        if($existing&&(int)$existing['type_id']!==$typeId){throw new InvalidArgumentException('Ключ уже принадлежит другому типу: '.$key);}
        if($existing){
            $skipped++;$plan[$key]=['existing'=>(int)$existing['material_id'],'type_id'=>$typeId,'values'=>[],'refs'=>[],'terms'=>[]];continue;
        }
        $title=$r['data']['title'];
        $titleQuery->execute([$typeId,$title]);$same=$titleQuery->fetchColumn();$titleQuery->closeCursor();
        if($same){throw new InvalidArgumentException('Уже есть материал с таким заголовком и типом: '.$title.'. Назначьте ему ключ '.$key.' в административной панели.');}
        // Match the title column's case/accent-insensitive collation even for
        // two new materials that are not yet present in the database.
        $titleWeight->execute([$title]);$weight=$titleWeight->fetchColumn();$titleWeight->closeCursor();
        if(isset($titles[$typeId][$weight])){
            $first=$titles[$typeId][$weight];
            throw new InvalidArgumentException('Повтор заголовка в пакете: '.$title.' ('.$first.(isset($sources[$first])?', '.$sources[$first]:'').').');
        }
        $titles[$typeId][$weight]=$key;
        $defs=common_field_exchange_definitions($typeId);$groups=taxonomy_groups($typeId);
        $fieldNames=array_column($defs,null,'machine_name');$groupNames=array_column($groups,null,'machine_name');
        if($unknown=array_diff(array_keys($r['fields']),array_keys($fieldNames))){throw new InvalidArgumentException($key.': неизвестные поля '.implode(', ',$unknown));}
        if($unknown=array_diff(array_keys($r['taxonomy']),array_keys($groupNames))){throw new InvalidArgumentException($key.': словари не подключены: '.implode(', ',$unknown));}
        $values=[];$refs=[];$termIds=[];
        foreach($defs as $f){
            $name=$f['machine_name'];$fid=(int)$f['id'];$value=$r['fields'][$name]??null;
            if($f['field_type']==='term_reference'){
                if($value===null||$value===''){if($f['required_flag']){throw new InvalidArgumentException('Заполните поле '.$name.'.');}continue;}
                $path=material_json_list($value,64,'путь термина');
                if(!$path){throw new InvalidArgumentException('Пустой путь термина.');}
                foreach($path as $part){if(!is_string($part)||!valid_label($part)){throw new InvalidArgumentException('Некорректное название термина.');}}
                $v=field_term_vocabulary($f);if(!$v){throw new InvalidArgumentException('Словарь не найден.');}
                $values[$fid]=(string)material_json_term_path(vocabulary_terms((int)$v['id']),$path);continue;
            }
            if($f['field_type']!=='entity_reference'){
                $v=material_json_scalar($f,$value);if($v!==''){$values[$fid]=$v;}continue;
            }
            $settings=reference_settings($fid);
            if(!$settings){throw new InvalidArgumentException('Отсутствуют настройки связи '.$name);}
            $targetType=(int)$settings['target_type_id'];
            foreach(material_json_reference_keys($f,$value,(bool)$settings['multiple_flag']) as $target){
                if($target===$key){throw new InvalidArgumentException('Ссылка материала на себя: '.$key);}
                $targetRow=$keys[$target]??null;
                $targetInput=$input[$target]??null;
                if(!$targetRow&&!$targetInput){throw new InvalidArgumentException('Не найден связанный материал '.$target.' для '.$key.'. Загрузите его в том же пакете или заранее.');}
                $actual=$targetRow?(int)$targetRow['type_id']:(int)($byName[$targetInput['type']]['id']??0);
                if($actual!==$targetType){throw new InvalidArgumentException('Неверный тип связанного материала '.$target.' для '.$name);}
                $refs[$fid][]=$target;$references++;
            }
        }
        foreach($r['taxonomy'] as $name=>$paths){
            foreach($paths as $path){$id=material_json_term_path($groupNames[$name]['terms'],$path);$termIds[$id]=$id;}
        }
        $retainedIds=[];$retainedGroups=[];
        if(!empty($r['retained_taxonomy'])){
            $allVocab=array_column(vocabularies(),null,'machine_name');
            foreach($r['retained_taxonomy'] as $name=>$paths){
                $v=$allVocab[$name]??null;
                if(!$v){throw new InvalidArgumentException('Словарь сохранённых рубрик не найден: '.$name);}
                $tree=taxonomy_tree(vocabulary_terms((int)$v['id']));
                $retainedGroups[$name]=[$v,$tree];
                foreach($paths as $path){
                    $tid=material_json_term_path($tree,$path);
                    // When attached on the destination site, the normal dependency checks apply.
                    if(isset($groupNames[$name])){$termIds[$tid]=$tid;}
                    else{$retainedIds[$tid]=$tid;}
                }
            }
        }
        $termIds=validated_term_ids($groups,array_values($termIds));
        $imageBytes=0;foreach($defs as $definition){if($definition['field_type']==='image'){$imageBytes+=strlen($values[(int)$definition['id']]??'');}}
        if($imageBytes>4200000){throw new InvalidArgumentException('Общий объём дополнительных изображений превышает 3 МБ.');}
        $new++;$termsCount+=count($termIds)+count($retainedIds);$fieldCount+=count($values)+count($refs);
        $plan[$key]=['existing'=>null,'type_id'=>$typeId,'values'=>$values,'refs'=>$refs,'terms'=>array_values($termIds),
            'definitions'=>$defs,'groups'=>$groups,'retained_terms'=>array_values($retainedIds),'retained_groups'=>$retainedGroups];
        }catch(InvalidArgumentException $e){
            if(!isset($sources[$key])){throw $e;}
            throw new InvalidArgumentException($sources[$key].', материал '.$key.': '.$e->getMessage(),0,$e);
        }
    }
    $hash=hash('sha256',serialize([$input,$plan,$keys]));
    return ['rows'=>$plan,'keys'=>$keys,'hash'=>$hash,'new'=>$new,'skipped'=>$skipped,'references'=>$references,'terms'=>$termsCount,'fields'=>$fieldCount];
}

function material_json_preview(PDO $pdo,array $input,array $sources=[]): array
{
    $pdo->beginTransaction();
    try{$plan=material_json_plan($pdo,$input,false,$sources);$pdo->commit();return $plan;}
    catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function material_json_apply(PDO $pdo,array $input,string $expected,int $author,array $sources=[]): array
{
    $createdImages=[];
    $pdo->beginTransaction();
    try{
        $plan=material_json_plan($pdo,$input,true,$sources);
        if(!hash_equals($expected,$plan['hash'])){throw new InvalidArgumentException('Данные изменились после предпросмотра. Загрузите файл снова.');}
        $actor=current_user();
        if(!$actor||!is_superadmin($actor)||(int)$actor['id']!==$author){throw new InvalidArgumentException('Нет разрешения на импорт.');}
        $ids=[];foreach($plan['keys'] as $key=>$r){$ids[$key]=(int)$r['material_id'];}
        $map=$pdo->prepare('INSERT INTO cms_material_type_map(material_id,type_id) VALUES(?,?)');
        $keyInsert=$pdo->prepare('INSERT INTO cms_material_keys(material_id,machine_name) VALUES(?,?)');
        // All rows and keys are created before inserting any cross-references.
        foreach($input as $key=>$r){
            $p=$plan['rows'][$key];if($p['existing']!==null){continue;}
            $media=[];
            foreach($r['media']??[] as $slot=>$image){$media[$slot]=image_store_raster($image);$createdImages[]=$media[$slot];}
            $id=material_save(0,$r['data'],$media['main']??null,$author);$ids[$key]=$id;
            if(isset($media['sidebar'])){material_sidebar_save($pdo,$id,$media['sidebar']);}
            $map->execute([$id,$p['type_id']]);$keyInsert->execute([$id,$key]);
            if($r['html']!==null){rich_save($pdo,$id,$r['html'],$r['longread']??null);}
        }
        $insert=$pdo->prepare('INSERT INTO cms_field_values(material_id,field_id,field_value) VALUES(?,?,?)');
        foreach($input as $key=>$r){
            $p=$plan['rows'][$key];if($p['existing']!==null){continue;}
            $id=$ids[$key];$values=$p['values'];
            foreach($p['refs'] as $fid=>$targets){$values[$fid]=array_map(static fn($k)=>$ids[$k],$targets);}
            [$checked,$errors]=submitted_fields(common_field_exchange_definitions($p['type_id']),$values,$id);
            if($errors){throw new InvalidArgumentException((isset($sources[$key])?$sources[$key].': ':'').$key.': '.implode(' ',$errors));}
            foreach($checked as $fid=>$value){if(is_string($value)&&$value!==''){$insert->execute([$id,$fid,$value]);}}
            save_material_references($pdo,$id,common_field_exchange_definitions($p['type_id']),$checked);
            save_material_terms($pdo,$id,$p['type_id'],$p['terms']);
            $retain=$pdo->prepare('INSERT INTO cms_material_terms(material_id,term_id) VALUES(?,?)');
            foreach($p['retained_terms']??[] as $tid){$retain->execute([$id,$tid]);}
        }
        $pdo->commit();return $plan;
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();foreach($createdImages as $name){remove_image($name);}}throw $e;}
}

function material_exchange_key(int $id): ?string
{
    $q=database()->prepare('SELECT machine_name FROM cms_material_keys WHERE material_id=?');$q->execute([$id]);
    $v=$q->fetchColumn();return $v===false?null:(string)$v;
}
function material_assign_key(int $id,string $key): void
{
    material_json_key($key);$pdo=database();$pdo->beginTransaction();
    try{
        $type=content_type_for_material($id);
        if(!$type){throw new InvalidArgumentException('Материал не найден.');}
        $q=$pdo->prepare('SELECT id FROM cms_content_types WHERE id=? FOR UPDATE');$q->execute([$type['id']]);$q->fetchColumn();$q->closeCursor();
        $q=$pdo->prepare('SELECT id FROM cms_materials WHERE id=? FOR UPDATE');$q->execute([$id]);$found=$q->fetchColumn();$q->closeCursor();
        if(!$found||material_exchange_key($id)){throw new InvalidArgumentException('Материал удалён или уже имеет постоянный ключ.');}
        $pdo->prepare('INSERT INTO cms_material_keys(material_id,machine_name) VALUES(?,?)')->execute([$id,$key]);
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
// Select by IDs, type, or the complete catalog. Missing keys are persisted
// once, inside the same transaction, including referenced materials.
function material_export(PDO $pdo,?array $ids,?int $type,string $mode,string $base=''): array
{
    if(!in_array($mode,['none','links','zip'],true)){throw new InvalidArgumentException('Неизвестный формат экспорта.');}
    if($mode==='links'&&$base===''){throw new InvalidArgumentException('Укажите публичный адрес исходного сайта для ссылок на изображения.');}
    $pdo->beginTransaction();$tmp=null;$zip=null;
    try{
        $pdo->query('SELECT id FROM cms_content_types ORDER BY id FOR UPDATE')->fetchAll();
        $keys=$pdo->query('SELECT material_id,machine_name FROM cms_material_keys FOR UPDATE')->fetchAll(PDO::FETCH_KEY_PAIR);
        $known=array_fill_keys(array_values($keys),true);
        $insert=$pdo->prepare('INSERT INTO cms_material_keys(material_id,machine_name) VALUES(?,?)');
        $ensure=function(int $id)use(&$keys,&$known,$insert):string{
            if(!isset($keys[$id])){
                do{$key='material_'.bin2hex(random_bytes(16));}while(isset($known[$key]));
                $insert->execute([$id,$key]);$keys[$id]=$key;$known[$key]=true;
            }
            return $keys[$id];
        };
        $where='';$params=[];
        if($ids!==null){
            if(!$ids||count($ids)>MATERIAL_JSON_COUNT){throw new InvalidArgumentException('Выберите от 1 до 5000 материалов.');}
            $where=' WHERE m.id IN ('.implode(',',array_fill(0,count($ids),'?')).')';$params=$ids;
        }elseif($type!==null){$where=' WHERE t.id=?';$params=[$type];}
        $q=$pdo->prepare('SELECT m.*,t.machine_name AS type_name,t.id AS type_id FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id'.$where.' ORDER BY m.id LIMIT '.(MATERIAL_JSON_COUNT+1).' FOR UPDATE');
        $q->execute($params);$rows=$q->fetchAll();
        if(!$rows||count($rows)>MATERIAL_JSON_COUNT||($ids!==null&&count($rows)!==count($ids))){throw new InvalidArgumentException('Выборка пуста, изменилась или превышает 5000 материалов.');}
        if($mode==='zip'){
            if(!class_exists('ZipArchive')){throw new InvalidArgumentException('Включите расширение PHP ZIP.');}
            $tmp=tempnam(sys_get_temp_dir(),'arz-media-');
            if($tmp===false){throw new RuntimeException('Не удалось создать временный файл.');}
            $zip=new ZipArchive();
            if($zip->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){$zip=null;throw new RuntimeException('Не удалось создать ZIP.');}
        }
        $out=[];$mediaBytes=0;
        foreach($rows as $r){
            $id=(int)$r['id'];$key=$ensure($id);$values=field_values($id);$fields=[];$fieldImageLinks=[];
            foreach(common_field_exchange_definitions((int)$r['type_id']) as $f){
                $fid=(int)$f['id'];if(!array_key_exists($fid,$values)){continue;}
                if($f['field_type']==='entity_reference'){
                    $ref=[];foreach($values[$fid] as $target){$ref[]=$ensure((int)$target);}
                    $fields[$f['machine_name']]=$ref;
                }elseif($f['field_type']==='term_reference'){
                    $v=field_term_vocabulary($f);if(!$v){throw new InvalidArgumentException('Словарь не найден.');}
                    $fields[$f['machine_name']]=material_json_term_names(vocabulary_terms((int)$v['id']),(int)$values[$fid]);
                }elseif($f['field_type']==='image'){
                    if($mode==='zip'){$fields[$f['machine_name']]=$values[$fid];}
                    elseif($f['required_flag']){throw new InvalidArgumentException('Обязательное поле изображения «'.$f['label'].'»: выберите полный ZIP для переноса материала.');}
                    elseif($mode==='links'&&$f['public_flag']&&$r['status']==='published'){$fieldImageLinks[]='<p><a href="'.e($base.'image.php?id='.$id.'&slot=field&field='.$fid).'">'.e($f['label']).'</a></p>';}
                }else{$fields[$f['machine_name']]=$values[$fid];}
            }
            $taxonomy=[];$retainedTaxonomy=[];$selected=array_fill_keys(material_term_ids($id),true);
            foreach(taxonomy_groups((int)$r['type_id']) as $g){
                foreach($g['terms'] as $term){if(isset($selected[(int)$term['id']])){$taxonomy[$g['machine_name']][]=material_json_term_names($g['terms'],(int)$term['id']);unset($selected[(int)$term['id']]);}}
            }
            // Detached assignments remain real links. Export separately from active taxonomy
            // so an administrative import can restore them without attaching the vocabulary.
            if($selected){
                $retained=[];
                foreach(material_terms($id) as $term){if(isset($selected[(int)$term['id']])){$retained[(int)$term['vocabulary_id']]=true;}}
                foreach(array_keys($retained) as $vid){
                    $v=vocabulary($vid);$tree=taxonomy_tree(vocabulary_terms($vid));
                    foreach($tree as $term){if(isset($selected[(int)$term['id']])){$retainedTaxonomy[$v['machine_name']][]=material_json_term_names($tree,(int)$term['id']);unset($selected[(int)$term['id']]);}}
                }
            }
            if($selected){throw new InvalidArgumentException('Не удалось экспортировать часть терминов: '.$r['title']);}
            $record=rich_record($id);$html=$record['html']??null;
            if($html!==null){$html=material_exchange_html($html,$mode,$base,$id);}
            if($fieldImageLinks){$html=($html??plain_to_rich($r['body'])).implode('',$fieldImageLinks);}
            if($mode!=='none'){
                foreach(['main'=>$r['image_name'],'sidebar'=>material_sidebar_image($id)] as $slot=>$name){
                    if(!$name){continue;}
                    if($mode==='links'){
                        $html=($html??plain_to_rich($r['body'])).'<p><a href="'.e($base.'image.php?id='.$id.'&slot='.$slot).'">'.($slot==='main'?'Обложка материала':'Боковое изображение').'</a></p>';
                    }else{
                        $path=image_path($name);$size=$path&&is_file($path)?filesize($path):false;
                        if(!$size||$size>MATERIAL_MEDIA_FILE||($mediaBytes+=$size)>MATERIAL_MEDIA_BYTES){throw new InvalidArgumentException('Изображение отсутствует или превышен лимит ZIP: '.$r['title']);}
                        $raw=file_get_contents($path,false,null,0,MATERIAL_MEDIA_FILE+1);
                        if($raw===false||strlen($raw)!==$size){throw new InvalidArgumentException('Не удалось прочитать изображение: '.$r['title']);}
                        $ext=pathinfo($name,PATHINFO_EXTENSION);material_exchange_raster($raw,$ext);
                        if(!$zip->addFromString('images/'.$key.'-'.$slot.'.'.$ext,$raw)){throw new RuntimeException('Не удалось записать ZIP.');}
                    }
                }
            }
            $out[]=['key'=>$key,'type'=>$r['type_name'],'title'=>$r['title'],'status'=>$r['status'],'material_date'=>$r['material_date'],
                'summary'=>$r['summary']??'','body'=>$html??$r['body'],'body_format'=>$html===null?'text':'html','fields'=>(object)$fields,'taxonomy'=>(object)$taxonomy];
            if($retainedTaxonomy){$out[array_key_last($out)]['retained_taxonomy']=(object)$retainedTaxonomy;}
            if(($record['longread']??null)!==null){$out[array_key_last($out)]['longread']=$record['longread'];}
        }
        $json=json_encode(['format'=>'arzamas-materials','version'=>1,'materials'=>$out],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";
        material_json_decode($json,date('Y-m-d'));
        if($zip!==null){
            if(!$zip->addFromString('materials.json',$json)||!$zip->close()){throw new RuntimeException('Не удалось завершить ZIP.');}
            $zip=null;
        }
        $pdo->commit();return ['json'=>$json,'zip'=>$tmp,'count'=>count($out)];
    }catch(Throwable $e){
        if($zip!==null){try{$zip->close();}catch(Throwable $ignored){}}
        if(is_string($tmp)){@unlink($tmp);}
        if($pdo->inTransaction()){$pdo->rollBack();}throw $e;
    }
}
function material_json_export(PDO $pdo,?int $only=null): string
{
    return material_export($pdo,$only===null?null:[$only],null,'none')['json'];
}

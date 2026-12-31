<?php
declare(strict_types=1);

// Membership uses common keys. Values and permissions stay with local fields.
function field_sets(array $settings, ?int $type=null): array
{
    $sets=[];
    foreach($settings as $name=>$json){
        if(!str_starts_with($name,'field_set_')||!common_field_key($key=substr($name,10))){continue;}
        $set=json_decode($json,true);
        if(!is_array($set)||!isset($set['fields'],$set['types'])){continue;}
        if($type!==null){
            if(!isset($set['types'][$type])){continue;}
            $changes=$set['types'][$type];
            $set['fields']=array_diff_key(array_replace($set['fields'],$changes['order']),$changes['omit']);
            asort($set['fields'],SORT_NUMERIC);
        }
        $sets[$key]=$set;
    }
    ksort($sets);
    return $sets;
}

function field_set_number(mixed $raw): int
{
    $n=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
    if($n===false){throw new InvalidArgumentException('Порядок должен быть целым числом от −10000 до 10000.');}
    return $n;
}

function field_set_check(array $set,array $catalog): void
{
    if(!is_string($set['label']??null)||trim($set['label'])===''||mb_strlen($set['label'])>150
        ||!is_string($set['region']??null)||!isset(region_registry()[$set['region']])||!is_bool($set['show_title']??null)
        ||empty($set['fields'])||!is_array($set['fields'])||!is_array($set['types']??null)){
        throw new InvalidArgumentException('Укажите название, место и хотя бы одно поле набора.');
    }
    field_set_number($set['weight']??null);
    foreach($set['fields'] as $key=>$weight){
        if(!isset($catalog[$key])||$catalog[$key]['conflict']){throw new InvalidArgumentException('Общее поле отсутствует или несовместимо. Обновите состав набора.');}
        field_set_number($weight);
    }
    foreach($set['types'] as $tid=>$change){
        if(!is_int($tid)||!is_array($change['order']??null)||!is_array($change['omit']??null)
            ||array_diff_key($change['order']+$change['omit'],$set['fields'])){
            throw new InvalidArgumentException('Проверьте исключения для типа.');
        }
        foreach($change['order'] as $weight){field_set_number($weight);}
    }
}

function field_set_revision(): string
{
    return hash('sha256',serialize([field_sets(site_settings()),content_types(),common_field_catalog(),field_registry_rows()]));
}

// Keep track only of connections made by sets. A pre-existing connection
// survives unlinking. Two sets may share the same physical connection.
function field_set_commit(PDO $db,string $key,?array $set,array $promote,string $revision): void
{
    if(!common_field_key($key)){throw new InvalidArgumentException('Неверный ключ набора.');}
    $db->beginTransaction();
    try{
        field_structure_lock($db);
        if(!hash_equals(field_set_revision(),$revision)){throw new InvalidArgumentException('Состав полей или наборов изменился. Откройте форму заново.');}
        $settings=site_settings();
        $all=field_sets($settings);
        $old=$all[$key]??null;
        $catalog=common_field_catalog();
        $name='field_set_'.$key;
        if($set===null){
            $db->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$name]);
            unset($all[$key]);
            // Remove only this set's overrides, preserving other placements.
            foreach($settings as $setting=>$value){
                if(!str_starts_with($setting,'field_elements_layout_material_')){continue;}
                $cfg=json_decode($value,true);
                if(!isset($cfg['g_'.$key])){continue;}
                unset($cfg['g_'.$key]);
                if($cfg){theme_setting_set($db,$setting,json_encode($cfg,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
                else{$db->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$setting]);}
            }
        }else{
            foreach($promote as $id=>$weight){
                $shared=common_field_promote_locked($db,(int)$id);
                $set['fields'][$shared]=field_set_number($weight);
            }
            if($promote){$catalog=common_field_catalog();}
            field_set_check($set,$catalog);
            foreach($all as $k=>$other){
                if($k!==$key&&mb_strtolower($other['label'])===mb_strtolower($set['label'])){
                    throw new InvalidArgumentException('Набор с таким названием уже существует.');
                }
            }
            asort($set['fields'],SORT_NUMERIC);
            $set['options']=block_library_style_normalize($set['options']);
            $json=json_encode($set,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if(strlen($json)>60000){throw new InvalidArgumentException('Слишком большой набор. Разделите его на два.');}
            theme_setting_set($db,$name,$json);
            $all[$key]=$set;
        }
        foreach(array_keys(($old['types']??[])+($set['types']??[])) as $tid){
            $wanted=[];
            foreach($all as $other){
                if(isset($other['types'][$tid])){$wanted+=array_diff_key($other['fields'],$other['types'][$tid]['omit']);}
            }
            foreach(($old['fields']??[])+($set['fields']??[]) as $shared=>$_){
                $f=$catalog[$shared]['attachments'][$tid]??null;
                if(!isset($wanted[$shared])){
                    if($f&&isset($settings['set_owned_'.$f['id']])){
                        field_attachment_save($db,(int)$f['id'],false);
                        $db->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['set_owned_'.$f['id']]);
                    }
                }elseif(isset($set['types'][$tid],$set['fields'][$shared])&&!isset($set['types'][$tid]['omit'][$shared])&&empty($f['attached'])
                    &&(!isset($old['types'][$tid],$old['fields'][$shared])||isset($old['types'][$tid]['omit'][$shared])||!$f)){
                    $id=common_field_attach_locked($db,$shared,$catalog[$shared]['definition'],$tid);
                    theme_setting_set($db,'set_owned_'.$id,'1');
                }
            }
        }
        $db->commit();
    }catch(Throwable $e){$db->rollBack();throw $e;}
}

function field_set_groups(array $sets,array $definitions,array $settings): array
{
    $lookup=[];
    foreach($definitions as $f){$lookup[field_shared_key($settings,(int)$f['id'])]=$f;}
    $groups=[];
    foreach($sets as $key=>$set){
        foreach($set['fields'] as $shared=>$_){
            if(isset($lookup[$shared])){
                $groups[$key][$shared]=$lookup[$shared];
                unset($lookup[$shared]);
            }
        }
    }
    return $groups;
}

function field_set_hidden(array $settings,int $id): array
{
    $hidden=json_decode($settings['set_hidden_'.$id]??'[]',true);
    return is_array($hidden)?$hidden:[];
}

function field_set_visibility(PDO $db,int $id,array $definitions,array $settings,int $type,array $visible): void
{
    $hidden=field_set_hidden($settings,$id);
    foreach(field_set_groups(field_sets($settings,$type),$definitions,$settings) as $group){
        foreach($group as $key=>$f){
            if(!$f['public_flag']){continue;}
            if(isset($visible[$key])){unset($hidden[$key]);}else{$hidden[$key]=true;}
        }
    }
    // After removing a set, a previously hidden standalone value must
    // remain hidden until the editor explicitly restores it.
    foreach($definitions as $f){
        $key=field_shared_key($settings,(int)$f['id']);
        if($f['public_flag']&&isset($visible[$key])){unset($hidden[$key]);}
    }
    if($hidden){
        $json=json_encode($hidden,JSON_THROW_ON_ERROR);
        if(strlen($json)>60000){throw new InvalidArgumentException('Превышен размер настроек видимости полей.');}
        theme_setting_set($db,'set_hidden_'.$id,$json);
    }
    elseif(isset($settings['set_hidden_'.$id])){$db->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['set_hidden_'.$id]);}
}

function field_set_editor(array $definitions,array $values,int $id,int $type,array $settings): void
{
    $sets=field_sets($settings,$type);
    $hidden=field_set_hidden($settings,$id);
    $done=[];
    foreach(field_set_groups($sets,$definitions,$settings) as $key=>$group){
        echo '<details class="panel" open><summary><strong>'.e($sets[$key]['label']).'</strong></summary>';
        foreach($group as $shared=>$field){
            $fid=$field['id'];$done[$fid]=true;
            render_custom_field($field,$values[$fid]??'',$id);
            if($field['public_flag']){
                $checked=isset($_POST['sets_complete'])?isset($_POST['set_visible'][$shared]):!isset($hidden[$shared]);
                echo '<label class="checkbox-label"><input type="checkbox" name="set_visible['.e($shared).']" value="1"'.($checked?' checked':'').'> Показывать поле «'.e($field['label']).'» на странице материала</label>';
            }
        }
        echo '</details>';
    }
    foreach($definitions as $field){
        if(isset($done[$field['id']])){continue;}
        render_custom_field($field,$values[$field['id']]??'',$id);
        $shared=field_shared_key($settings,(int)$field['id']);
        if($field['public_flag']&&isset($hidden[$shared])){
            echo '<label class="checkbox-label"><input type="checkbox" name="set_visible['.e($shared).']" value="1"> Снова показывать поле «'.e($field['label']).'» на странице материала</label>';
        }
    }
    echo '<input type="hidden" name="sets_complete" value="1">';
}

// Portable exchange contains definitions of membership only, never values.
function field_set_export(array $set,array $catalog,array $types): string
{
    $names=array_column($types,'machine_name','id');
    $fields=[];
    foreach($set['fields'] as $key=>$weight){
        $d=$catalog[$key]['definition'];
        $fields[$key]=['name'=>$d['machine_name'],'kind'=>$d['field_type']];
    }
    $targets=[];
    foreach($set['types'] as $id=>$change){if(isset($names[$id])){$targets[$names[$id]]=$change;}}
    $set['types']=$targets;
    return json_encode(['format'=>'arzamas.field-set.1','references'=>$fields,'set'=>$set],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE);
}
function field_set_import(string $json,array $catalog,array $types): array
{
    $doc=json_decode($json,true,12);
    $raw=$doc['set']??null;
    $error=new InvalidArgumentException('Проверьте формат JSON набора и наличие соответствующих общих полей.');
    if(($doc['format']??null)!=='arzamas.field-set.1'||!is_array($raw)||!is_array($raw['fields']??null)||!is_array($raw['types']??null)){throw $error;}
    $mapping=[];
    foreach($raw['fields'] as $key=>$weight){
        $ref=$doc['references'][$key]??[];
        foreach($catalog as $local=>$entry){
            $d=$entry['definition'];
            if(($ref['name']??null)===$d['machine_name']&&($ref['kind']??null)===$d['field_type']){$mapping[$key]=$local;break;}
        }
        if(!isset($mapping[$key])){throw $error;}
    }
    if(count(array_unique($mapping))!==count($mapping)){throw $error;}
    $map=static function(mixed $rows,bool $omit=false)use($mapping,$error):array{
        if(!is_array($rows)||array_diff_key($rows,$mapping)){throw $error;}
        $out=[];
        foreach($rows as $k=>$v){$out[$mapping[$k]]=$omit?true:field_set_number($v);}
        return $out;
    };
    $set=['label'=>$raw['label']??null,'region'=>$raw['region']??null,'weight'=>field_set_number($raw['weight']??null),
        'show_title'=>$raw['show_title']??null,'options'=>block_library_style_normalize($raw['options']??[]),
        'fields'=>$map($raw['fields']),'types'=>[]];
    $ids=array_column($types,'id','machine_name');
    foreach($raw['types'] as $name=>$change){
        if(!isset($ids[$name])){throw new InvalidArgumentException('Не найден тип материала «'.$name.'». Сначала перенесите структуру типов.');}
        $set['types'][(int)$ids[$name]]=['order'=>$map($change['order']??[]),'omit'=>$map($change['omit']??[],true)];
    }
    field_set_check($set,$catalog);
    return $set;
}

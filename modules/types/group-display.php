<?php
declare(strict_types=1);

// A group's selection is not a public-access permission.
function type_group_standard_defaults(array $settings,int $typeId): array
{
    $metadata=type_metadata_options($settings,$typeId);
    return ['title'=>true,'summary'=>true,'body'=>true,'toc'=>false,'image_name'=>true,'sidebar_image'=>true,
        'author_id'=>false,'material_date'=>$metadata['show_date'],'updated_at'=>false,'status'=>false,'type_label'=>$metadata['show_type']];
}
function type_group_standard_config(array $settings,int $typeId): ?array
{
    $raw=$settings['type_group_standard_'.$typeId]??null;
    if(!is_string($raw)){return null;}
    try{return type_group_standard_normalize(json_decode($raw,true,8,JSON_THROW_ON_ERROR));}
    catch(InvalidArgumentException|JsonException $e){return null;}
}
function type_group_standard_normalize(mixed $chosen): array
{
    if(!is_array($chosen)||!array_is_list($chosen)){throw new InvalidArgumentException('Некорректный список стандартных полей.');}
    $keys=array_keys(type_group_standard_defaults([],0));
    foreach($chosen as $key){if(!is_string($key)||!in_array($key,$keys,true)){throw new InvalidArgumentException('Неизвестное стандартное поле.');}}
    return array_values(array_intersect($keys,$chosen));
}
function type_group_standard_options(array $settings,int $typeId): array
{
    $defaults=type_group_standard_defaults($settings,$typeId);
    $chosen=type_group_standard_config($settings,$typeId);
    if($chosen===null){return $defaults;}
    return array_map(static fn($key)=>in_array($key,$chosen,true),array_combine(array_keys($defaults),array_keys($defaults)));
}
// The retired image slot remains readable for old records and JSON imports.
// Saving the visible group fields must not silently change its previous visibility.
function type_group_standard_form_selection(array $settings,int $typeId,mixed $chosen,bool $hasLegacyImages=false): array
{
    $selected=array_values(array_diff(type_group_standard_normalize($chosen),['sidebar_image']));
    $previous=type_group_standard_config($settings,$typeId);
    if($previous===null?$hasLegacyImages:in_array('sidebar_image',$previous,true)){$selected[]='sidebar_image';}
    return type_group_standard_normalize($selected);
}
function type_group_standard_save(PDO $pdo,int $typeId,array $chosen): void
{
    $chosen=type_group_standard_normalize($chosen);
    theme_setting_set($pdo,'type_group_standard_'.$typeId,json_encode($chosen,JSON_THROW_ON_ERROR));
    type_metadata_save($pdo,$typeId,in_array('type_label',$chosen,true),in_array('material_date',$chosen,true));
}
function field_group_included(array $settings,int $fieldId): bool
{
    return ($settings['field_group_hidden_'.$fieldId]??'0')!=='1';
}
function field_group_save(PDO $pdo,int $fieldId,bool $included): void
{
    if($included){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['field_group_hidden_'.$fieldId]);}
    else{theme_setting_set($pdo,'field_group_hidden_'.$fieldId,'1');}
}
function field_group_filter(array $fields,array $settings): array
{
    return array_values(array_filter($fields,static fn($field)=>field_group_included($settings,(int)$field['id'])));
}
// IDs claimed by rendered independent blocks are excluded only for this page.
function field_exclude_placed(array $fields,array $placedIds): array
{
    return array_values(array_filter($fields,static fn($field)=>!isset($placedIds[(int)$field['id']])));
}
function type_group_public_ids(array $fields): array
{
    return array_values(array_map(static fn($field)=>(int)$field['id'],array_filter($fields,static fn($field)=>!empty($field['public_flag']))));
}
function type_group_selection(array $fields,mixed $chosen,string $revision): array
{
    $ids=type_group_public_ids($fields);sort($ids);
    if(!hash_equals(hash('sha256',json_encode($ids,JSON_THROW_ON_ERROR)),$revision)||!is_array($chosen)||!array_is_list($chosen)){
        throw new InvalidArgumentException('Состав публичных полей изменился. Откройте настройки заново.');
    }
    $selected=[];
    foreach($chosen as $id){
        if(!is_string($id)||!preg_match('/\A[1-9][0-9]*\z/D',$id)||!in_array((int)$id,$ids,true)||(string)(int)$id!==$id){throw new InvalidArgumentException('Выбрано недоступное поле.');}
        $selected[(int)$id]=true;
    }
    return array_combine($ids,array_map(static fn($id)=>isset($selected[$id]),$ids));
}

// Standard fields newly selected in the common group must not duplicate
// independently placed blocks. Existing groups without explicit settings stay unchanged.
function type_group_standard_block_kinds(array $settings,int $typeId,array $placed,bool $fullLayout): array
{
    if(!$fullLayout||type_group_standard_config($settings,$typeId)===null){return [];}
    $options=type_group_standard_options($settings,$typeId);
    $map=['title'=>'material_title','summary'=>'material_summary','body'=>'material_text','toc'=>'material_toc','image_name'=>'material_image',
        'sidebar_image'=>'material_sidebar_image','author_id'=>'material_author','material_date'=>'material_date',
        'updated_at'=>'material_updated','status'=>'material_status','type_label'=>'material_type_label'];
    $out=[];
    foreach($map as $key=>$kind){
        if(!$options[$key]||in_array($kind,$placed,true)){continue;}
        if($key==='toc'&&!$options['body']&&!in_array('material_text',$placed,true)){continue;}
        if(in_array($key,['type_label','material_date'],true)&&in_array('material_metadata',$placed,true)){continue;}
        $out[]=$kind;
    }
    return $out;
}

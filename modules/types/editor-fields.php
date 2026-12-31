<?php
declare(strict_types=1);

// Visibility in the material editor only. Public display and field attachment are independent.
function type_editor_optional_standard(): array
{
    return ['summary'=>'Анонс','body'=>'Основной текст','image_name'=>'Основное изображение','sidebar_image'=>'Прежнее дополнительное изображение'];
}
function type_editor_standard_normalize(mixed $hidden): array
{
    if(!is_array($hidden)||!array_is_list($hidden)){throw new InvalidArgumentException('Некорректный список скрытых стандартных полей.');}
    $keys=array_keys(type_editor_optional_standard());
    foreach($hidden as $key){
        if(!is_string($key)||!in_array($key,$keys,true)){throw new InvalidArgumentException('Это стандартное поле нельзя скрыть в редакторе.');}
    }
    return array_values(array_intersect($keys,$hidden));
}
function type_editor_hidden_standard(array $settings,int $typeId): array
{
    $raw=$settings['type_editor_hidden_'.$typeId]??'[]';
    return type_editor_standard_normalize(json_decode($raw,true,8,JSON_THROW_ON_ERROR));
}
function type_editor_standard_save(PDO $pdo,int $typeId,array $hidden): void
{
    $hidden=type_editor_standard_normalize($hidden);
    $key='type_editor_hidden_'.$typeId;
    if(!$hidden){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    else{theme_setting_set($pdo,$key,json_encode($hidden,JSON_THROW_ON_ERROR));}
}
function field_editor_visible(array $settings,array $field): bool
{
    // Mandatory fields must remain fillable; including after a change of required_flag.
    return !empty($field['required_flag'])||($settings['field_editor_hidden_'.(int)$field['id']]??'0')!=='1';
}
function field_editor_save(PDO $pdo,int $fieldId,bool $visible): void
{
    $key='field_editor_hidden_'.$fieldId;
    if($visible){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    else{theme_setting_set($pdo,$key,'1');}
}
function editor_visible_fields(array $definitions,array $settings): array
{
    return array_values(array_filter($definitions,static fn($f)=>field_editor_visible($settings,$f)));
}
function editor_form_revision(array $definitions,array $settings,int $typeId): string
{
    $standard=type_editor_hidden_standard($settings,$typeId);
    $visible=editor_visible_fields($definitions,$settings);
    $sets=field_sets($settings,$typeId);
    if($sets){return hash('sha256',serialize([$definitions,$standard,array_column($visible,'id'),$sets]));}
    // Preserve the previous revision for forms without hidden fields.
    return !$standard&&$visible===$definitions?field_form_revision($definitions):
        hash('sha256',serialize([$definitions,$standard,array_column($visible,'id')]));
}
function editor_settings_selection(array $definitions,mixed $selected): array
{
    if(!is_array($selected)||!array_is_list($selected)){throw new InvalidArgumentException('Некорректный список полей редактора.');}
    $allowed=array_keys(type_editor_optional_standard());
    foreach($definitions as $field){if(empty($field['required_flag'])){$allowed[]='f_'.(int)$field['id'];}}
    foreach($selected as $key){if(!is_string($key)||!in_array($key,$allowed,true)){throw new InvalidArgumentException('Выбрано недоступное поле редактора.');}}
    return array_values(array_diff($allowed,$selected));
}
// Restore hidden standard values from the locked original record, not from form input.
function editor_preserve_standard(array $hidden,array $data,?array $original,?string $image): array
{
    if(in_array('summary',$hidden,true)){$data['summary']=$original['summary']??null;}
    if(in_array('body',$hidden,true)){
        $data['body']=$original['body']??'';
        unset($data['rich_html'],$data['longread'],$data['longread_version']);
    }
    if(in_array('image_name',$hidden,true)){$image=$original['image_name']??null;}
    if(in_array('sidebar_image',$hidden,true)){unset($data['sidebar_image'],$data['keep_old_sidebar']);}
    return [$data,$image];
}

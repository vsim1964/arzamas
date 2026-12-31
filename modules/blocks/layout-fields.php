<?php
declare(strict_types=1);

// The editor offers field identities, not library IDs. Only public, attached
// definitions are offered for the selected material type.
function layout_field_choices(array $standard,array $fields,array $settings,?int $typeId=null): array
{
    $out=['standard'=>[],'common'=>[],'typed'=>[]];
    foreach($standard as $f){
        $out['standard'][$f['key']]=['label'=>$f['label'],'kind'=>$f['block_kind'],'body'=>'','show_title'=>false];
    }
    // The type label is computed. The retired image slot remains in legacy blocks only.
    $out['standard']['s_type_label']=['label'=>'Тип материала','kind'=>'material_type_label','body'=>'','show_title'=>false];
    foreach($fields as $f){
        $id=(int)$f['id'];
        if(!$id||($typeId!==null&&(int)$f['type_id']!==$typeId)||empty($f['public_flag'])||!field_attachment_enabled($settings,$id)){continue;}
        $key=field_shared_key($settings,$id);
        if($key!==''){
            $out['common']['c_'.$key]=['label'=>$f['label'],'kind'=>'material_common_field','body'=>$key,'show_title'=>true];
        }else{
            $out['typed']['f_'.$id]=['label'=>$f['label'],'display_label'=>$f['label'].($typeId===null?' · '.$f['type_label']:''),'kind'=>'material_field','body'=>(string)$id,'show_title'=>true];
        }
    }
    return $out;
}

function layout_field_choices_for_target(string $scope,string $level,int $id,array $settings): array
{
    if($scope!=='material'){return [];}
    $typeId=$level==='type'?$id:($level==='page'?(int)(content_type_for_material($id)['id']??0):null);
    return layout_field_choices(standard_field_registry(),field_registry_rows(),$settings,$typeId);
}

function layout_field_block_matches(array $block,array $field): bool
{
    return ($block['kind']??'')===$field['kind']&&(string)($block['body']??'')===$field['body'];
}

// Reuse an enabled definition, keeping its name and styles intact; otherwise
// create an unplaced renderer through the existing library API. Nothing is
// attached to a public page until the administrator saves the layout.
function layout_field_library_block(array $field,array $library): int
{
    foreach($library as $b){
        if(!empty($b['enabled'])&&layout_field_block_matches($b,$field)){return (int)$b['id'];}
    }
    return block_save(0,array_replace(block_definition_defaults(),[
        'label'=>$field['label'],'kind'=>$field['kind'],'body'=>$field['body'],'show_title'=>(int)$field['show_title']
    ]));
}

function layout_field_already_placed(array $raw,array $library,array $field): bool
{
    $byId=array_column($library,null,'id');
    foreach($raw as $r){
        if(!is_array($r)||($r['remove']??'')==='1'){continue;}
        $b=$byId[material_id($r['block_id']??'')]??null;
        if($b&&layout_field_block_matches($b,$field)){return true;}
    }
    return false;
}

// Native material output yields only to blocks that actually produced HTML.
function layout_standard_field_map(): array
{
    return ['title'=>'material_title','summary'=>'material_summary','body'=>'material_text','toc'=>'material_toc',
        'image_name'=>'material_image','sidebar_image'=>'material_sidebar_image','author_id'=>'material_author',
        'material_date'=>'material_date','updated_at'=>'material_updated','status'=>'material_status','type_label'=>'material_type_label'];
}

function layout_standard_exclude_rendered(array $standard,array $rendered): array
{
    foreach(layout_standard_field_map() as $key=>$kind){if(!empty($rendered[$kind])){$standard[$key]=false;}}
    return $standard;
}

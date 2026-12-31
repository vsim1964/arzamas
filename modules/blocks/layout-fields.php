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
            $out['common']['c_'.$key]=['label'=>$f['label'],'kind'=>'material_common_field','body'=>$key,'show_title'=>true,'field_id'=>$id,'position'=>field_display_position($settings,$id),'automatic'=>$typeId!==null&&field_group_included($settings,$id)&&field_display_position($settings,$id)!=='legacy','weight'=>(int)($f['weight']??10)];
        }else{
            $out['typed']['f_'.$id]=['label'=>$f['label'],'display_label'=>$f['label'].($typeId===null?' · '.$f['type_label']:''),'kind'=>'material_field','body'=>(string)$id,'show_title'=>true,'field_id'=>$id,'position'=>field_display_position($settings,$id),'automatic'=>$typeId!==null&&field_group_included($settings,$id)&&field_display_position($settings,$id)!=='legacy','weight'=>(int)($f['weight']??10)];
        }
    }
    return $out;
}

function layout_field_choices_for_target(string $scope,string $level,int $id,array $settings): array
{
    if($scope!=='material'){return [];}
    $typeId=$level==='type'?$id:($level==='page'?(int)(content_type_for_material($id)['id']??0):null);
    $choices=layout_field_choices(standard_field_registry(),field_registry_rows(),$settings,$typeId);
    if($typeId){
        foreach(field_sets($settings,$typeId) as $key=>$set){
            $choices['sets']['g_'.$key]=['label'=>$set['label'],'kind'=>'material_field_set','body'=>$key,
                'automatic'=>true,'position'=>'set','show_title'=>$set['show_title'],'weight'=>$set['weight'],
                'region'=>$set['region'],'options'=>$set['options']];
            foreach($set['fields'] as $shared=>$_){
                if(isset($choices['common']['c_'.$shared])){$choices['common']['c_'.$shared]['automatic']=false;}
            }
        }
    }
    return $choices;
}

function layout_field_block_matches(array $block,array $field): bool
{
    return ($block['kind']??'')===$field['kind']&&(in_array($field['kind'],layout_standard_field_map(),true)||(string)($block['body']??'')===$field['body']);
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

// Field elements are configuration only: no cms_blocks or cms_block_placements rows.
function layout_field_config_key(string $level='scope',int $id=0): string
{
    return 'field_elements_'.layout_key('material','active',$level,$id);
}
function layout_field_config(array $settings,string $level='scope',int $id=0): array
{
    $raw=json_decode($settings[layout_field_config_key($level,$id)]??'{}',true);
    return is_array($raw)?$raw:[];
}
// Heading metadata lives with layout overrides so it follows their transaction,
// inheritance and reset without creating a block or a new database table.
function material_classification_heading(array $settings,array $chain): ?array
{
    foreach($chain as $target){
        $row=layout_field_config($settings,$target['level'],$target['id'])['__classification_heading']??null;
        if(is_array($row)&&($row['mode']??'')==='heading'&&is_string($row['title']??null)){
            return ['show_title'=>!empty($row['show_title']),'title'=>$row['title']];
        }
    }
    return null;
}
function material_classification_context_heading(array $settings,array $context): ?array
{
    $source=$context['source']??[];
    return material_classification_heading($settings,layout_chain('material',
        (int)($source['row']['id']??$context['page_id']??0),
        (int)($source['type']['id']??$context['type_id']??0)));
}
function material_classification_heading_form(mixed $raw,array $config): array
{
    if(!is_array($raw)){throw new InvalidArgumentException('Проверьте настройки заголовка классификации.');}
    if(($raw['mode']??'')==='inherit'){unset($config['__classification_heading']);return $config;}
    $title=is_string($raw['title']??null)?trim($raw['title']):'';
    if(($raw['mode']??'')!=='custom'||!in_array($raw['show_title']??null,['0','1'],true)
        ||!valid_label($title)){throw new InvalidArgumentException('Введите название классификации (до 160 символов).');}
    $config['__classification_heading']=['mode'=>'heading','show_title'=>$raw['show_title']==='1','title'=>$title];
    return $config;
}
function layout_field_merge(array $parent,array $local): array
{
    $out=$parent;
    foreach($local as $key=>$row){
        if(!is_array($row)||!in_array($row['mode']??'',['custom','hidden','group'],true)){continue;}
        try{
            $next=layout_field_override($row,$key);
            if($next['mode']==='group'){unset($out[$key]);continue;}
            if($next['mode']==='custom'&&isset($out[$key]['options'])&&($next['options']['inherit_style']??true)!==false){
                $next['options']=block_effective_options($next['options'],$out[$key]['options']);
            }
            $out[$key]=$next;
        }catch(InvalidArgumentException $e){continue;}
    }
    return $out;
}
function layout_field_effective(array $settings,array $chain): array
{
    $out=[];
    foreach(array_reverse($chain) as $target){
        $out=layout_field_merge($out,layout_field_config($settings,$target['level'],$target['id']));
    }
    return $out;
}
function layout_field_override(array $raw,string $key): array
{
    $mode=$raw['mode']??'';
    if($mode==='group'){return ['mode'=>'group'];}
    if($mode==='hidden'){if(in_array($key,['s_title','s_body'],true)){throw new InvalidArgumentException('Заголовок и основной текст нельзя отключить этим режимом.');}return ['mode'=>'hidden'];}
    if($mode!=='custom'||!is_string($raw['region']??null)||!isset(region_registry()[$raw['region']])){throw new InvalidArgumentException('Проверьте режим и регион поля.');}
    $weight=filter_var($raw['weight']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
    if($weight===false){throw new InvalidArgumentException('Недопустимый порядок поля.');}
    $options=block_options($raw['options']??[]);
    unset($options['group']);
    return ['mode'=>'custom','region'=>$raw['region'],'weight'=>$weight,'show_title'=>!empty($raw['show_title']),'options'=>$options];
}
function layout_field_form_config(array $raw,array $choices,array $previous): array
{
    $known=array_merge(...array_values($choices?:[[]]));
    if(array_diff_key($raw,$known)||array_diff_key($known,$raw)){throw new InvalidArgumentException('Состав полей изменился или форма передана не полностью. Откройте компоновку заново.');}
    // Preserve settings for temporarily unavailable definitions.
    $out=$previous;
    foreach($raw as $key=>$row){
        if(!is_array($row)){throw new InvalidArgumentException('Некорректные настройки поля.');}
        if(($row['mode']??'')==='inherit'){unset($out[$key]);continue;}
        $out[$key]=layout_field_override($row,$key);
    }
    return $out;
}
// The grid is a projection of explicit placements AND automatic field assignments.
// Legacy group members (without an assigned position) remain in the palette.
// Do not materialize the automatic assignment as a second database record.
function layout_field_placed(array $choices,array $parent,array $local,string $mode='native'): array
{
    $known=array_merge(...array_values($choices?:[[]]));
    $effective=layout_field_merge($parent,$local);
    $out=[];
    foreach($known as $key=>$field){
        if(isset($effective[$key])){
            if($effective[$key]['mode']==='custom'){$out[$key]=$effective[$key];}
        }elseif(!empty($field['automatic'])){
            $out[$key]=layout_field_default($field,$key,[],$mode);
            if($mode==='blocks'&&isset($field['automatic_region'])){$out[$key]['region']=$field['automatic_region'];}
        }
    }
    return $out;
}
function layout_field_placement_form(array $raw,array $choices,array $previous,array $parent,string $mode='native'): array
{
    $known=array_merge(...array_values($choices?:[[]]));
    $expected=layout_field_placed($choices,$parent,$previous,$mode);
    if(array_diff_key($raw,$known)||array_diff_key($expected,$raw)){throw new InvalidArgumentException('Состав размещений изменился или форма передана не полностью. Откройте компоновку заново.');}
    $out=$previous;
    foreach($raw as $key=>$row){
        if(!is_array($row)){throw new InvalidArgumentException('Некорректные настройки поля.');}
        if(!empty($row['remove'])){
            $out[$key]=layout_field_override(['mode'=>'hidden'],$key);continue;
        }
        if(($row['mode']??'')==='inherit'){unset($out[$key]);continue;}
        $out[$key]=layout_field_override($row,$key);
    }
    return $out;
}

// Both admin interfaces read the effective type-level placement. Page overrides
// deliberately do not change the default for other materials of the type.
function layout_field_position_options(): array
{
    $out=field_display_positions()+['hidden'=>'Не размещено (не выводить на сайте)'];
    foreach(region_registry() as $key=>$region){$out['region:'.$key]=$region['label'].' (индивидуально)';}
    return $out;
}
function layout_field_type_position(array $settings,array $field): string
{
    $id=(int)$field['id'];$typeId=(int)$field['type_id'];
    $key=layout_field_identity($field,$settings);
    $effective=layout_field_effective($settings,layout_chain('material',0,$typeId))[$key]??null;
    if(($effective['mode']??'')==='hidden'){return 'hidden';}
    if(($effective['mode']??'')==='custom'){return 'region:'.$effective['region'];}
    return field_display_position($settings,$id);
}
function layout_field_type_position_save(PDO $pdo,array $field,string $position,?int $weight=null): void
{
    if(!isset(layout_field_position_options()[$position])){throw new InvalidArgumentException('Выберите допустимое место отображения поля.');}
    $settings=site_settings();$id=(int)$field['id'];$typeId=(int)$field['type_id'];$key=layout_field_identity($field,$settings);
    $current=layout_field_type_position($settings,$field);
    $config=layout_field_config($settings,'type',$typeId);
    $effective=layout_field_effective($settings,layout_chain('material',0,$typeId))[$key]??null;
    if($current===$position){
        // Weight in the definition is also the automatic placement order.
        if($weight!==null&&($effective['mode']??'')==='custom'&&$weight!==(int)$field['weight']){
            $config[$key]=array_replace($effective,['weight'=>$weight]);
            layout_field_save($pdo,'type',$typeId,$config);
        }
        return;
    }
    if($position==='hidden'){$config[$key]=['mode'=>'hidden'];}
    elseif(str_starts_with($position,'region:')||(($effective['mode']??'')==='custom'&&$position!=='legacy')){
        $mode=layout_type_mode($settings,$typeId);
        $region=str_starts_with($position,'region:')?substr($position,7):layout_field_default(['position'=>$position,'show_title'=>true],$key,$settings,$mode)['region'];
        $base=($effective['mode']??'')==='custom'?$effective:['weight'=>(int)$field['weight'],'show_title'=>true,'options'=>[]];
        $config[$key]=layout_field_override(array_replace($base,['mode'=>'custom','region'=>$region,'weight'=>$weight??$base['weight']]),$key);
        if(isset(field_display_positions()[$position])){field_display_save($pdo,$id,$position);}
    }else{
        field_display_save($pdo,$id,$position);
        if($position!=='legacy'){field_group_save($pdo,$id,true);}
        // Explicit choice of automatic output cancels an inherited override.
        $parent=layout_field_effective($settings,layout_chain('material'));
        if(isset($parent[$key])){$config[$key]=['mode'=>'group'];}else{unset($config[$key]);}
    }
    layout_field_save($pdo,'type',$typeId,$config);
}
function layout_type_mode(array $settings,int $typeId): string
{
    foreach(layout_chain('material',0,$typeId) as $target){
        try{
            $raw=$settings[layout_key('material','active',$target['level'],$target['id'])]??'';
            if($raw!==''){return layout_decode($raw)['mode'];}
        }catch(Throwable $e){continue;}
    }
    return 'native';
}
function layout_field_editor_legacy_match(array $block,array $field,array $settings): bool
{
    if(layout_field_block_matches($block,$field)){return true;}
    // A common field could previously have been placed using its local field ID.
    return $field['kind']==='material_common_field'&&($block['kind']??'')==='material_field'
        &&field_shared_key($settings,material_id($block['body']??''))===$field['body'];
}
// A legacy standalone block already represents the placement. Keep it in
// the existing block editor; do not add a second automatic tile for it.
function layout_field_editor_choices(array $choices,array $draft,array $library,array $settings,array $effective): array
{
    $byId=array_column($library,null,'id');
    $items=$draft['items']??[];
    usort($items,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    $anchors=[];
    foreach($items as $item){
        $block=$byId[$item['block_id']]??null;
        if(!$block||empty($item['enabled'])||empty($block['enabled'])){continue;}
        $anchors[$block['kind']]??=$item['region'];
        foreach($choices as &$category){
            foreach($category as $key=>&$choice){
                if(!empty($choice['automatic'])&&layout_field_editor_legacy_match($block,$choice,$settings)){
                    $choice['automatic']=false;
                }
            }unset($choice);
        }unset($category);
    }
    if(($draft['mode']??'native')==='blocks'){
        $title=$effective['s_title']['region']??$anchors['material_title']??'page_header';
        $body=$effective['s_body']['region']??$anchors['material_text']??'content';
        foreach($choices as &$category){foreach($category as &$field){
            if(!empty($field['automatic'])){
                if($field['kind']==='material_field_set'){continue;}
                $field['automatic_region']=match($field['position']){
                    'header'=>$title,'before','after'=>$body,'sidebar'=>'right',default=>'after_content'
                };
            }
        }unset($field);}unset($category);
    }
    return $choices;
}
function layout_field_add_placement(array $choices,array $parent,array $local,string $key,string $region,array $settings,string $mode): array
{
    $known=array_merge(...array_values($choices?:[[]]));
    if(!isset($known[$key],region_registry()[$region])){throw new InvalidArgumentException('Выберите доступное поле и регион.');}
    if(isset(layout_field_placed($choices,$parent,$local,$mode)[$key])){throw new InvalidArgumentException('Поле уже размещено.');}
    $local[$key]=layout_field_override(array_replace(layout_field_default($known[$key],$key,$settings,$mode),['mode'=>'custom','region'=>$region]),$key);
    return $local;
}
function layout_field_save(PDO $pdo,string $level,int $id,array $config): void
{
    $key=layout_field_config_key($level,$id);
    if(!$config){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    else{theme_setting_set($pdo,$key,json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));}
}
function layout_field_context_config(array $settings,array $context): array
{
    if(($context['scope']??'')!=='material'){return [];}
    return layout_field_effective($settings,layout_chain('material',(int)($context['page_id']??$context['source']['row']['id']??0),(int)($context['type_id']??0)));
}
function layout_field_identity(array $field,array $settings): string
{
    $shared=field_shared_key($settings,(int)$field['id']);
    return $shared!==''?'c_'.$shared:'f_'.$field['id'];
}
function layout_field_default(array $field,string $key,array $settings,string $mode): array
{
    if(($field['kind']??'')==='material_field_set'){
        return ['mode'=>'inherit','region'=>layout_set_region($field['region'],$mode),'weight'=>$field['weight'],
            'show_title'=>$field['show_title'],'options'=>$field['options']];
    }
    $region='content';$weight=10;
    if(str_starts_with($key,'s_')){
        $region=in_array($key,['s_title','s_author_id','s_material_date','s_updated_at','s_status','s_type_label'],true)?'page_header':'content';
        $weight=match($key){'s_title'=>-100,'s_summary'=>-80,'s_image_name'=>-60,'s_toc'=>-40,'s_body'=>0,default=>10};
    }else{
        $position=$field['position']??'legacy';
        $region=match($position){'header'=>$mode==='blocks'?'page_header':'material_header','before'=>'content','sidebar'=>$mode==='blocks'?'right':'material_sidebar','after'=>$mode==='blocks'?'content':'material_body','legacy'=>$mode==='blocks'?'after_content':'material_body',default=>'content'};
        $weight=(int)($field['weight']??10);
    }
    return ['mode'=>'inherit','region'=>$region,'weight'=>$weight,'show_title'=>$field['show_title'],'options'=>[]];
}
// Return direct virtual renderer rows and exclusions. Older blocks are left alone
// unless the same identity has a new override. Public source is authoritative.
function layout_field_virtual_plan(array $blocks,array $context,array $settings,array $config): array
{
    if(!empty($context['layout_direct_fields'])&&($context['layout_mode']??'')==='blocks'){
        $present=[];foreach($blocks as $b){if(block_matches($b,$context)){$present[$b['kind']]=true;}}
        if(!isset($present['material_fields'])){
            $blocks[]=array_replace(block_definition_defaults(),placement_defaults(),['id'=>0,'placement_id'=>0,'kind'=>'material_fields','region'=>'after_content','weight'=>10,'block_enabled'=>1,'show_title'=>0]);
        }
        $standard=type_group_standard_options($settings,(int)($context['type_id']??0));
        foreach(layout_field_choices(standard_field_registry(),[],[])['standard'] as $key=>$choice){
            if(isset($config[$key])||isset($present[$choice['kind']])){continue;}
            if(in_array($key,['s_title','s_body'],true)||!empty($standard[substr($key,2)])){
                if(in_array($key,['s_type_label','s_material_date'],true)&&isset($present['material_metadata'])){continue;}
                $config[$key]=array_replace(layout_field_default($choice,$key,$settings,'blocks'),['mode'=>'custom']);
            }
        }
    }
    if(!$config){return [$blocks,[],[]];}
    $choices=layout_field_choices(standard_field_registry(),[],[],null)['standard'];
    $sourceFields=$context['source']['fields']??[];
    $byId=[];
    foreach($sourceFields as $field){
        $key=layout_field_identity($field,$settings);$byId[(int)$field['id']]=$key;
        $choices[$key]=['label'=>$field['label'],'kind'=>str_starts_with($key,'c_')?'material_common_field':'material_field','body'=>substr($key,2),'show_title'=>true,'id'=>(int)$field['id']];
    }
    $config=array_intersect_key($config,$choices);
    if(!$config){return [$blocks,[],[]];}
    $hidden=[];$hiddenStandard=[];$out=[];$styles=[];
    // Inherit the matching group's presentation, or an old standalone field's style.
    foreach($blocks as $block){
        if(!block_matches($block,$context)){$out[]=$block;continue;}
        $key=null;
        foreach($choices as $k=>$choice){if(layout_field_block_matches($block,$choice)){$key=$k;break;}}
        if(in_array($block['kind'],['material_field','material_common_field','material_subtitle'],true)){
            $f=context_material_individual_field($block,$sourceFields,$settings);
            if($f){$key=$byId[(int)$f['id']]??$key;}
        }
        $local=block_options($block['options']??$settings['placement_options_'.($block['placement_id']??0)]??[]);
        $effective=block_effective_options($local,block_library_style($settings,(int)$block['id']));
        if($block['kind']==='material_fields'){
            $group=$effective['group']??block_options($block['body']??'')['group']??null;
            foreach(block_group_fields($sourceFields,$group) as $f){
                $k=$byId[(int)$f['id']];$styles[$k]??=block_library_style_normalize($effective);
            }
        }
        if($key!==null&&isset($config[$key])){
            $styles[$key]=block_library_style_normalize($effective);
            continue;
        }
        $out[]=$block;
    }
    foreach($config as $key=>$row){
        $choice=$choices[$key];
        if($row['mode']==='hidden'){
            if(isset($choice['id'])){$hidden[$choice['id']]=true;}else{$hiddenStandard[]=$choice['kind'];}
            continue;
        }
        $region=$row['region'];
        // Internal material regions are unavailable in a full block layout.
        if(($context['layout_mode']??'native')==='blocks'&&region_registry()[$region]['placement']==='material'){
            $region=match($region){'material_header'=>'page_header','material_sidebar'=>'right',default=>'after_content'};
        }
        if(($context['layout_mode']??'')==='blocks'&&in_array($key,['s_title','s_body'],true)&&!in_array($region,['page_header','content','after_content','page_bottom'],true)){$region='content';}
        $out[]=array_replace(block_definition_defaults(),placement_defaults(),$choice,[
            'id'=>0,'placement_id'=>0,'block_enabled'=>1,'region'=>$region,'weight'=>$row['weight'],'show_title'=>$row['show_title'],
            'options'=>block_effective_options($row['options'],$styles[$key]??[]),'field_element'=>$key]);
    }
    usort($out,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    return [$out,$hidden,$hiddenStandard];
}

function layout_set_region(string $region,string $mode): string
{
    if($mode!=='blocks'||region_registry()[$region]['placement']!=='material'){return $region;}
    return match($region){'material_header'=>'page_header','material_sidebar'=>'right',default=>'after_content'};
}

// Standalone placements win. A hidden set suppresses fallback to the old
// automatic group, but a second visible set may still use the same value.
function layout_set_plan(array $blocks,array $context,array $settings,array $overrides,array &$placed): array
{
    $type=(int)($context['type_id']??$context['source']['type']['id']??0);
    $sets=field_sets($settings,$type);
    if(!$sets){return $blocks;}
    $mode=$context['layout_mode']??'native';
    $lookup=[];
    foreach($context['source']['fields']??[] as $f){
        if(isset($placed[$f['id']])){continue;}
        if($f['field_type']==='entity_reference'?empty($f['links']):trim((string)($f['field_value']??''))===''){continue;}
        $lookup[field_shared_key($settings,(int)$f['id'])]=$f;
    }
    uasort($sets,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    foreach($sets as $key=>$set){
        $identity='g_'.$key;
        $row=$overrides[$identity]??[];
        $members=[];
        foreach($set['fields'] as $shared=>$_){
            if(!isset($lookup[$shared])){continue;}
            $f=$lookup[$shared];
            $placed[(int)$f['id']]=true;
            if(($row['mode']??'')==='hidden'){continue;}
            $members[]=$f;
            unset($lookup[$shared]);
        }
        if(!$members){continue;}
        $blocks[]=array_replace(block_definition_defaults(),placement_defaults(),[
            'kind'=>'material_field_set','label'=>$set['label'],'id'=>0,'placement_id'=>0,'block_enabled'=>1,
            'field_element'=>$identity,'set_members'=>$members,
            'region'=>layout_set_region($row['region']??$set['region'],$mode),
            'weight'=>$row['weight']??$set['weight'],'show_title'=>$row['show_title']??$set['show_title'],
            'options'=>block_effective_options($row['options']??[],$set['options'])
        ]);
    }
    usort($blocks,static fn($a,$b)=>$a['weight']<=>$b['weight']);
    return $blocks;
}

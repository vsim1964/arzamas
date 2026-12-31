<?php
declare(strict_types=1);
require_once __DIR__.'/layout-fields.php';

function layout_regions(): array
{
    return array_filter(region_registry(),static fn($r)=>$r['placement']==='outer');
}
function layout_defaults(): array{return ['mode'=>'native','items'=>[]];}
function layout_modes(string $scope): array
{
    return isset(page_registry()[$scope])?['native'=>'Основное содержимое + блоки (совместимость)','blocks'=>'Только блоки (источник страницы в регионе)']:[];
}
// Missing appearance in an older saved layout means the theme's existing behavior.
function layout_appearances(): array
{
    return ['theme'=>'Как задано темой (прежнее оформление)','unified'=>'Единая область содержимого','cards'=>'Отдельные карточки блоков'];
}
function layout_appearance(array $layout): string
{
    $value=array_key_exists('appearance',$layout)?$layout['appearance']:'theme';
    if(!is_string($value)||!isset(layout_appearances()[$value])){throw new InvalidArgumentException('Неизвестное оформление компоновки.');}
    return $value;
}
function layout_with_appearance(array $layout,string $appearance): array
{
    layout_appearance(['appearance'=>$appearance]);
    if($appearance==='theme'){unset($layout['appearance']);}else{$layout['appearance']=$appearance;}
    return $layout;
}
function layout_body_template(string $phase,string $appearance): string
{
    if(!in_array($phase,['start','end'],true)){throw new InvalidArgumentException('Неизвестный шаблон компоновки.');}
    layout_appearance(['appearance'=>$appearance]);
    if($appearance==='unified'){return CMS_ROOT.'/themes/base/templates/layout-unified-'.$phase.'.php';}
    if($appearance==='cards'){return CMS_ROOT.'/themes/base/templates/layout-body-'.$phase.'.php';}
    return theme_template('layout-body-'.$phase);
}
// The original keys remain valid. New keys use stable numeric object identities.
function layout_key(string $scope,string $stage,string $level='scope',int $id=0): string
{
    if(!isset(page_registry()[$scope])||!in_array($stage,['draft','active'],true)){throw new InvalidArgumentException('Неизвестная компоновка.');}
    if($level==='scope'&&$id===0){return 'layout_'.$scope.'_'.$stage;}
    if($id>0&&(($level==='type'&&$scope==='material')||($level==='page'&&page_registry()[$scope]['identity']!==null))){
        return 'layout_'.$scope.'_'.$level.'_'.$id.'_'.$stage;
    }
    throw new InvalidArgumentException('Неизвестный уровень компоновки.');
}
function layout_parse_key(string $key): ?array
{
    if(!preg_match('/\Alayout_([a-z]+)(?:_(type|page)_([1-9][0-9]*))?_(draft|active)\z/D',$key,$m)){return null;}
    $level=($m[2]??'')!==''?$m[2]:'scope';$id=$level==='scope'?0:material_id($m[3]??'');
    try{if(layout_key($m[1],$m[4],$level,$id)!==$key){return null;}}catch(InvalidArgumentException $e){return null;}
    return ['scope'=>$m[1],'level'=>$level,'id'=>$id,'stage'=>$m[4]];
}
function layout_target_url(string $scope,string $level='scope',int $id=0): string
{
    layout_key($scope,'active',$level,$id);
    return 'admin/layout.php?scope='.$scope.($level==='scope'?'':'&level='.$level.'&id='.$id);
}
// Most specific first. Home has its own identity even when it displays a material.
function layout_chain(string $scope,int $pageId=0,int $typeId=0): array
{
    if(!isset(page_registry()[$scope])){return [];}
    $out=[];
    if($pageId>0&&page_registry()[$scope]['identity']!==null){$out[]=['level'=>'page','id'=>$pageId];}
    if($scope==='material'&&$typeId>0){$out[]=['level'=>'type','id'=>$typeId];}
    $out[]=['level'=>'scope','id'=>0];return $out;
}
function layout_candidates(string $scope,array $chain,array $settings,array $library): array
{
    $out=[];
    foreach($chain as $target){
        try{
            $key=layout_key($scope,'active',$target['level'],$target['id']);
            $json=$settings[$key]??'';if($json===''){continue;}
            $layout=layout_decode($json);layout_validate_active($scope,$layout,$library);
            $out[]=$target+['layout'=>$layout];
        }catch(Throwable $e){error_log('CMS layout fallback: '.get_class($e));}
    }
    return $out;
}
function layout_target_label(string $scope,string $level,int $id): ?string
{
    layout_key($scope,'active',$level,$id);
    if($level==='scope'){return page_type_labels()[$scope];}
    if($level==='type'){$row=content_type($id);return $row['label']??null;}
    $row=match($scope){
        'material'=>material_find($id,false),'section'=>content_type($id),'term'=>taxonomy_term($id),
        'vocabulary'=>vocabulary($id),'view'=>view_find($id),default=>null,
    };
    return $row[$scope==='material'?'title':'label']??null;
}
function layout_parent_chain(string $scope,string $level,int $id): array
{
    if($level==='scope'){return [];}
    $typeId=$scope==='material'&&$level==='page'?(int)(content_type_for_material($id)['id']??0):0;
    return layout_chain($scope,0,$typeId);
}
function layout_level_label(string $level): string
{
    return match($level){'page'=>'Для одной страницы','type'=>'Для материалов одного типа',default=>'Для страниц этого вида'};
}
// Use the same terminology for a saved configuration and the inherited source.
function layout_source_label(?array $candidate,string $scope): string
{
    if($candidate===null){return 'Встроенная компоновка';}
    return match($candidate['level']){
        'page'=>'Индивидуальная компоновка',
        'type'=>'Компоновка типа «'.(layout_target_label($scope,'type',$candidate['id'])??('№'.$candidate['id'])).'»',
        default=>'Общая компоновка',
    };
}
function layout_local_label(string $level): string
{
    return match($level){'page'=>'Индивидуальная компоновка','type'=>'Компоновка типа материала',default=>'Общая компоновка'};
}
function layout_configured_targets(array $settings): array
{
    $out=[];
    foreach($settings as $key=>$value){
        if($value===''){continue;}
        $target=layout_parse_key((string)$key);
        if(!$target||$target['level']==='scope'){continue;}
        $name=layout_key($target['scope'],'active',$target['level'],$target['id']);
        $out[$name]??=$target+['has_draft'=>false,'has_active'=>false];
        $out[$name]['has_'.$target['stage']]=true;
    }
    ksort($out);return array_values($out);
}
function layout_decode(string $json): array
{
    if($json===''){return layout_defaults();}
    $data=json_decode($json,true,16,JSON_THROW_ON_ERROR);
    if(!is_array($data)||!is_string($data['mode']??null)||!is_array($data['items']??null)||!array_is_list($data['items'])||count($data['items'])>100){throw new InvalidArgumentException('Некорректная компоновка.');}
    layout_appearance($data);
    foreach($data['items'] as $item){
        if(isset($item['options'])){block_options($item['options']);}
        if(!is_array($item)||!is_int($item['block_id']??null)||$item['block_id']<1||!is_string($item['region']??null)||!isset(layout_regions()[$item['region']])||!is_int($item['weight']??null)||abs($item['weight'])>10000||!is_bool($item['enabled']??null)||!is_bool($item['show_title']??null)){throw new InvalidArgumentException('Некорректное размещение компоновки.');}
    }
    return $data;
}
function layout_normalize(string $scope,string $mode,array $raw,array $library,string $appearance='theme'): array
{
    if(!isset(layout_modes($scope)[$mode])||count($raw)>100){throw new InvalidArgumentException('Проверьте режим и число размещений (до 100).');}
    $byId=array_column($library,null,'id');$items=[];
    foreach($raw as $r){
        if(!is_array($r)){throw new InvalidArgumentException('Некорректное размещение.');}
        if(($r['remove']??'')==='1'){continue;}
        $id=material_id($r['block_id']??'');$region=$r['region']??'';
        $weight=filter_var($r['weight']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
        if(!$id||!isset($byId[$id])||!is_string($region)||!isset(layout_regions()[$region])||$weight===false){throw new InvalidArgumentException('Проверьте блок, регион и порядок. Удалённые блоки исключите из компоновки.');}
        if(!block_context_scope_compatible($byId[$id]['kind'],$scope)){throw new InvalidArgumentException('Блок «'.$byId[$id]['label'].'» несовместим с типом страницы.');}
        $options=block_options($r['options']??[]);
        $items[]=($options?['options'=>$options]:[])+['block_id'=>$id,'region'=>$region,'weight'=>$weight,'enabled'=>in_array($r['enabled']??null,['1',1,true],true),'show_title'=>in_array($r['show_title']??null,['1',1,true],true)];
    }
    return layout_with_appearance(['mode'=>$mode,'items'=>$items],$appearance);
}
function layout_required(string $scope): array
{
    return match($scope){
        'material'=>['material_title','material_text'],
        'vocabulary'=>['vocabulary_title','vocabulary_terms'],
        'term'=>['term_title','term_materials'],
        default=>($kind=page_main_block_kind($scope))!==null?[$kind]:[],
    };
}
function layout_required_for_counts(string $scope,array $counts): array
{
    if($scope==='home'&&(!empty($counts['material_title'])||!empty($counts['material_text']))){return empty($counts['page_home_main'])?['material_title','material_text']:['page_home_main','material_title','material_text'];}
    return layout_required($scope);
}
function layout_validate_active(string $scope,array $layout,array $library): void
{
    layout_appearance($layout);
    if(!isset(layout_modes($scope)[$layout['mode']])){throw new InvalidArgumentException('Режим компоновки недоступен.');}
    $byId=array_column($library,null,'id');$counts=[];
    foreach($layout['items'] as $r){
        $block=$byId[$r['block_id']]??null;
        if(!$block||!block_context_scope_compatible($block['kind'],$scope)){throw new InvalidArgumentException('Один из блоков удалён или несовместим с типом страницы.');}
        if($r['enabled']&&$block['enabled']){
            $kind=$block['kind'];$counts[$kind]=($counts[$kind]??0)+1;
            if($layout['mode']==='blocks'&&in_array($kind,array_merge(layout_required($scope),$scope==='home'?['material_title','material_text']:[]),true)&&!in_array($r['region'],['page_header','content','after_content','page_bottom'],true)){
                throw new InvalidArgumentException('Основные заголовок и содержимое разместите в центральной области.');
            }
        }
    }
    if($layout['mode']==='blocks'){
        foreach(layout_required_for_counts($scope,$counts) as $kind){
            if(($counts[$kind]??0)!==1&&!($scope==='material'&&!empty($layout['direct_fields'])&&empty($counts[$kind]))){throw new InvalidArgumentException('Нужен ровно один включённый блок «'.block_kinds()[$kind].'».');}
        }
    }
}
function layout_render_complete(string $scope,array $rendered): bool
{
    $required=layout_required_for_counts($scope,$rendered);
    if(!$required){return false;}
    foreach($required as $kind){if(($rendered[$kind]??0)!==1){return false;}}
    return true;
}
function layout_save(PDO $pdo,string $scope,string $stage,array $layout,string $level='scope',int $id=0): void
{
    $json=json_encode($layout,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if(strlen($json)>65535){throw new InvalidArgumentException('Компоновка превышает 64 КБ. Уменьшите число индивидуальных настроек.');}
    theme_setting_set($pdo,layout_key($scope,$stage,$level,$id),$json);
}
function layout_reference_counts(array $settings): array
{
    $out=[];
    foreach($settings as $key=>$value){
        if(!layout_parse_key((string)$key)||$value===''){continue;}
        try{$data=layout_decode($value);}catch(Throwable $e){continue;}
        foreach($data['items'] as $r){$id=$r['block_id'];$out[$id]=($out[$id]??0)+1;}
    }
    return $out;
}
function layout_block_referenced(int $id): bool{return !empty(layout_reference_counts(site_settings())[$id]);}

function layout_preset(string $scope,array $library,bool $direct=false): array
{
    // Explicit administrator action; no automatic public changes.
    $mode=isset(layout_modes($scope)['blocks'])?'blocks':'native';
    $spec=[
        ['site_logo','header',10],['site_title','header',20],['login','navigation',10],
        ['site_map','navigation',20],['views_link','navigation',30],['search','header',90],['site_footer','footer',10],
    ];
    if(($main=page_main_block_kind($scope))!==null){$spec[]=[$main,'content',10];}
    if($scope==='material'){
        array_push($spec,['material_title','page_header',10],['material_date','page_header',30],['material_summary','content',5],['material_image','content',10],['material_text','content',20],['material_fields','after_content',8],['material_terms','after_content',10],['material_incoming','after_content',30]);
    }elseif($scope==='vocabulary'){
        array_push($spec,['vocabulary_title','page_header',10],['vocabulary_description','content',10],['vocabulary_terms','content',20]);
    }elseif($scope==='term'){
        array_push($spec,['term_path','page_header',10],['term_title','page_header',20],['term_description','content',10],['term_children','content',20],['term_materials','content',30]);
    }
    $items=[];
    foreach($spec as [$kind,$region,$weight]){
        if($scope==='material'&&$direct&&in_array($kind,layout_standard_field_map(),true)){continue;}
        $id=0;
        foreach($library as $b){if($b['kind']===$kind&&$b['enabled']){$id=(int)$b['id'];break;}}
        if(!$id){
            $id=block_save(0,array_replace(block_definition_defaults(),['label'=>block_kinds()[$kind],'kind'=>$kind,'show_title'=>0]));
            $library[]=['id'=>$id,'kind'=>$kind,'enabled'=>1];
        }
        $items[]=['block_id'=>$id,'region'=>$region,'weight'=>$weight,'enabled'=>true,'show_title'=>false];
    }
    return ['mode'=>$mode,'items'=>$items]+($scope==='material'&&$direct?['direct_fields'=>true]:[]);
}
function layout_candidate_rows(array $candidate,array $library): array
{
    $layout=$candidate['layout'];$byId=array_column($library,null,'id');$rows=[];
    foreach($layout['items'] as $i=>$r){
        $b=$byId[$r['block_id']];
        $rows[]=array_replace($b,placement_defaults(),$r,['id'=>$b['id'],'block_enabled'=>$b['enabled'],'placement_id'=>0,'layout_position'=>$i+1]);
    }
    usort($rows,static fn($a,$b)=>[$a['weight'],$a['layout_position']]<=>[$b['weight'],$b['layout_position']]);
    return ['mode'=>$layout['mode'],'appearance'=>layout_appearance($layout),'rows'=>$rows,'direct_fields'=>!empty($layout['direct_fields']),'level'=>$candidate['level'],'id'=>$candidate['id']];
}
function layout_resolve_candidates(array $context): array
{
    $scope=$context['scope']??'';
    if(!is_string($scope)||!isset(page_registry()[$scope])){return [];}
    try{
        if(!materials_ready()){return [];}
        $settings=site_settings();
        $chain=layout_chain($scope,material_id($context['page_id']??''),material_id($context['type_id']??''));
        $hasActive=false;
        foreach($chain as $target){if(!empty($settings[layout_key($scope,'active',$target['level'],$target['id'])])){$hasActive=true;break;}}
        if(!$hasActive){return [];}
        $library=block_library_list();$out=[];
        foreach(layout_candidates($scope,$chain,$settings,$library) as $candidate){$out[]=layout_candidate_rows($candidate,$library);}
        return $out;
    }catch(Throwable $e){error_log('CMS layout fallback: '.get_class($e));return [];}
}
function layout_resolve(array $context): ?array{return layout_resolve_candidates($context)[0]??null;}
function layout_replaces_content(): bool
{
    return ($GLOBALS['cms_page_layout']['layout_mode']??'')==='blocks';
}

// Human-readable target without duplicating the page kind.
function layout_target_usage_label(string $scope,string $level,int $id): string
{
    if($level==='scope'){
        if($scope==='material'){return 'Все материалы (если нет особой компоновки)';}
        return page_registry()[$scope]['identity']===null?'Единственная страница':'Все страницы этого вида (если нет особой компоновки)';
    }
    $name=layout_target_label($scope,$level,$id)??('№'.$id);
    return $level==='type'?'Материалы типа «'.$name.'»':$name;
}

// The former draft key remains readable, but saving the editor never overwrites it.
function layout_has_archive(array $settings,string $scope,string $level='scope',int $id=0): bool
{
    $d=$settings[layout_key($scope,'draft',$level,$id)]??'';
    $a=$settings[layout_key($scope,'active',$level,$id)]??'';
    if($d===''){return false;}
    try{return $a===''||layout_decode($d)!==layout_decode($a);}
    catch(Throwable $e){return true;}
}
function layout_save_current(PDO $pdo,string $scope,array $layout,array $library,string $level='scope',int $id=0,?array $fields=null,bool $saveBlocks=true): void
{
    if($saveBlocks){layout_validate_active($scope,$layout,$library);}
    $pdo->beginTransaction();
    try{
        if($saveBlocks){layout_clear_identical_archive($pdo,$scope,$level,$id);
        layout_save($pdo,$scope,'active',$layout,$level,$id);}
        if($scope==='material'&&$fields!==null){layout_field_save($pdo,$level,$id,$fields);}
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}
function layout_clear_identical_archive(PDO $pdo,string $scope,string $level,int $id): void
{
    $a=layout_key($scope,'active',$level,$id);$d=layout_key($scope,'draft',$level,$id);
    $q=$pdo->prepare('SELECT name,value FROM cms_settings WHERE name IN (?,?) FOR UPDATE');
    $q->execute([$a,$d]);$settings=$q->fetchAll(PDO::FETCH_KEY_PAIR);
    if(!empty($settings[$d])&&!layout_has_archive($settings,$scope,$level,$id)){
        $pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$d]);
    }
}
function layout_reset_current(PDO $pdo,string $scope,string $level,int $id): void
{
    $pdo->beginTransaction();
    try{
        layout_clear_identical_archive($pdo,$scope,$level,$id);
        theme_setting_set($pdo,layout_key($scope,'active',$level,$id),'');
        if($scope==='material'){layout_field_save($pdo,$level,$id,[]);}
        $pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
}

// Describe configuration, not an assertion that a block produced output.
function layout_placement_explanation(string $scope,string $level,int $id,array $placement,array $block,array $settings,?array $field=null): string
{
    if(empty($placement['enabled'])||empty($block['enabled'])){return 'Не отображается: отключён блок или размещение';}
    $required=block_context_kind($block['kind']);
    if($field&&(int)($field['id']??0)>0&&!field_attachment_enabled($settings,(int)$field['id'])){return 'Не отображается: поле отключено от типа';}
    if($field&&(int)($field['id']??0)>0&&empty($field['public_flag'])&&$required==='material'){return 'Не отображается: поле скрыто на сайте';}
    if(!block_context_scope_compatible($block['kind'],$scope)){return 'Не отображается: блок не подходит к этому виду страницы';}
    if($scope==='home'&&$required==='material'){
        $kind=$settings['home_kind']??'default';$mid=material_id($settings['home_id']??'');
        if($kind!=='material'||!$mid||site_target_path('material',$mid)===null){return 'Не отображается: главная страница не выводит отдельный материал';}
        if($field&&(int)$field['type_id']>0&&(int)(content_type_for_material($mid)['id']??0)!==(int)$field['type_id']){
            return 'Не отображается: на главной материал другого типа';
        }
    }
    if($block['kind']==='material_fields'&&$field&&(int)$field['id']>0){
        $group=$placement['options']['group']??block_options($block['body']??'')['group']??null;
        if($group===null&&!field_group_included($settings,(int)$field['id'])){return 'Не отображается: поле исключено из группового вывода типа материала';}
    }
    $materialId=$scope==='home'&&$required==='material'?$mid:($scope==='material'&&$level==='page'?$id:0);
    if($materialId&&in_array($block['kind'],['material_fields','material_field','material_common_field'],true)){
        $values=public_field_values($materialId);
        if($block['kind']==='material_fields'){
            $group=$placement['options']['group']??block_options($block['body']??'')['group']??null;
            $values=block_group_fields($group===null?field_group_filter($values,$settings):$values,$group);
        }elseif($block['kind']==='material_common_field'){$values=array_filter($values,static fn($f)=>field_shared_key($settings,(int)$f['id'])===($block['body']??''));}
        else{$values=array_filter($values,static fn($f)=>(int)$f['id']===(int)($block['body']??0));}
        if($field&&(int)$field['id']>0){$values=array_filter($values,static fn($f)=>(int)$f['id']===(int)$field['id']);}
        if(!$values){
            if(!$field&&$block['kind']==='material_fields'&&$group===null&&type_group_standard_config($settings,(int)(content_type_for_material($materialId)['id']??0))!==null){return 'Условный вывод: зависит от состава стандартных полей и действующей компоновки';}
            return 'Не отображается: у выбранного материала нет публичных значений для этого блока';
        }
    }
    if($field&&(int)$field['type_id']>0&&$scope==='material'){
        $type=$level==='type'?$id:($level==='page'?(int)(content_type_for_material($id)['id']??0):0);
        if($type&&$type!==(int)$field['type_id']){return 'Не отображается: другой тип материала';}
    }
    if($required!==null){return 'Условный вывод: нужен соответствующий объект и данные; для поля — разрешение публичного вывода';}
    return 'Размещён в настройках; вывод зависит от содержимого блока и действующей компоновки';
}

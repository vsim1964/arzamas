<?php
declare(strict_types=1);
function page_presentation_registry(): array
{
    $names=['home'=>'Представление главной страницы','catalog'=>'Представление каталога материалов','section'=>'Представление раздела материалов','material'=>'Представление материала','taxonomy'=>'Представление каталога словарей','vocabulary'=>'Представление словаря','term'=>'Представление термина','search'=>'Представление страницы поиска','views'=>'Представление каталога представлений данных','view'=>'Представление страницы Views'];
    $out=[];
    foreach(page_registry() as $scope=>$def){$out[$scope]=['label'=>$names[$scope],'source'=>$def['source'],'template'=>$def['template'],'required'=>layout_required($scope)];}
    return $out;
}
function page_presentation_url(string $scope,string $level='scope',int $id=0): string
{
    layout_key($scope,'active',$level,$id);
    return 'admin/page-presentations.php?scope='.$scope.($level==='scope'?'':'&level='.$level.'&id='.$id);
}
function page_presentation_target(string $scope,string $level,int $id): string
{
    layout_key($scope,'active',$level,$id);return $scope.':'.$level.':'.$id;
}
function page_presentation_parse_target(string $raw): ?array
{
    if(!preg_match('/\A([a-z]+):(scope|type|page):(0|[1-9][0-9]*)\z/D',$raw,$m)){return null;}
    $id=$m[3]==='0'?0:material_id($m[3]);
    if((string)$id!==$m[3]){return null;}
    try{layout_key($m[1],'draft',$m[2],$id);}catch(InvalidArgumentException $e){return null;}
    return ['scope'=>$m[1],'level'=>$m[2],'id'=>$id];
}
function page_presentation_matches(array $target,array $context): bool
{
    if($target['scope']!==($context['scope']??null)){return false;}
    foreach(layout_chain($target['scope'],material_id($context['page_id']??''),material_id($context['type_id']??'')) as $candidate){
        if($candidate['level']===$target['level']&&$candidate['id']===$target['id']){return true;}
    }
    return false;
}
function page_presentation_snapshot(array $settings,string $scope,string $level,int $id,string $stage): ?array
{
    $raw=$settings[layout_key($scope,$stage,$level,$id)]??'';
    return $raw===''?null:layout_decode($raw);
}
function page_presentation_status(array $settings,string $scope,string $level='scope',int $id=0): string
{
    $a=!empty($settings[layout_key($scope,'active',$level,$id)]);$d=!empty($settings[layout_key($scope,'draft',$level,$id)]);
    return $a?($d?'Опубликовано · есть черновик':'Опубликовано'):($d?'Черновик':($level==='scope'?'Штатное представление':'Наследуется'));
}
function page_presentation_sample(string $scope,string $level,int $id): ?string
{
    if($level==='page'){return site_target_path($scope,$id);}
    if(page_registry()[$scope]['identity']===null){return page_system_path($scope);}
    if($scope==='material'){
        $sql="SELECT m.id FROM cms_materials m JOIN cms_material_type_map t ON t.material_id=m.id WHERE m.status='published'";
        $args=[];if($level==='type'){$sql.=' AND t.type_id=?';$args[]=$id;}
        $q=database()->prepare($sql.' ORDER BY m.id LIMIT 1');$q->execute($args);$sample=(int)$q->fetchColumn();
        return $sample?page_system_path('material',$sample):null;
    }
    $options=site_target_options()[$scope]??[];$first=$options[0]??null;
    return $first?site_target_path($scope,(int)$first['id']):null;
}
function page_presentation_preview_url(string $scope,string $level,int $id,?string $path): ?string
{
    return $path===null?null:base_path().$path.(str_contains($path,'?')?'&':'?').'layout_preview='.rawurlencode(page_presentation_target($scope,$level,$id));
}
function page_presentation_preview_candidate(array $target,array $context,array $settings,array $library): array
{
    if(!page_presentation_matches($target,$context)){throw new InvalidArgumentException('Выбранная страница не соответствует представлению.');}
    $draft=page_presentation_snapshot($settings,$target['scope'],$target['level'],$target['id'],'draft');
    if($draft===null){throw new InvalidArgumentException('Сначала сохраните черновик представления.');}
    layout_validate_active($target['scope'],$draft,$library);
    return layout_candidate_rows($target+['layout'=>$draft],$library);
}
function page_presentation_preview_error(string $message): never
{
    http_response_code(400);page_start('Предпросмотр недоступен');
    echo '<section class="panel"><h1>Предпросмотр недоступен</h1><p>'.e($message).'</p><a href="'.e(url('admin/page-presentations.php')).'">Представления страниц</a></section>';page_end();exit;
}
function page_presentation_public_candidates(array $context): array
{
    if(!array_key_exists('layout_preview',$_GET)){return layout_resolve_candidates($context);}
    require_admin();
    header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, nofollow');
    $raw=$_GET['layout_preview'];$target=is_string($raw)?page_presentation_parse_target($raw):null;
    if(!$target){page_presentation_preview_error('Некорректная цель предпросмотра.');}
    try{$candidate=page_presentation_preview_candidate($target,$context,site_settings(),block_library_list());}
    catch(Throwable $e){page_presentation_preview_error($e instanceof InvalidArgumentException?$e->getMessage():'Не удалось прочитать черновик.');}
    $GLOBALS['cms_presentation_preview']=$target;
    return [$candidate];
}
function page_presentation_is_preview(): bool{return isset($GLOBALS['cms_presentation_preview']);}
function page_presentation_prepare_missing(PDO $pdo,array $settings,array $library): int
{
    $count=0;
    foreach(page_presentation_registry() as $scope=>$def){
        if(!empty($settings[layout_key($scope,'draft')])||!empty($settings[layout_key($scope,'active')])){continue;}
        layout_save($pdo,$scope,'draft',layout_preset($scope,$library));
        $library=block_library_list();$count++;
    }
    return $count;
}
function page_presentation_complete(string $scope,array $draft,array $library): array
{
    $kind=page_main_block_kind($scope);
    if($kind===null){throw new InvalidArgumentException('Для этого типа используются отдельные контекстные блоки.');}
    if($draft['mode']==='blocks'){return $draft;}
    $ids=array_column($library,null,'id');$id=0;
    foreach($library as $b){if($b['kind']===$kind&&$b['enabled']){$id=(int)$b['id'];break;}}
    if(!$id){$id=block_save(0,array_replace(block_definition_defaults(),['label'=>block_kinds()[$kind],'kind'=>$kind,'show_title'=>0]));}
    $items=[];$weight=0;
    foreach($draft['items'] as $r){
        if(($ids[$r['block_id']]['kind']??'')===$kind){continue;}
        $items[]=$r;if($r['region']==='content'){$weight=max($weight,$r['weight']);}
    }
    $items[]=['block_id'=>$id,'region'=>'content','weight'=>min(10000,$weight+10),'enabled'=>true,'show_title'=>false];
    if(count($items)>100){throw new InvalidArgumentException('Превышен предел размещений.');}
    return ['mode'=>'blocks','items'=>$items];
}

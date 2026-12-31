<?php
declare(strict_types=1);
require_once __DIR__.'/../blocks/options.php';

// Standard fields have stable identifiers; custom fields belong to a single type.
function standard_field_registry(): array
{
    $rows=[
        ['title','Заголовок','text','material_title',['title'],'Обязательное'],
        ['summary','Анонс','textarea','material_summary',['summary','body'],'Необязательное'],
        ['body','Основной текст','html','material_text',['body','summary'],'Необязательное'],
        ['toc','Оглавление материала','computed_toc','material_toc',[],'Автоматически из заголовков H1–H6 основного текста; не хранится отдельно'],
        ['image_name','Основное изображение','image','material_image',['image'],'Необязательное'],
        ['author_id','Публикатор','user','material_author',['author'],'Автоматически: учётная запись создателя материала'],
        ['material_date','Дата публикации','date','material_date',['date'],'Задаётся редактором'],
        ['updated_at','Дата изменения','datetime','material_updated',['updated_at'],'Автоматически'],
        ['status','Статус','status','material_status',['status'],'Редакционный цикл'],
    ];
    $out=[];
    foreach($rows as [$name,$label,$kind,$block,$views,$source]){
        $out[]=['key'=>'s_'.$name,'id'=>0,'type_id'=>0,'type_label'=>'Все типы','machine_name'=>$name==='author_id'?'publisher_id':$name,'label'=>$label,'field_type'=>$kind,'public_flag'=>1,'block_kind'=>$block,'view_keys'=>$views,'source'=>$source];
    }
    return $out;
}
function field_registry_rows(): array
{
    $out=standard_field_registry();
    $rows=database()->query('SELECT f.*,t.label AS type_label FROM cms_content_fields f JOIN cms_content_types t ON t.id=f.type_id ORDER BY t.label,f.weight,f.id')->fetchAll();
    foreach($rows as $row){
        $out[]=$row+['key'=>'f_'.$row['id'],'block_kind'=>'material_field','view_keys'=>['f_'.$row['id']],'source'=>$row['required_flag']?'Обязательное':'Необязательное'];
    }
    return $out;
}
function field_registry_kind_labels(): array
{
    return field_types()+['computed_toc'=>'Вычисляемое оглавление','html'=>'Форматированный текст','image'=>'Изображение','user'=>'Пользователь','datetime'=>'Дата и время','status'=>'Статус'];
}

// Only stored configuration dependencies, not a claim about runtime visibility.
function field_block_match(array $field,array $block): ?string
{
    $kind=$block['kind']??'';
    if((int)$field['id']>0){
        if($kind==='material_common_field'&&!empty($field['shared_key'])&&$field['shared_key']===($block['body']??null)){return 'direct';}
        if($kind==='material_field'&&(string)$field['id']===(string)($block['body']??'')){return 'direct';}
        if(!$field['public_flag']){return null;}
        if($kind==='material_fields'){
            $group=$block['options']['group']??block_options($block['body']??'')['group']??null;
            return block_group_fields([$field],$group)?'group':null;
        }
        if($kind==='material_subtitle'&&$field['machine_name']==='subtitle'&&in_array($field['field_type'],['text','textarea'],true)){return 'group';}
        if($kind==='material_outgoing'&&($field['field_type']==='entity_reference'||$field['machine_name']==='see_also')){return 'group';}
        return null;
    }
    if($kind===$field['block_kind']){return 'direct';}
    if($kind==='material_metadata'&&$field['machine_name']==='material_date'){return 'group';}
    return null;
}
function field_view_roles(array $config,array $keys): array
{
    $out=[];
    foreach(['columns'=>'Вывод','filters'=>'Публичный фильтр'] as $k=>$label){
        if(is_array($config[$k]??null)&&array_intersect($keys,$config[$k])){$out[]=$label;}
    }
    if(in_array($config['sort']??null,$keys,true)){$out[]='Сортировка';}
    foreach(is_array($config['conditions']??null)?$config['conditions']:[] as $c){
        if(is_array($c)&&in_array($c['field']??null,$keys,true)){$out[]='Условие отбора';break;}
    }
    return $out;
}
function field_registry_context(): array
{
    $layouts=[];$invalid=[];
    $settings=site_settings();
    $placements=blocks_list();
    foreach($placements as &$p){$p['options']=block_options($settings['placement_options_'.$p['placement_id']]??'');}
    unset($p);
    foreach($settings as $key=>$value){
        if(!$target=layout_parse_key((string)$key)){continue;}
        if($value===''||$target['stage']!=='active'){continue;}
        try{$layouts[]=$target+['items'=>layout_decode($value)['items']];}catch(Throwable $e){$invalid[]=(string)$key;}
    }
    $views=[];
    foreach(views_list() as $view){
        try{$views[]=$view+['config'=>view_decode($view)];}catch(Throwable $e){$invalid[]='Массив №'.$view['id'];}
    }
    return ['blocks'=>block_library_list(),'placements'=>$placements,'layouts'=>$layouts,'views'=>$views,'invalid'=>$invalid,'settings'=>$settings];
}
function field_registry_usage(array $field,array $context): array
{
    $blocks=[];$views=[];
    foreach($context['views'] as $view){
        $roles=field_view_roles($view['config'],$field['view_keys']);
        if($roles){$views[(int)$view['id']]=$view+['roles'=>$roles];}
    }
    if((int)$field['id']>0&&isset($context['settings'])){$field['shared_key']=field_shared_key($context['settings'],(int)$field['id']);}
    foreach($context['blocks'] as $block){
        $match=field_block_match($field,$block);
        if(!$match&&$block['kind']==='view'&&isset($views[(int)$block['view_id']])){$match='view';}
        if($match){$blocks[(int)$block['id']]=$block+['match'=>$match];}
    }
    // A local group can include fields excluded by the library, or vice versa.
    $byId=array_column($context['blocks'],null,'id');
    $libraryMatches=$blocks;
    $matches=static function(int $id,array $p)use($field,$byId,$libraryMatches,&$blocks):bool{
        if(!isset($p['options']['group'])||($byId[$id]['kind']??'')!=='material_fields'){return isset($libraryMatches[$id]);}
        if(!field_block_match($field,['options'=>$p['options']]+$byId[$id])){return false;}
        $blocks[$id]=$byId[$id]+['match'=>'group'];
        return true;
    };
    $placements=[];$layouts=[];$excluded=[];
    foreach($context['placements'] as $p){
        if($matches((int)$p['id'],$p)){$placements[]=$p;}
    }
    foreach($context['layouts'] as $layout){
        foreach($layout['items'] as $p){
            if(!$matches((int)$p['block_id'],$p)||$layout['stage']!=='active'){continue;}
            $row=$layout+['placement'=>$p];$block=$blocks[(int)$p['block_id']];
            if(isset($context['settings'])){
                $row['explanation']=layout_placement_explanation($layout['scope'],$layout['level'],$layout['id'],$p,$block,$context['settings'],$field);
                if(str_starts_with($row['explanation'],'Не отображается:')){$excluded[]=$row;continue;}
            }
            $layouts[]=$row;
        }
    }
    return ['blocks'=>$blocks,'views'=>$views,'placements'=>$placements,'layouts'=>$layouts,'excluded'=>$excluded];
}
// A permanently deleted field has no remaining direct layout identity.
function field_layout_forget(PDO $pdo,string $identity): void
{
    if(!preg_match('/\A(?:f_[1-9][0-9]*|c_[a-f0-9]{32})\z/D',$identity)){throw new InvalidArgumentException('Некорректный идентификатор поля.');}
    foreach(site_settings() as $key=>$value){
        if(!preg_match('/\Afield_elements_layout_material(?:_(?:type|page)_[1-9][0-9]*)?_active\z/D',(string)$key)){continue;}
        $config=json_decode($value,true);
        if(!is_array($config)||!array_key_exists($identity,$config)){continue;}
        unset($config[$identity]);
        if($config){$pdo->prepare('UPDATE cms_settings SET value=? WHERE name=?')->execute([json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$key]);}
        else{$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    }
}
function field_delete_dependencies(int $id): array
{
    if($id<1){throw new InvalidArgumentException('Стандартное поле удалить нельзя.');}
    $out=[];
    $q=database()->prepare("SELECT label FROM cms_blocks WHERE kind='material_field' AND body=?");$q->execute([(string)$id]);
    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $label){$out[]='Блок: '.$label;}
    foreach(views_list() as $view){
        try{$config=view_decode($view);}catch(Throwable $e){$out[]='Повреждённые настройки Arrays: '.$view['label'];continue;}
        if(field_view_roles($config,['f_'.$id])){$out[]='Массив: '.$view['label'];}
    }
    return $out;
}
function field_require_deletable(int $id): void
{
    if($deps=field_delete_dependencies($id)){throw new InvalidArgumentException('Сначала устраните зависимости: '.implode('; ',$deps).'.');}
}


function field_registry_usage_summary(array $usage): string
{
    $parts=[];
    $direct=count(array_filter($usage['blocks'],static fn($b)=>$b['match']==='direct'));
    $conditional=count($usage['blocks'])-$direct;
    if($direct){$parts[]='Отдельные блоки: '.$direct;}
    if($conditional){$parts[]='Через группы или массивы: '.$conditional;}
    foreach(['placements'=>'Обычные размещения','layouts'=>'Возможные размещения в компоновках','views'=>'Массивы'] as $key=>$label){
        if($count=count($usage[$key])){$parts[]=$label.': '.$count;}
    }
    return $parts?implode('; ',$parts):'Нет зарегистрированных зависимостей';
}

// Pair identical placements without conflating genuinely different positions/settings.
function field_layout_usage_groups(array $rows): array
{
    $groups=[];
    foreach($rows as $r){
        $key=json_encode([$r['scope'],$r['level'],$r['id'],$r['placement']],JSON_THROW_ON_ERROR);
        if(!isset($groups[$key])){$groups[$key]=$r+['active_count'=>0,'draft_count'=>0];}
        $groups[$key][$r['stage']==='active'?'active_count':'draft_count']++;
    }
    return array_values($groups);
}

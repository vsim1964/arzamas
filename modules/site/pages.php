<?php
declare(strict_types=1);

// Stable page-type codes are shared by routing, aliases, menus and block visibility.
// Source is a data category, not a content type or a template.
function page_registry(): array
{
    return [
        'home'=>['label'=>'Главная страница','source'=>'Настраиваемый источник','script'=>'index.php','identity'=>null,'alias'=>false,'template'=>'home'],
        'catalog'=>['label'=>'Каталог материалов','source'=>'Выборка материалов','script'=>'catalog.php','identity'=>null,'alias'=>true,'template'=>'catalog'],
        'section'=>['label'=>'Раздел материалов','source'=>'Тип материала','script'=>'catalog.php','identity'=>'type','alias'=>true,'template'=>'catalog'],
        'material'=>['label'=>'Страница материала','source'=>'Материал','script'=>'material.php','identity'=>'id','alias'=>true,'template'=>'material'],
        'taxonomy'=>['label'=>'Каталог словарей','source'=>'Список словарей','script'=>'taxonomy.php','identity'=>null,'alias'=>true,'template'=>'taxonomy'],
        'vocabulary'=>['label'=>'Страница словаря','source'=>'Словарь','script'=>'vocabulary.php','identity'=>'id','alias'=>true,'template'=>'vocabulary'],
        'term'=>['label'=>'Страница термина','source'=>'Термин и связанные материалы','script'=>'term.php','identity'=>'id','alias'=>true,'template'=>'term'],
        'search'=>['label'=>'Страница поиска','source'=>'Поисковая выборка','script'=>'search.php','identity'=>null,'alias'=>true,'template'=>'search'],
        'views'=>['label'=>'Каталог представлений','source'=>'Список представлений','script'=>'views.php','identity'=>null,'alias'=>true,'template'=>'views'],
        'view'=>['label'=>'Страница представления','source'=>'Представление','script'=>'view.php','identity'=>'name','alias'=>true,'template'=>'view-results'],
    ];
}

function page_type_labels(bool $aliasOnly=false): array
{
    $out=[];
    foreach(page_registry() as $kind=>$def){if(!$aliasOnly||$def['alias']){$out[$kind]=$def['label'];}}
    return $out;
}

function page_system_path(string $kind,int $id=0,?string $name=null): ?string
{
    $def=page_registry()[$kind]??null;if(!$def){return null;}
    if($def['identity']===null){return $id===0?($kind==='home'?'':$def['script']):null;}
    if($id<1){return null;}
    if($def['identity']==='name'){
        return $name!==null&&preg_match('/\A[a-z][a-z0-9_]{0,63}\z/D',$name)?$def['script'].'?name='.rawurlencode($name):null;
    }
    return $def['script'].'?'.$def['identity'].'='.$id;
}

// Canonical identity is separated from query parameters such as pagination and search.
function page_path_parts(string $path): array
{
    $parts=explode('?',$path,2);$script=$parts[0];$params=$parts[1]??'';
    $identity=null;
    if(in_array($script,['material.php','term.php','vocabulary.php'],true)){$identity='id';}
    elseif($script==='view.php'){$identity='name';}
    elseif($script==='catalog.php'){$identity='type';}
    if($identity===null){return [$script,$params];}
    $rest=[];$value=null;
    foreach($params===''?[]:explode('&',$params) as $part){
        $kv=explode('=',$part,2);
        if($kv[0]===$identity&&$value===null){$value=$kv[1]??'';}else{$rest[]=$part;}
    }
    if($script==='catalog.php'&&($value===null||$value==='0'||$value==='')){return [$script,implode('&',$rest)];}
    if($value===null){return [$path,''];}
    return [$script.'?'.$identity.'='.$value,implode('&',$rest)];
}

function page_is_system_path(string $path): bool
{
    $script=explode('?',$path,2)[0];
    foreach(page_registry() as $kind=>$def){if($kind!=='home'&&$script===$def['script']){return true;}}
    return false;
}

function page_target_context(string $kind,int $id=0,string $name=''): array
{
    if(!isset(page_registry()[$kind])){throw new InvalidArgumentException('Неизвестный тип страницы.');}
    $context=['scope'=>$kind];
    if(page_registry()[$kind]['identity']!==null&&$id>0){$context['page_id']=$id;}
    if($kind==='view'){$context['key']=$name;}
    elseif(in_array($kind,['material','term','vocabulary','section'],true)){$context['key']=(string)$id;}
    return $context;
}

// Optional instance defaults are data, not an executable profile. Database settings take precedence.
function page_catalog_site_defaults(): array
{
    static $defaults=null;
    if($defaults!==null){return $defaults;}
    $path=CMS_ROOT.'/site/config/catalog.json';
    $defaults=[];
    if(is_file($path)&&!is_link($path)&&filesize($path)<=65536){
        try{$raw=json_decode((string)file_get_contents($path),true,32,JSON_THROW_ON_ERROR);if(is_array($raw)){$defaults=$raw;}}
        catch(Throwable $error){error_log('CMS catalog configuration: invalid instance defaults');}
    }
    return $defaults;
}
function page_catalog_normalize(array $raw,array $types,bool $strict=false): array
{
    $known=array_column($types,null,'machine_name');
    $mode=$raw['home']??'latest';$scope=$raw['scope']??'all';
    if(!in_array($mode,['latest','alphabetical'],true)||!in_array($scope,['all','selected'],true)){
        if($strict){throw new InvalidArgumentException('Недопустимый режим каталога.');}
        $mode='latest';$scope='all';
    }
    $names=[];$labels=[];
    foreach(is_array($raw['types']??null)?$raw['types']:[] as $name){
        if(is_string($name)&&isset($known[$name])){$names[$name]=$name;}
        elseif($strict){throw new InvalidArgumentException('Неизвестный тип материала.');}
    }
    if($strict&&$scope==='selected'&&!$names){throw new InvalidArgumentException('Выберите хотя бы один тип материала.');}
    foreach(is_array($raw['labels']??null)?$raw['labels']:[] as $name=>$label){
        if(!isset($known[$name])){if($strict){throw new InvalidArgumentException('Неизвестный раздел.');}continue;}
        if(!is_string($label)){if($strict){throw new InvalidArgumentException('Некорректное название раздела.');}continue;}
        $label=trim($label);if($label===''){continue;}
        if(!valid_label($label)){if($strict){throw new InvalidArgumentException('Название раздела: до 160 символов.');}continue;}
        $labels[$name]=$label;
    }
    return ['home'=>$mode,'scope'=>$scope,'types'=>array_values($names),'labels'=>$labels];
}
function page_catalog_config(array $settings,array $types): array
{
    $raw=page_catalog_site_defaults();
    // Old explicit "general" choice takes precedence over instance defaults until saved in the new format.
    if(($settings['catalog_profile']??'')==='general'){$raw=[];}
    if(isset($settings['catalog_config'])){
        try{$saved=json_decode($settings['catalog_config'],true,32,JSON_THROW_ON_ERROR);if(is_array($saved)){$raw=$saved;}}
        catch(Throwable $error){error_log('CMS catalog configuration: invalid saved settings');}
    }
    return page_catalog_normalize($raw,$types);
}
function page_catalog_profile(array $settings,array $types): string
{
    return page_catalog_config($settings,$types)['home']==='alphabetical'?'alphabetical':'general';
}
function page_catalog_sections(array $settings,array $types): array
{
    return page_catalog_config($settings,$types)['labels'];
}
function page_catalog_default_types(array $settings,array $types): array
{
    $config=page_catalog_config($settings,$types);
    return $config['scope']==='selected'?$config['types']:[];
}
function page_catalog_letters(): array
{
    return array_merge(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),['latin','other']);
}
function page_catalog_url(string $letter='',int $type=0,int $page=1): string
{
    $params=[];
    if($type>0){$params['type']=$type;}
    if($letter!==''){$params['letter']=$letter;}
    if($page>1){$params['page']=$page;}
    return url('catalog.php'.($params?'?'.http_build_query($params):''));
}
function page_catalog_filter(string $letter): string
{
    return in_array($letter,page_catalog_letters(),true)?$letter:'';
}
function page_catalog_rows(string $letter,int $type,int $page,array $settings,array $types): array
{
    $conditions=["m.status='published'"];$args=[];
    if($type){$conditions[]='mt.type_id=?';$args[]=$type;}
    else{
        $config=page_catalog_config($settings,$types);$names=$config['types'];
        if($config['scope']==='selected'&&!$names){$conditions[]='1=0';}
        elseif($config['scope']==='selected'&&$names){$conditions[]='ct.machine_name IN ('.implode(',',array_fill(0,count($names),'?')).')';$args=array_merge($args,$names);}
    }
    $initial='UPPER(LEFT(LTRIM(m.title),1))';
    if($letter==='latin'){$conditions[]="$initial REGEXP '^[A-Z]$'";}
    elseif($letter==='other'){$conditions[]="$initial NOT REGEXP '^[А-ЯЁA-Z]$'";}
    elseif($letter!==''){$conditions[]="BINARY $initial=BINARY ?";$args[]=$letter;}
    $offset=(max(1,min(100000,$page))-1)*100;
    $q=database()->prepare('SELECT m.id,m.title,ct.label AS type_label FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types ct ON ct.id=mt.type_id WHERE '.implode(' AND ',$conditions).' ORDER BY m.title,m.id LIMIT 101 OFFSET '.$offset);
    $q->execute($args);return $q->fetchAll();
}
function page_catalog_title(?array $type,array $settings,array $types): string
{
    if(!$type){return 'Алфавитный указатель';}
    return page_catalog_sections($settings,$types)[$type['machine_name']]??$type['label'];
}


// Main-source blocks for the seven page types without granular context blocks.
function page_main_block_types(): array
{
    return [
        'page_home_main'=>['label'=>'Основное содержание главной','scopes'=>['home']],
        'page_catalog_main'=>['label'=>'Каталог материалов: текущая выборка','scopes'=>['catalog','section']],
        'page_taxonomy_main'=>['label'=>'Каталог словарей: текущая выборка','scopes'=>['taxonomy']],
        'page_search_main'=>['label'=>'Поиск: форма и результаты','scopes'=>['search']],
        'page_views_main'=>['label'=>'Каталог представлений данных','scopes'=>['views']],
        'page_view_main'=>['label'=>'Текущее представление данных (Views)','scopes'=>['view']],
    ];
}
function page_main_block_kind(string $scope): ?string
{
    foreach(page_main_block_types() as $kind=>$def){if(in_array($scope,$def['scopes'],true)){return $kind;}}
    return null;
}
function page_main_renderer(string $slot,array $vars): Closure
{
    if(!in_array($slot,['home','catalog','taxonomy','search','views','material'],true)){throw new InvalidArgumentException('Неизвестный источник представления.');}
    return static function(array $context) use($slot,$vars): void{
        extract($vars,EXTR_SKIP);
        // Composed pages use the standard data renderer, not a legacy whole-page theme template.
        if(($context['layout_mode']??'')==='blocks'&&$slot==='catalog'){require CMS_ROOT.'/themes/base/templates/catalog.php';}
        else{require theme_template($slot);}
    };
}

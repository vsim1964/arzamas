<?php
declare(strict_types=1);

require_once __DIR__.'/options.php';
function block_regions(): array
{
    return array_map(static fn(array $region): string=>$region['label'],region_registry());
}

function block_registry(): array
{
    return [
        'text'=>['label'=>'Текст','category'=>'Пользовательские'],
        'html'=>['label'=>'Форматированный текст (HTML)','category'=>'Пользовательские'],
        'image_block'=>['label'=>'Изображение','category'=>'Пользовательские'],
        'view'=>['label'=>'Массив данных (Arrays)','category'=>'Источники данных'],
        'taxonomy'=>['label'=>'Словарь (список терминов)','category'=>'Источники данных'],
        'site_title'=>['label'=>'Название сайта','category'=>'Системные'],
        'site_logo'=>['label'=>'Логотип сайта','category'=>'Системные'],
        'search'=>['label'=>'Поиск по сайту','category'=>'Системные'],
        'alphabet'=>['label'=>'Алфавитная навигация','category'=>'Системные'],
        'login'=>['label'=>'Вход в управление','category'=>'Системные'],
        'site_map'=>['label'=>'Каталог словарей (ссылка)','category'=>'Системные'],
        'taxonomy_map'=>['label'=>'Карта сайта по словарям','category'=>'Системные'],
        'views_link'=>['label'=>'Каталог массивов (ссылка)','category'=>'Системные'],
        'site_footer'=>['label'=>'Название сайта и год','category'=>'Системные'],
        'menu'=>['label'=>'Меню','category'=>'Источники данных'],
        'menu_map'=>['label'=>'Карта сайта по меню','category'=>'Источники данных'],
        'material_title'=>['label'=>'Заголовок материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_subtitle'=>['label'=>'Подзаголовок материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_summary'=>['label'=>'Анонс материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_date'=>['label'=>'Дата публикации','category'=>'Контекстные: материал','context'=>'material'],
        'material_author'=>['label'=>'Публикатор (имя учётной записи)','category'=>'Контекстные: материал','context'=>'material'],
        'material_updated'=>['label'=>'Дата изменения','category'=>'Контекстные: материал','context'=>'material'],
        'material_status'=>['label'=>'Статус материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_common_field'=>['label'=>'Общее поле','category'=>'Контекстные: материал','context'=>'material'],
        'material_field'=>['label'=>'Отдельное дополнительное поле','category'=>'Контекстные: материал','context'=>'material'],
        'material_text'=>['label'=>'Текст материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_toc'=>['label'=>'Оглавление материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_image'=>['label'=>'Основное изображение материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_sidebar_image'=>['label'=>'Прежнее дополнительное изображение материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_fields'=>['label'=>'Группа отображаемых полей','category'=>'Контекстные: материал','context'=>'material'],
        'material_terms'=>['label'=>'Классификация материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_outgoing'=>['label'=>'Прямые связи материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_incoming'=>['label'=>'Обратные связи материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_type_label'=>['label'=>'Тип материала','category'=>'Контекстные: материал','context'=>'material'],
        'material_metadata'=>['label'=>'Тип и дата материала','category'=>'Контекстные: материал','context'=>'material'],
        'vocabulary_title'=>['label'=>'Название словаря','category'=>'Контекстные: словарь','context'=>'vocabulary'],
        'vocabulary_description'=>['label'=>'Описание словаря','category'=>'Контекстные: словарь','context'=>'vocabulary'],
        'vocabulary_terms'=>['label'=>'Дерево терминов словаря','category'=>'Контекстные: словарь','context'=>'vocabulary'],
        'term_title'=>['label'=>'Название термина','category'=>'Контекстные: термин','context'=>'term'],
        'term_description'=>['label'=>'Описание термина','category'=>'Контекстные: термин','context'=>'term'],
        'term_children'=>['label'=>'Дочерние термины','category'=>'Контекстные: термин','context'=>'term'],
        'term_path'=>['label'=>'Навигационная цепочка термина','category'=>'Контекстные: термин','context'=>'term'],
        'term_materials'=>['label'=>'Материалы текущего термина','category'=>'Контекстные: термин','context'=>'term'],
    ]+array_map(static fn($d)=>$d+['category'=>'Источники страниц'],page_main_block_types())+(function_exists('extension_block_registry')?extension_block_registry():[]);
}
function block_categories(): array
{
    return ['Системные','Пользовательские','Источники данных','Контекстные: материал','Контекстные: словарь','Контекстные: термин','Источники страниц','Расширения'];
}
function block_context_kind(string $kind): ?string
{
    return block_registry()[$kind]['context']??null;
}
function block_context_scope_compatible(string $kind,string $scope): bool
{
    $def=block_registry()[$kind]??null;if(!$def){return false;}
    if(isset($def['scopes'])){return $scope==='all'||in_array($scope,$def['scopes'],true);}
    $required=block_context_kind($kind);
    return $required===null||$scope==='all'||$scope===$required||($required==='material'&&$scope==='home');
}
function block_context_available(string $kind,array $context): bool
{
    if(isset(page_main_block_types()[$kind])){
        if($kind==='page_home_main'&&!empty($context['material_page'])&&!empty($context['layout_has_material_parts'])){return false;}
        return ($context['layout_mode']??'')==='blocks'&&page_main_block_kind($context['scope']??'')===$kind&&is_callable($context['main_renderer']??null);
    }
    $required=block_context_kind($kind);
    if($required===null){return true;}
    $source=$context['source']??null;
    if(!is_array($source)||($source['kind']??null)!==$required||!is_array($source['row']??null)){return false;}
    $row=$source['row'];$id=(int)($row['id']??0);$scope=$context['scope']??'';
    if($id<1||($required==='material'&&($row['status']??null)!=='published')){return false;}
    if($scope==='home'){return $required==='material'&&!empty($context['material_page']);}
    return $scope===$required&&(string)$id===(string)($context['key']??'');
}
function block_kinds(): array
{
    return array_map(static fn(array $d): string=>$d['label'],block_registry());
}
function taxonomy_block_formats(): array
{
    return ['list'=>'Вертикальный список','comma'=>'Через запятую','cloud'=>'Облако тегов'];
}

function taxonomy_block_format(mixed $value): string
{
    return is_string($value)&&isset(taxonomy_block_formats()[$value])?$value:'list';
}

function block_definition_defaults(): array
{
    return ['label'=>'','kind'=>'text','body'=>'','view_id'=>null,'vocabulary_id'=>null,'enabled'=>1,'show_title'=>1,'item_limit'=>5];
}
function placement_defaults(): array
{
    return ['region'=>'left','weight'=>10,'enabled'=>1,'show_title'=>1,'page_scope'=>'all','page_key'=>'','material_type_id'=>null];
}
function block_library_list(): array
{
    return database()->query('SELECT b.*,(SELECT COUNT(*) FROM cms_block_placements p WHERE p.block_id=b.id) AS placement_count FROM cms_blocks b ORDER BY b.label,b.id')->fetchAll();
}

function block_scopes(): array
{
    return ['all'=>'Все публичные страницы']+page_type_labels();
}

function block_defaults(): array
{
    return ['label'=>'','kind'=>'text','body'=>'','view_id'=>null,'vocabulary_id'=>null,'region'=>'left','weight'=>10,'enabled'=>1,'show_title'=>1,'page_scope'=>'all','page_key'=>'','material_type_id'=>null,'item_limit'=>5];
}

function blocks_list(bool $enabledOnly=false): array
{
    return database()->query('SELECT b.id,b.label,b.kind,b.body,b.view_id,b.vocabulary_id,b.item_limit,b.enabled AS block_enabled,p.id AS placement_id,p.region,p.weight,p.enabled,p.show_title,p.page_scope,p.page_key,p.material_type_id FROM cms_block_placements p JOIN cms_blocks b ON b.id=p.block_id'.($enabledOnly?' WHERE p.enabled=1 AND b.enabled=1':'').' ORDER BY p.weight,p.id')->fetchAll();
}

function block_find(int $id): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_blocks WHERE id=?');
    $stmt->execute([$id]);return $stmt->fetch()?:null;
}

function block_next_weight(string $region): int
{
    $stmt=database()->prepare('SELECT COALESCE(MAX(weight),0) FROM cms_block_placements WHERE region=?');
    $stmt->execute([$region]);return min(10000,max(0,(int)$stmt->fetchColumn())+10);
}

// Explicit page context comes only from successful public controllers, not raw request URLs.
function block_matches(array $block,array $context): bool
{
    if(!$block['enabled']||!($block['block_enabled']??1)||!isset($context['scope'])||$context['scope']==='all'||!isset(block_scopes()[$context['scope']])){return false;}
    if(!region_available($block['region'],$context)||!block_context_available((string)($block['kind']??''),$context)){return false;}
    if($block['page_scope']!=='all'&&$block['page_scope']!==$context['scope']){return false;}
    if($block['page_key']!==''&&(string)($context['key']??'')!==$block['page_key']){return false;}
    if($block['material_type_id']!==null&&($context['scope']!=='material'||(int)($context['type_id']??0)!==(int)$block['material_type_id'])){return false;}
    return true;
}

function block_normalize(array $raw,array $views,array $vocabs,array $types): array
{
    $data=block_defaults();
    foreach(['label','kind','body','region','page_scope','page_key'] as $key){
        if(!is_string($raw[$key]??null)){throw new InvalidArgumentException('Некорректные настройки блока.');}
        $data[$key]=$key==='body'?$raw[$key]:trim($raw[$key]);
    }
    if(!valid_label($data['label'])||strlen($data['body'])>60000||preg_match('//u',$data['body'])!==1){throw new InvalidArgumentException('Проверьте название и текст блока.');}
    if(!isset(block_kinds()[$data['kind']],block_regions()[$data['region']],block_scopes()[$data['page_scope']])){throw new InvalidArgumentException('Проверьте вид блока, регион и видимость.');}
    foreach(['weight'=>[-10000,10000],'item_limit'=>[1,20]] as $key=>$bounds){
        $value=filter_var($raw[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$bounds[0],'max_range'=>$bounds[1]]]);
        if($value===false){throw new InvalidArgumentException('Порядок: от −10000 до 10000; число материалов: от 1 до 20.');}
        $data[$key]=$value;
    }
    foreach(['enabled','show_title'] as $key){$data[$key]=in_array($raw[$key]??null,['1',1,true],true)?1:0;}
    foreach(['view_id'=>$views,'vocabulary_id'=>$vocabs,'material_type_id'=>$types] as $key=>$rows){
        $value=$raw[$key]??'';
        if(($key==='view_id'&&$data['kind']!=='view')||($key==='vocabulary_id'&&$data['kind']!=='taxonomy')){continue;}
        if($value===''||$value===null||$value==='0'||$value===0){continue;}
        $id=material_id($value);
        if(!$id||!in_array($id,array_map('intval',array_column($rows,'id')),true)){throw new InvalidArgumentException('Выбранный источник или тип материала не найден.');}
        $data[$key]=$id;
    }
    if($data['kind']==='text'&&trim($data['body'])===''){throw new InvalidArgumentException('Введите текст блока.');}
    if($data['kind']==='html'||($data['kind']==='site_footer'&&trim($data['body'])!=='')){
        if(trim($data['body'])===''){throw new InvalidArgumentException('Введите форматированный текст.');}
        if(!class_exists('DOMDocument')){throw new InvalidArgumentException('Для HTML-блока требуется расширение PHP DOM.');}
        $data['body']=rich_clean($data['body']);
        if(trim($data['body'])===''||strlen($data['body'])>60000){throw new InvalidArgumentException('HTML-блок пуст или превышает допустимый объём после очистки.');}
    }elseif($data['kind']==='image_block'){
        $path=image_path($data['body']);if(!$path||!is_file($path)||is_link($path)){throw new InvalidArgumentException('Выберите загруженное изображение.');}
    }elseif(in_array($data['kind'],['menu','menu_map'],true)){
        $menuId=material_id($data['body']);
        if(!$menuId||!menu_find($menuId)){throw new InvalidArgumentException('Выберите существующее меню.');}
        $data['body']=(string)$menuId;
    }elseif($data['kind']==='material_common_field'){
        if(!common_field_key($data['body'])||!isset(common_field_catalog()[$data['body']])){throw new InvalidArgumentException('Выберите общее поле.');}
    }elseif($data['kind']==='material_field'){
        $fieldId=material_id($data['body']);
        $q=database()->prepare('SELECT id FROM cms_content_fields WHERE id=? AND public_flag=1 AND '.field_enabled_sql('cms_content_fields'));$q->execute([$fieldId]);
        if(!$fieldId||!$q->fetchColumn()){throw new InvalidArgumentException('Выберите публичное дополнительное поле.');}
        $data['body']=(string)$fieldId;
    }elseif($data['kind']==='material_fields'){
        $options=block_options($data['body']);
        $data['body']=isset($options['group'])?json_encode(['group'=>$options['group']],JSON_THROW_ON_ERROR):'';
    }elseif($data['kind']==='taxonomy'){
        // Stored in the existing block body, no schema migration.
        $data['body']=taxonomy_block_format($data['body']);
    }elseif($data['kind']!=='text'){$data['body']='';}
    if(($data['kind']==='view'&&!$data['view_id'])||($data['kind']==='taxonomy'&&!$data['vocabulary_id'])){throw new InvalidArgumentException('Выберите источник содержимого блока.');}
    if(!region_scope_compatible($data['region'],$data['page_scope'])){throw new InvalidArgumentException('Этот регион доступен только на странице материала или на главной с материалом в качестве источника.');}
    if($data['material_type_id']!==null&&!in_array($data['page_scope'],['all','material'],true)){throw new InvalidArgumentException('Ограничение по типу применимо только к страницам материалов.');}
    if($data['page_key']!==''){
        if($data['page_scope']==='view'){
            if(!valid_machine_name($data['page_key'])){throw new InvalidArgumentException('Укажите системное имя массива.');}
        }elseif(in_array($data['page_scope'],['material','term','vocabulary','section'],true)){
            $id=material_id($data['page_key']);
            if(!$id){throw new InvalidArgumentException('Укажите положительный ID страницы.');}
            $data['page_key']=(string)$id;
        }else{throw new InvalidArgumentException('Идентификатор страницы допустим только для материала, термина, словаря, массива или раздела.');}
    }
    return $data;
}

function block_definition_normalize(array $raw,array $views,array $vocabs): array
{
    $merged=array_replace(block_defaults(),array_intersect_key($raw,block_definition_defaults()));
    return array_intersect_key(block_normalize($merged,$views,$vocabs,[]),block_definition_defaults());
}
function block_save(int $id,array $data): int
{
    $keys=array_keys(block_definition_defaults());
    $values=array_map(fn($key)=>$data[$key],$keys);
    $pdo=database();
    if($id){
        $sql='UPDATE cms_blocks SET '.implode(',',array_map(fn($key)=>$key.'=?',$keys)).' WHERE id=?';
        $values[]=$id;$pdo->prepare($sql)->execute($values);return $id;
    }
    // Old placement columns are retained only for schema compatibility.
    $row=array_replace(block_defaults(),array_intersect_key($data,block_definition_defaults()));
    $keys=array_keys($row);
    $pdo->prepare('INSERT INTO cms_blocks('.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys),'?')).')')->execute(array_values($row));
    return (int)$pdo->lastInsertId();
}
function placement_find(int $id): ?array
{
    $q=database()->prepare('SELECT * FROM cms_block_placements WHERE id=?');$q->execute([$id]);return $q->fetch()?:null;
}
function placement_normalize(array $raw,array $types): array
{
    // Reuse the established region, scope and identifier validation.
    $test=array_replace(block_defaults(),['label'=>'Placement','body'=>'Placement'],array_intersect_key($raw,placement_defaults()));
    return array_intersect_key(block_normalize($test,[],[],$types),placement_defaults());
}
function placement_save(int $id,int $blockId,array $data): int
{
    $block=block_find($blockId);
    if(!$block||!block_context_scope_compatible($block['kind'],$data['page_scope'])){throw new InvalidArgumentException('Контекст блока несовместим с выбранным типом страницы.');}
    $keys=array_keys(placement_defaults());$values=array_map(fn($key)=>$data[$key],$keys);$pdo=database();
    if($id){
        $values[]=$id;$values[]=$blockId;
        $pdo->prepare('UPDATE cms_block_placements SET '.implode(',',array_map(fn($k)=>$k.'=?',$keys)).' WHERE id=? AND block_id=?')->execute($values);
        return $id;
    }
    $pdo->prepare('INSERT INTO cms_block_placements(block_id,'.implode(',',$keys).') VALUES('.implode(',',array_fill(0,count($keys)+1,'?')).')')->execute(array_merge([$blockId],$values));
    return (int)$pdo->lastInsertId();
}
function block_legacy_placement(array $row): array
{
    foreach(['id','region','weight','show_title','page_scope','page_key','material_type_id'] as $key){if(!array_key_exists($key,$row)){throw new InvalidArgumentException('Некорректная запись блока в резервной копии.');}}
    return ['id'=>$row['id'],'block_id'=>$row['id'],'region'=>$row['region'],'weight'=>$row['weight'],'enabled'=>1,'show_title'=>$row['show_title'],'page_scope'=>$row['page_scope'],'page_key'=>$row['page_key'],'material_type_id'=>$row['material_type_id']];
}

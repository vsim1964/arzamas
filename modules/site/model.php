<?php
declare(strict_types=1);

function site_target_kinds(): array
{
    return page_type_labels()+['external'=>'Внешняя ссылка'];
}
function site_target_options(): array
{
    $pdo=database();
    return [
        'material'=>$pdo->query("SELECT m.id,m.title AS label,t.label AS material_type FROM cms_materials m JOIN cms_material_type_map mt ON mt.material_id=m.id JOIN cms_content_types t ON t.id=mt.type_id WHERE m.status='published' ORDER BY m.title,m.id")->fetchAll(),
        'term'=>$pdo->query('SELECT id,label FROM cms_terms ORDER BY label,id')->fetchAll(),
        'vocabulary'=>$pdo->query('SELECT id,label FROM cms_vocabularies ORDER BY label,id')->fetchAll(),
        'view'=>$pdo->query('SELECT id,label,machine_name FROM cms_views WHERE enabled=1 ORDER BY label,id')->fetchAll(),
        'section'=>$pdo->query('SELECT id,label,machine_name FROM cms_content_types ORDER BY label,id')->fetchAll(),
    ];
}
function site_target_path(string $kind,int $id=0,string $external=''): ?string
{
    if($kind==='external'){return valid_external_link($external)?$external:null;}
    $def=page_registry()[$kind]??null;if(!$def){return null;}
    if($def['identity']===null){return page_system_path($kind,$id);}
    if($id<1){return null;}
    switch($kind){
        case 'material':return material_find($id,true)?page_system_path($kind,$id):null;
        case 'term':return taxonomy_term($id)?page_system_path($kind,$id):null;
        case 'vocabulary':return vocabulary($id)?page_system_path($kind,$id):null;
        case 'section':return content_type($id)?page_system_path($kind,$id):null;
        case 'view':$v=view_find($id);return $v&&$v['enabled']?page_system_path($kind,$id,$v['machine_name']):null;
        default:return null;
    }
}
function valid_external_link(string $url): bool
{
    return strlen($url)<=2048&&filter_var($url,FILTER_VALIDATE_URL)!==false&&in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)&&!preg_match('/[\x00-\x20\x7f]/',$url);
}
function valid_alias(string $slug): bool
{
    if(strlen($slug)>160||!preg_match('/\A[a-z0-9]+(?:[-_][a-z0-9]+)*(?:\/[a-z0-9]+(?:[-_][a-z0-9]+)*)*\z/D',$slug)){return false;}
    $first=explode('/',$slug)[0];
    return !in_array($first,['admin','install','assets','themes','uploads','config','core','modules','database','docs','tests','backup','site'],true);
}
// Transliterate Russian titles deterministically, independently of the server locale.
function material_slug_base(string $title): string
{
    $letters=['а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'yo','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y','к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f','х'=>'kh','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya'];
    $upper=preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY);
    $letters+=array_combine($upper,array_values($letters));
    $slug=strtr($title,$letters);
    // Optional Latin diacritics normalization; Cyrillic does not depend on iconv.
    if(function_exists('iconv')){
        $ascii=@iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$slug);
        if(is_string($ascii)){$slug=$ascii;}
    }
    $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower($slug))??'','-');
    $slug=rtrim(substr($slug,0,140),'-');
    if($slug===''||!valid_alias($slug)||in_array($slug,['tools','cgi-bin'],true)){$slug=$slug===''?'material':'material-'.$slug;}
    return $slug;
}

function material_slug_candidate(string $base,int $number): string
{
    return $number===1?$base:$base.'-'.$number;
}

function material_ensure_alias(PDO $pdo,int $id,string $title): string
{
    $find=$pdo->prepare("SELECT slug FROM cms_aliases WHERE target_kind='material' AND target_id=?");
    $find->execute([$id]);$existing=$find->fetchColumn();$find->closeCursor();
    if($existing!==false){return (string)$existing;}
    $base=material_slug_base($title);
    $insert=$pdo->prepare("INSERT INTO cms_aliases(slug,target_kind,target_id) VALUES(?,'material',?)");
    for($number=1;$number<=100000;$number++){
        $slug=material_slug_candidate($base,$number);
        try{$insert->execute([$slug,$id]);return $slug;}
        catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)!==1062){throw $error;}
            // A simultaneous writer may already have assigned this material its address.
            $find->execute([$id]);$existing=$find->fetchColumn();$find->closeCursor();
            if($existing!==false){return (string)$existing;}
        }
    }
    throw new RuntimeException('Не удалось подобрать уникальный адрес материала.');
}

function material_backfill_aliases(PDO $pdo): void
{
    $rows=$pdo->query("SELECT m.id,m.title FROM cms_materials m LEFT JOIN cms_aliases a ON a.target_kind='material' AND a.target_id=m.id WHERE a.id IS NULL ORDER BY m.id")->fetchAll();
    foreach($rows as $row){material_ensure_alias($pdo,(int)$row['id'],$row['title']);}
}

function material_alias(int $id): ?string
{
    $q=database()->prepare("SELECT slug FROM cms_aliases WHERE target_kind='material' AND target_id=?");
    $q->execute([$id]);$slug=$q->fetchColumn();return $slug===false?null:(string)$slug;
}

function alias_map(): array
{
    static $map=null;
    if($map!==null){return $map;}
    $map=[];
    try{
        if(!installed()||!materials_ready()){return $map;}
        // Canonical keys are derived from current targets. Deleted targets are ignored.
        $rows=database()->query("SELECT a.slug,a.target_kind,a.target_id,v.machine_name FROM cms_aliases a LEFT JOIN cms_views v ON a.target_kind='view' AND v.id=a.target_id")->fetchAll();
        foreach($rows as $r){
            $path=isset(page_type_labels(true)[$r['target_kind']])?page_system_path($r['target_kind'],(int)$r['target_id'],$r['machine_name']):null;
            if($path!==null&&valid_alias($r['slug'])){$map[$path]=$r['slug'];}
        }
    }catch(Throwable $e){error_log('CMS aliases: '.get_class($e));}
    return $map;
}
function public_path(string $path): string
{
    if(!page_is_system_path($path)){return $path;}
    if(function_exists('seo_settings')&&(seo_settings()['seo_url_mode']??'auto')==='system'){return $path;}
    [$key,$query]=page_path_parts($path);
    $slug=alias_map()[$key]??null;
    if($slug===null){return $path;}
    if(function_exists('apache_get_modules')&&!in_array('mod_rewrite',apache_get_modules(),true)){
        return 'route.php?path='.rawurlencode($slug).($query!==''?'&'.$query:'');
    }
    return $slug.($query!==''?'?'.$query:'');
}
function alias_find(string $slug): ?array
{
    $stmt=database()->prepare('SELECT * FROM cms_aliases WHERE slug=?');$stmt->execute([$slug]);return $stmt->fetch()?:null;
}
function menu_list(): array{return database()->query('SELECT * FROM cms_menus ORDER BY weight,id')->fetchAll();}
function menu_find(int $id): ?array
{
    $q=database()->prepare('SELECT * FROM cms_menus WHERE id=?');$q->execute([$id]);return $q->fetch()?:null;
}
function menu_items(int $id): array
{
    $q=database()->prepare('SELECT * FROM cms_menu_items WHERE menu_id=? ORDER BY weight,id');$q->execute([$id]);return $q->fetchAll();
}
function menu_valid_parent(array $rows,int $id,int $parent): bool
{
    if(!$parent){return true;}
    $parents=[];foreach($rows as $r){$parents[(int)$r['id']]=(int)($r['parent_id']??0);}
    $seen=[];
    while($parent){if($parent===$id||isset($seen[$parent])||!array_key_exists($parent,$parents)){return false;}$seen[$parent]=true;$parent=$parents[$parent];}
    return true;
}
function site_weight(string $raw): int
{
    $w=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>-10000,'max_range'=>10000]]);
    if($w===false){throw new InvalidArgumentException('Порядок: целое число от −10000 до 10000.');}return $w;
}
function search_materials(string $query,int $type,int $page): array
{
    $q=trim($query);
    if($q===''||strlen($q)>400||preg_match('//u',$q)!==1){return [];}
    $words=preg_split('/\s+/u',$q,-1,PREG_SPLIT_NO_EMPTY)?:[];
    if(count($words)>8){throw new InvalidArgumentException('Введите не более восьми слов.');}
    $where=["m.status='published'"];$params=[];
    if($type){$where[]='t.id=?';$params[]=$type;}
    foreach($words as $word){
        $where[]="(LOCATE(?,m.title)>0 OR LOCATE(?,m.body)>0 OR EXISTS (SELECT 1 FROM cms_field_values fv JOIN cms_content_fields f ON f.id=fv.field_id AND f.public_flag=1 AND ".field_enabled_sql()." AND f.type_id=t.id WHERE fv.material_id=m.id AND f.field_type<>'image' AND LOCATE(?,fv.field_value)>0) OR EXISTS (SELECT 1 FROM cms_material_terms mt JOIN cms_terms x ON x.id=mt.term_id WHERE mt.material_id=m.id AND LOCATE(?,x.label)>0) OR EXISTS (SELECT 1 FROM cms_material_references r JOIN cms_content_fields f ON f.id=r.field_id AND f.public_flag=1 AND ".field_enabled_sql()." AND f.type_id=t.id JOIN cms_materials target ON target.id=r.target_id AND target.status='published' WHERE r.source_id=m.id AND LOCATE(?,target.title)>0))";
        for($i=0;$i<5;$i++){$params[]=$word;}
    }
    $offset=(max(1,min(100000,$page))-1)*20;
    $stmt=database()->prepare('SELECT m.id,m.title,m.material_date,LEFT(m.body,360) AS excerpt,t.label AS type_label FROM cms_materials m JOIN cms_material_type_map mm ON mm.material_id=m.id JOIN cms_content_types t ON t.id=mm.type_id WHERE '.implode(' AND ',$where).' ORDER BY (LOCATE(?,m.title)>0) DESC,m.material_date DESC,m.id DESC LIMIT 21 OFFSET '.$offset);
    $params[]=$q;$stmt->execute($params);return material_excerpts($stmt->fetchAll());
}

function site_maintenance_active(): bool
{
    try{return installed()&&materials_ready()&&(site_settings()['maintenance']??'0')==='1';}
    catch(Throwable $e){error_log('CMS maintenance: '.get_class($e));return false;}
}

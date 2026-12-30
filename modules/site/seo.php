<?php
declare(strict_types=1);

// The public origin is explicit. Never construct it from Host or X-Forwarded-*.
function seo_base(string $raw): string
{
    $raw=trim($raw);
    if($raw===''){return '';}
    if(strlen($raw)>500||!preg_match('~\Ahttps?://(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:]+\])(?::[0-9]{1,5})?(?:/[a-z0-9_-]+)*/*\z~iD',$raw)||!filter_var($raw,FILTER_VALIDATE_URL)){
        throw new InvalidArgumentException('Укажите полный адрес сайта, например http://example.org/ или https://example.org/cms/. Без параметров и фрагмента.');
    }
    $parts=parse_url($raw);$port=$parts['port']??null;
    if($port!==null&&($port<1||$port>65535)){throw new InvalidArgumentException('Некорректный порт.');}
    return strtolower($parts['scheme']).'://'.strtolower($parts['host']).($port===null?'':':'.$port).rtrim($parts['path']??'','/').'/';
}

function seo_text(string $raw,int $limit=160): string
{
    $raw=html_entity_decode($raw,ENT_QUOTES|ENT_HTML5,'UTF-8');
    $raw=strip_tags(preg_replace('~<(script|style)\b[^>]*>.*?</\1\s*>~is',' ',$raw)??'');
    $raw=trim(preg_replace('/[\s\p{Z}\p{C}]+/u',' ',$raw)??'');
    if(preg_match('/\A.{0,'.$limit.'}\z/usD',$raw)){return $raw;}
    if(!preg_match('/\A.{1,'.($limit-1).'}/us',$raw,$m)){return '';}
    return rtrim($m[0]).'…';
}
function seo_settings(): array
{
    static $settings=null;
    if($settings!==null){return $settings;}
    if(!installed()){return [];}
    try{return $settings=site_settings();}catch(Throwable $e){return [];}
}
function seo_configured_base(array $settings): string
{
    try{return seo_base((string)($settings['seo_base']??''));}catch(InvalidArgumentException $e){return '';}
}
function seo_absolute(string $path,array $settings): string
{
    $base=seo_configured_base($settings);
    return $base===''?'':$base.ltrim($path,'/');
}
function seo_system_path(array $context,array $settings): ?string
{
    $scope=$context['scope']??'';
    if(!isset(page_registry()[$scope])){return null;}
    $id=(int)($context['page_id']??0);
    if(in_array($scope,['material','view'],true)&&($settings['home_kind']??'')===$scope&&(int)($settings['home_id']??0)===$id&&$id>0){
        return '';
    }
    return page_system_path($scope,$id,$scope==='view'?($context['key']??''):null);
}
function seo_canonical_path(array $context,array $settings): ?string
{
    $path=seo_system_path($context,$settings);
    if($path===null){return null;}
    // Pagination is a distinct set of results. A material's related-page
    // navigation is secondary; its preferred URL is always the article.
    $page=(int)($context['seo_page']??1);
    if($page>1&&!in_array($context['scope'],['material','vocabulary','taxonomy','views','search'],true)){
        $path.=($path===''?'?':(str_contains($path,'?')?'&':'?')).'page='.$page;
    }
    return public_path($path);
}
function seo_metadata(string $title,string $site,array $context,array $settings,bool $public): array
{
    $scope=$context['scope']??'';
    $source=$context['source']['row']??[];
    $isMaterial=($context['source']['kind']??'')==='material';
    $label=seo_text($title,255);$site=seo_text($site,255);
    if($label===''){$label=$site;}
    $full=$label===$site||$site===''?$label:$label.' — '.$site;
    $page=(int)($context['seo_page']??1);
    if($page>1&&!$isMaterial){$full.=' — страница '.$page;}
    $description='';
    if($isMaterial){$description=seo_text((string)($source['summary']??''));if($description===''){$description=seo_text((string)($source['body']??''));}}
    elseif(isset($context['seo_description'])){$description=seo_text((string)$context['seo_description']);}
    elseif(isset($source['description'])){$description=seo_text((string)$source['description']);}
    if($scope==='home'&&$page===1&&($settings['seo_description']??'')!==''){$description=seo_text($settings['seo_description']);}
    $blocked=!$public||$scope==='search'||!empty($context['seo_filtered'])||($settings['seo_noindex']??'0')==='1';
    $canonical='';
    // Filtered result sets have different contents: do not canonicalize them
    // to an unfiltered page. noindex is the chosen crawl/index policy.
    if($public&&$scope!=='search'&&empty($context['seo_filtered'])&&($path=seo_canonical_path($context,$settings))!==null){
        $canonical=seo_absolute($path,$settings);
    }
    $image='';
    if($public&&$isMaterial&&!empty($source['image_name'])&&image_path($source['image_name'])!==null){
        $image=seo_absolute('image.php?id='.(int)$source['id'],$settings);
    }
    $structured=null;
    if($canonical!==''&&!$blocked){
        if($isMaterial&&$scope!=='home'){
            $structured=['@context'=>'https://schema.org','@type'=>'Article','headline'=>$label,'mainEntityOfPage'=>$canonical];
            if($description!==''){$structured['description']=$description;}
            if($image!==''){$structured['image']=$image;}
        }elseif($scope==='home'&&$page===1){
            $structured=['@context'=>'https://schema.org','@type'=>'WebSite','name'=>$site,'url'=>$canonical];
        }
    }
    $meta=['structured'=>$structured,'title'=>$full,'label'=>$label,'site'=>$site,'description'=>$public?$description:'','canonical'=>$canonical,'noindex'=>$blocked,'image'=>$image,'type'=>$isMaterial&&$scope!=='home'?'article':'website','public'=>$public];
    if($isMaterial&&$scope!=='home'&&function_exists('geo_metadata')){$meta=geo_metadata($meta,$context['source'],$settings);}
    $meta['social']??=['title'=>$meta['label'],'description'=>$meta['description'],'image'=>$meta['image']?:geo_url((string)($settings['geo_social_image']??''))];
    $meta['locale']=($settings['geo_locale']??'ru_RU');
    return $meta;
}
function seo_head(array $meta): void
{
    echo '<title>'.e($meta['title'])."</title>\n";
    if($meta['noindex']){echo '<meta name="robots" content="noindex, follow">'."\n";}
    if($meta['description']!==''){echo '<meta name="description" content="'.e($meta['description']).'">'."\n";}
    if($meta['canonical']!==''){echo '<link rel="canonical" href="'.e($meta['canonical']).'">'."\n";}
    if(!$meta['public']||$meta['noindex']){return;}
    foreach(['og:title'=>$meta['social']['title'],'og:site_name'=>$meta['site'],'og:type'=>$meta['type'],'og:description'=>$meta['social']['description'],'og:url'=>$meta['canonical'],'og:image'=>$meta['social']['image'],'og:locale'=>$meta['locale']] as $property=>$value){
        if($value!==''){echo '<meta property="'.e($property).'" content="'.e($value).'">'."\n";}
    }
    foreach($meta['extra_og']??[] as $property=>$values){foreach($values as $value){if($value!==''){echo '<meta property="'.e($property).'" content="'.e($value).'">'."\n";}}}
    foreach(['twitter:card'=>$meta['social']['image']!==''?'summary_large_image':'summary','twitter:title'=>$meta['social']['title'],'twitter:description'=>$meta['social']['description'],'twitter:image'=>$meta['social']['image']] as $name=>$value){if($value!==''){echo '<meta name="'.e($name).'" content="'.e($value).'">'."\n";}}
    if($meta['structured']!==null){
        echo '<script type="application/ld+json">'.json_encode($meta['structured'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR)."</script>
";
    }
}
// A single permanent redirect for plain legacy system URLs, only once the
// target has actually been loaded. Never rewrite filters, previews or POST.
function seo_redirect_duplicate(array $context,array $settings): void
{
    if(page_presentation_is_preview()||!empty($context['seo_filtered'])||!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)||$context['scope']==='search'){return;}
    $system=seo_system_path($context,$settings);
    $canonical=seo_canonical_path($context,$settings);
    if($canonical===null||$system===null){return;}
    $request=(string)($_SERVER['REQUEST_URI']??'');
    $path=parse_url($request,PHP_URL_PATH);
    $query=parse_url($request,PHP_URL_QUERY);
    if(!is_string($path)||!str_starts_with($path,base_path())){return;}
    $relative=substr($path,strlen(base_path()));
    // Only redirect simple old script URLs, not manually selected alias URLs.
    if(!in_array($relative,['index.php','material.php','catalog.php','taxonomy.php','term.php','vocabulary.php','view.php','views.php'],true)){return;}
    $allowed=['id','name','type','page'];
    foreach(array_keys($_GET) as $key){if(!in_array($key,$allowed,true)){return;}}
    $destination=base_path().$canonical;
    if($destination===$path.($query!==null?'?'.$query:'')){return;}
    if(str_starts_with($destination,'/')&&!str_starts_with($destination,'//')&&!preg_match('/[\r\n]/',$destination)){
        header('Location: '.$destination,true,301);exit;
    }
}

function seo_sitemap_query(): string
{
    return "SELECT kind,id,machine_name,lastmod FROM (
      SELECT 'home' AS kind,0 AS id,'' AS machine_name,NULL AS lastmod
      UNION ALL SELECT 'catalog',0,'',NULL
      UNION ALL SELECT 'taxonomy',0,'',NULL
      UNION ALL SELECT 'views',0,'',NULL
      UNION ALL SELECT 'material',id,'',updated_at FROM cms_materials WHERE status='published'
      UNION ALL SELECT 'section',id,'',NULL FROM cms_content_types
      UNION ALL SELECT 'vocabulary',id,'',NULL FROM cms_vocabularies
      UNION ALL SELECT 'term',id,'',NULL FROM cms_terms
      UNION ALL SELECT 'view',id,machine_name,NULL FROM cms_views WHERE enabled=1
    ) seo_pages";
}
function seo_sitemap_rows(PDO $pdo): array
{
    // Stable chunks, below the protocol's 50,000-URL and 50 MB limits.
    $query=seo_sitemap_query();
    $count=(int)$pdo->query('SELECT COUNT(*) FROM ('.$query.') seo_count')->fetchColumn();
    return [$query,max(1,(int)ceil($count/10000))];
}
function seo_xml(string $text): string{return htmlspecialchars($text,ENT_QUOTES|ENT_XML1|ENT_SUBSTITUTE,'UTF-8');}
function seo_endpoint(string $kind): never
{
    if(!in_array($kind,['robots','sitemap'],true)){not_found();}
    if(!in_array($_SERVER['REQUEST_METHOD']??'GET',['GET','HEAD'],true)){http_response_code(405);header('Allow: GET, HEAD');exit;}
    if(!materials_ready()||site_maintenance_active()){http_response_code(503);header('Retry-After: 300');exit;}
    $settings=seo_settings();$base=seo_configured_base($settings);
    header('Cache-Control: no-cache');header('X-Robots-Tag: noindex');
    if($kind==='robots'){
        header('Content-Type: text/plain; charset=utf-8');
        $prefix=$base!==''?(parse_url($base,PHP_URL_PATH)?:'/'):base_path();
        echo "User-agent: *\n";
        foreach(['config/','core/','database/','modules/','site/config/','site/backups/','site/logs/','tools/','tests/'] as $part){
            if(preg_match('~\A/[A-Za-z0-9_/-]*\z~D',$prefix)){echo 'Disallow: '.$prefix.$part."\n";}
        }
        foreach(geo_robots() as $bot=>$label){
            if(($settings['geo_robot_'.$bot]??'0')==='1'){
                echo "\nUser-agent: ".$bot."\nDisallow: /\n";
            }
        }
        if($base!==''&&($settings['seo_noindex']??'0')!=='1'){echo 'Sitemap: '.$base."index.php?seo=sitemap\n";}
        exit;
    }
    if($base===''){http_response_code(404);header('Content-Type: text/plain; charset=utf-8');exit('Настройте публичный адрес сайта.');}
    [$query,$pages]=seo_sitemap_rows(database());
    $raw=$_GET['part']??null;
    $part=$raw===null?null:material_id($raw);
    if($raw!==null&&(!$part||$part>$pages)){http_response_code(404);exit;}
    header('Content-Type: application/xml; charset=utf-8');
    echo "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    if($part===null&&$pages>1&&($settings['seo_noindex']??'0')!=='1'){
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        for($i=1;$i<=$pages;$i++){echo '<sitemap><loc>'.seo_xml($base.'index.php?seo=sitemap&part='.$i).'</loc></sitemap>';}
        echo '</sitemapindex>';exit;
    }
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    if(($settings['seo_noindex']??'0')!=='1'){
        $offset=(($part??1)-1)*10000;
        $q=database()->query($query.' ORDER BY kind,id LIMIT 10000 OFFSET '.$offset);
        $viewCatalog=null;$viewTypes=null;
        while($r=$q->fetch()){
            if($r['kind']==='view'){
                $v=view_find((int)$r['id']);
                if(!$v||!$v['enabled']){continue;}
                try{view_normalize_config(view_decode($v),$viewCatalog??=view_catalog(),$viewTypes??=content_types());}
                catch(InvalidArgumentException $e){continue;}
            }
            $context=page_target_context($r['kind'],(int)$r['id'],$r['machine_name']);
            $path=seo_canonical_path($context,$settings);
            if($path===null||($path===''&&$r['kind']!=='home')){continue;}
            $loc=seo_absolute($path,$settings);
            echo '<url><loc>'.seo_xml($loc).'</loc>';
            if(is_string($r['lastmod'])&&preg_match('/\A\d{4}-\d{2}-\d{2}/',$r['lastmod'],$date)){echo '<lastmod>'.$date[0].'</lastmod>';}
            echo '</url>';
        }
    }
    echo '</urlset>';exit;
}

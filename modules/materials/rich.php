<?php
declare(strict_types=1);

function rich_limit(): int { return 4 * 1024 * 1024; }

function rich_document(string $html): DOMDocument
{
    if (!class_exists('DOMDocument')) {
        throw new InvalidArgumentException('Включите расширение DOM в PHP для визуального редактора.');
    }
    if (strlen($html)>rich_limit() || preg_match('//u',$html)!==1) {
        throw new InvalidArgumentException('Форматированный текст с изображениями должен занимать не более 4 МБ.');
    }
    $doc=new DOMDocument('1.0','UTF-8');
    $previous=libxml_use_internal_errors(true);
    try {
        $ok=$doc->loadHTML('<!doctype html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',LIBXML_NONET|LIBXML_COMPACT);
        if(!$ok){throw new InvalidArgumentException('Не удалось обработать текст материала.');}
    } finally { libxml_clear_errors();libxml_use_internal_errors($previous); }
    return $doc;
}

function rich_link(string $href): bool
{
    if(strlen($href)>2048 || preg_match('/[\x00-\x20\x7f]/',$href)){return false;}
    return filter_var($href,FILTER_VALIDATE_URL)!==false && in_array(strtolower((string)parse_url($href,PHP_URL_SCHEME)),['http','https'],true);
}

// The stored internal target is deliberately independent of the installation path.
function rich_material_target(string $href): int
{
    return preg_match('/\Amaterial\.php\?id=([1-9][0-9]*)\z/D',$href,$m)?material_id($m[1]):0;
}

function rich_image(string $src): ?string
{
    if(str_starts_with($src,'data:image/svg+xml;base64,')){
        if(strlen($src)>700000){return null;}
        $raw=base64_decode(substr($src,strlen('data:image/svg+xml;base64,')),true);
        if($raw===false){return null;}
        try{return svg_data_uri($raw);}catch(InvalidArgumentException $error){return null;}
    }
    if(strlen($src)>1500000||!preg_match('~\Adata:(image/(?:jpeg|png|webp|gif));base64,([A-Za-z0-9+/]+={0,2})\z~D',$src,$m)){return null;}
    $raw=base64_decode($m[2],true);
    if($raw===false||strlen($raw)>1048576){return null;}
    $info=@getimagesizefromstring($raw);
    if(!$info||($info['mime']??'')!==$m[1]||$info[0]>3000||$info[1]>3000){return null;}
    return 'data:'.$m[1].';base64,'.base64_encode($raw);
}

function rich_color(string $value): ?string
{
    $value=strtolower(trim($value));
    if(preg_match('/\A#[0-9a-f]{6}\z/D',$value)){return $value;}
    if(preg_match('/\A#([0-9a-f])([0-9a-f])([0-9a-f])\z/D',$value,$m)){return '#'.$m[1].$m[1].$m[2].$m[2].$m[3].$m[3];}
    if(preg_match('/\Argb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)\z/D',$value,$m)){
        if(max((int)$m[1],(int)$m[2],(int)$m[3])<=255){return sprintf('#%02x%02x%02x',(int)$m[1],(int)$m[2],(int)$m[3]);}
    }
    return null;
}

function rich_node_color(DOMElement $node): ?string
{
    $color=strtolower($node->tagName)==='font'?rich_color($node->getAttribute('color')):null;
    foreach(explode(';',$node->getAttribute('style')) as $declaration){
        $parts=explode(':',$declaration,2);
        if(count($parts)===2&&strtolower(trim($parts[0]))==='color'){$color=rich_color($parts[1])??$color;}
    }
    return $color;
}

function rich_classes(DOMElement $node,string $tag): array
{
    $valid=['rich-left','rich-center','rich-right','rich-justify','rich-epigraph','rich-gallery','rich-gallery-horizontal','rich-gallery-vertical','rich-img-left','rich-img-center','rich-img-right','rich-w25','rich-w50','rich-w75','rich-w100','rich-font-serif','rich-font-sans','rich-font-mono','rich-size-1','rich-size-2','rich-size-3','rich-size-4','rich-size-5','rich-size-6','rich-size-7'];
    $classes=array_values(array_intersect(preg_split('/\s+/',$node->getAttribute('class'),-1,PREG_SPLIT_NO_EMPTY)?:[],$valid));
    // Browser editing commands may generate inline styles. Convert only known values.
    foreach(explode(';',$node->getAttribute('style')) as $declaration){
        $parts=explode(':',$declaration,2);
        if(count($parts)!==2){continue;}
        $key=strtolower(trim($parts[0]));$value=strtolower(trim($parts[1]));
        if($key==='text-align'&&in_array($value,['left','center','right','justify'],true)){$classes[]='rich-'.$value;}
    }
    $align=strtolower($node->getAttribute('align'));
    if(in_array($align,['left','center','right','justify'],true)){$classes[]='rich-'.$align;}
    if(strtolower($node->tagName)==='font'){
        $size=$node->getAttribute('size');
        if(preg_match('/\A[1-7]\z/D',$size)){$classes[]='rich-size-'.$size;}
        $face=strtolower($node->getAttribute('face'));
        $font=match($face){'georgia','times new roman','serif'=>'serif','arial','helvetica','sans-serif'=>'sans','courier new','monospace'=>'mono',default=>''};
        if($font!==''){$classes[]='rich-font-'.$font;}
    }
    if(!in_array($tag,['figure','img'],true)){$classes=array_filter($classes,fn($c)=>!str_starts_with($c,'rich-img-')&&!str_starts_with($c,'rich-w'));}
    if($tag!=='div'){$classes=array_filter($classes,fn($c)=>!str_starts_with($c,'rich-gallery'));}
    if($tag!=='blockquote'){$classes=array_filter($classes,fn($c)=>$c!=='rich-epigraph');}
    return array_values(array_unique($classes));
}

function rich_node(DOMNode $node,int $depth,int &$count,int &$images,bool $public=false,array $sourceImages=[]): string
{
    if(++$count>50000||$depth>80){throw new InvalidArgumentException('Слишком сложная структура текста.');}
    if($node instanceof DOMText){return e($node->nodeValue);}
    if(!$node instanceof DOMElement){return '';}
    $original=strtolower($node->tagName);
    // Never preserve children of executable, foreign or raw-text elements.
    if(in_array($original,['script','style','iframe','object','embed','svg','math','template','noscript','textarea','xmp','plaintext','head','title','link','meta','form','input','button','select','video','audio','canvas'],true)){return '';}
    $tag=match($original){'b'=>'strong','i'=>'em','strike'=>'s','font'=>'span','center'=>'div',default=>$original};
    $allowed=['p','div','br','h2','h3','h4','strong','em','u','s','sub','sup','span','blockquote','pre','code','ul','ol','li','hr','a','table','thead','tbody','tfoot','tr','td','th','caption','figure','figcaption','img','font'];
    $attrs='';
    if($tag==='img'){
        $srcValue=$node->getAttribute('src');
        if(str_starts_with($srcValue,'cms-image:')){
            if(!isset($sourceImages[$srcValue])){throw new InvalidArgumentException('Не найдена встроенная картинка '.$srcValue.'. Верните её исходную ссылку или вставьте изображение через визуальный редактор.');}
            $srcValue=$sourceImages[$srcValue];
        }
        $src=rich_image($srcValue);
        if($src===null){throw new InvalidArgumentException('Недопустимое изображение внутри текста. Используйте меню «Изображения» (растровые до 1 МБ, безопасные SVG до 512 КБ).');}
        if(++$images>12){throw new InvalidArgumentException('В одном материале допускается до 12 встроенных изображений.');}
        $attrs=' src="'.e($src).'" alt="'.e($node->getAttribute('alt')).'"';
        // Provenance is retained in editable HTML and backups, but never fetched.
        $source=$node->getAttribute('data-source-url');
        if(!$public&&rich_link($source)){$attrs.=' data-source-url="'.e($source).'"';}
    }
    if($tag==='a'){
        $href=$node->getAttribute('href');
        $target=rich_material_target($href);
        if($target){
            $attrs=' href="'.e($public?url('material.php?id='.$target):'material.php?id='.$target).'"';
        }elseif(!rich_link($href)){$tag='span';}
        else{$attrs=' href="'.e($href).'" rel="noopener noreferrer"';}
    }
    if(in_array($tag,['td','th'],true)){
        foreach(['colspan','rowspan'] as $attribute){
            $v=$node->getAttribute($attribute);
            if(preg_match('/\A(?:[1-9]|[12][0-9]|30)\z/D',$v)){$attrs.=' '.$attribute.'="'.$v.'"';}
        }
    }
    $color=rich_node_color($node);
    // A strict hexadecimal presentational attribute works without allowing arbitrary inline CSS.
    if($tag==='span'&&$color!==null){$tag='font';$attrs.=' color="'.$color.'"';}
    $classes=rich_classes($node,$tag);
    if($original==='center'){$classes[]='rich-center';}
    if($classes){$attrs.=' class="'.e(implode(' ',array_unique($classes))).'"';}
    if(in_array($tag,['img','br','hr'],true)){return '<'.$tag.$attrs.'>';}
    $children='';
    foreach($node->childNodes as $child){$children.=rich_node($child,$depth+1,$count,$images,$public,$sourceImages);}
    if(!in_array($tag,$allowed,true)){return $children;}
    if($color!==null&&$tag!=='font'){$children='<font color="'.$color.'">'.$children.'</font>';}
    return '<'.$tag.$attrs.'>'.$children.'</'.$tag.'>';
}

// Temporary image dictionary. No file paths or remote URLs.
function rich_source_images(string $json): array
{
    if(strlen($json)>rich_limit()+4096){throw new InvalidArgumentException('Слишком большой объём встроенных изображений.');}
    try{$map=json_decode($json,true,8,JSON_THROW_ON_ERROR);}
    catch(JsonException $error){throw new InvalidArgumentException('Некорректный список встроенных изображений.');}
    if(!is_array($map)||count($map)>12){throw new InvalidArgumentException('Некорректный список встроенных изображений.');}
    $bytes=0;
    foreach($map as $key=>$value){
        if(!is_string($key)||!preg_match('/\Acms-image:(?:[1-9]|1[0-2])\z/D',$key)||!is_string($value)||!str_starts_with($value,'data:image/')||strlen($value)>1500000){throw new InvalidArgumentException('Недопустимая ссылка на встроенное изображение.');}
        $bytes+=strlen($value);
        if($bytes>rich_limit()){throw new InvalidArgumentException('Слишком большой объём встроенных изображений.');}
    }
    return $map;
}

function rich_clean(string $html,bool $public=false,array $sourceImages=[]): string
{
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);$result='';$count=0;$images=0;
    if($body){foreach($body->childNodes as $child){$result.=rich_node($child,0,$count,$images,$public,$sourceImages);}}
    if(strlen($result)>rich_limit()){throw new InvalidArgumentException('Объём форматированного текста превышает 4 МБ.');}
    return $result;
}

function rich_text_node(DOMNode $node,int $depth=0,bool $omitImages=false): string
{
    if($depth>80){return '';}
    if($node instanceof DOMText){return $node->nodeValue;}
    if(!$node instanceof DOMElement){return '';}
    $tag=strtolower($node->tagName);
    if($omitImages&&in_array($tag,['figure','figcaption','img'],true)){return ' ';}
    if($tag==='br'){return "\n";}
    if($tag==='img'){return $node->getAttribute('alt').' ';}
    $text='';
    foreach($node->childNodes as $child){$text.=rich_text_node($child,$depth+1,$omitImages);}
    if(in_array($tag,['td','th'],true)){return $text.' ';}
    return $text.(in_array($tag,['p','div','h2','h3','h4','blockquote','li','tr','figure','figcaption','pre','hr'],true)?"\n":'');
}

function rich_plain(string $clean): string
{
    $doc=rich_document($clean);$body=$doc->getElementsByTagName('body')->item(0);
    return $body?trim(str_replace("\u{00a0}",' ',rich_text_node($body))):'';
}

// Public teasers are distinct from searchable text: illustrations are not prose.
function excerpt_text(string $text): string
{
    $text=trim(preg_replace('/[\s\p{Z}]+/u',' ',$text)??'');
    preg_match('/\A.{0,360}/us',$text,$match);
    return rtrim($match[0]??'');
}

function rich_excerpt(string $html): string
{
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    return $body?excerpt_text(rich_text_node($body,0,true)):'';
}

// Read stored HTML in small batches; do not alter the article or search index.
function material_excerpts(array $rows): array
{
    if(!$rows){return $rows;}
    $positions=[];
    foreach($rows as $i=>&$row){
        if(trim((string)($row['summary']??''))!==''){$row['excerpt']=$row['summary'];continue;}
        $row['excerpt']=excerpt_text((string)$row['excerpt']);
        $positions[(int)$row['id']][]=$i;
    }
    unset($row);
    if(!class_exists('DOMDocument')){return $rows;}
    foreach(array_chunk(array_keys($positions),5) as $ids){
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $q=database()->prepare('SELECT material_id,html FROM cms_rich_materials WHERE material_id IN ('.$marks.')');
        $q->execute($ids);
        while($rich=$q->fetch()){
            $excerpt=rich_excerpt($rich['html']);
            foreach($positions[(int)$rich['material_id']] as $i){$rows[$i]['excerpt']=$excerpt;}
        }
        $q->closeCursor();
    }
    return $rows;
}

function plain_to_rich(string $text): string
{
    return $text===''?'':'<p>'.str_replace("\n",'<br>',e(str_replace(["\r\n","\r"],"\n",$text))).'</p>';
}

function rich_load(int $id): ?string
{
    if(!$id){return null;}
    $q=database()->prepare('SELECT html FROM cms_rich_materials WHERE material_id=?');$q->execute([$id]);
    $raw=$q->fetchColumn();
    return $raw===false?null:(string)$raw;
}

function rich_save(PDO $pdo,int $id,string $html): void
{
    $q=$pdo->prepare('INSERT INTO cms_rich_materials(material_id,html) VALUES(?,?) ON DUPLICATE KEY UPDATE html=VALUES(html)');
    $q->execute([$id,$html]);
}

function render_article_body(array $row): void
{
    $html=rich_load((int)$row['id']);
    if($html!==null){
        try{$clean=rich_clean($html,true);echo '<div class="article-body rich-content">'.extension_filter_article($clean,$row,true).'</div>';return;}
        catch(Throwable $error){error_log('CMS rich rendering: '.get_class($error));}
    }
    if(trim($row['body'])!==''){echo '<div class="article-body">'.extension_filter_article(e($row['body']),$row,false).'</div>';}
}

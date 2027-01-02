<?php
declare(strict_types=1);
require_once __DIR__.'/longread.php';
require_once __DIR__.'/toc.php';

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
    return ['black'=>'#000000','white'=>'#ffffff','red'=>'#ff0000','blue'=>'#0000ff','green'=>'#008000','yellow'=>'#ffff00','gray'=>'#808080','grey'=>'#808080','purple'=>'#800080','orange'=>'#ffa500','navy'=>'#000080','teal'=>'#008080','lime'=>'#00ff00','aqua'=>'#00ffff','fuchsia'=>'#ff00ff','silver'=>'#c0c0c0','maroon'=>'#800000','olive'=>'#808000'][$value]??null;
}

function rich_style(DOMElement $node): array
{
    $out=[];
    foreach(explode(';',$node->getAttribute('style')) as $declaration){
        $parts=explode(':',$declaration,2);
        if(count($parts)===2){$out[strtolower(trim($parts[0]))]=strtolower(trim(preg_replace('/\s*!important\s*$/i','',$parts[1])??''));}
    }
    return $out;
}

function rich_highlight(string $value): ?string
{
    $color=rich_color($value);
    if($color===null){return null;}
    $palette=['ffff00','00ff00','00ffff','ff00ff','0000ff','ff0000','000080','008080','008000','800080','800000','808000','808080','c0c0c0','000000','ffffff','f4cccc','d9ead3','cfe2f3','fff2cc'];
    $hex=substr($color,1);
    if(in_array($hex,$palette,true)){return $hex;}
    $rgb=fn(string $h): array=>[hexdec(substr($h,0,2)),hexdec(substr($h,2,2)),hexdec(substr($h,4,2))];
    $source=$rgb($hex);$best=null;$distance=PHP_INT_MAX;
    foreach($palette as $candidate){$c=$rgb($candidate);$d=($source[0]-$c[0])**2+($source[1]-$c[1])**2+($source[2]-$c[2])**2;if($d<$distance){$best=$candidate;$distance=$d;}}
    return $best;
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
    $valid=['rich-left','rich-center','rich-right','rich-justify','rich-epigraph','rich-gallery','rich-gallery-horizontal','rich-gallery-vertical','rich-img-left','rich-img-center','rich-img-right','rich-w25','rich-w50','rich-w75','rich-w100','rich-font-serif','rich-font-sans','rich-font-mono','rich-size-1','rich-size-2','rich-size-3','rich-size-4','rich-size-5','rich-size-6','rich-size-7','rich-font-georgia','rich-font-times','rich-font-arial','rich-font-calibri','rich-font-cambria','rich-font-verdana','rich-font-tahoma','rich-rule-after','rich-highlight-ffff00','rich-highlight-00ff00','rich-highlight-00ffff','rich-highlight-ff00ff','rich-highlight-0000ff','rich-highlight-ff0000','rich-highlight-000080','rich-highlight-008080','rich-highlight-008000','rich-highlight-800080','rich-highlight-800000','rich-highlight-808000','rich-highlight-808080','rich-highlight-c0c0c0','rich-highlight-000000','rich-highlight-ffffff','rich-highlight-f4cccc','rich-highlight-d9ead3','rich-highlight-cfe2f3','rich-highlight-fff2cc'];
    $classes=array_values(array_intersect(preg_split('/\s+/',$node->getAttribute('class'),-1,PREG_SPLIT_NO_EMPTY)?:[],$valid));
    $style=rich_style($node);
    foreach(['background-color','mso-highlight','background'] as $key){
        if(isset($style[$key])&&($hex=rich_highlight($style[$key]))!==null){$classes[]='rich-highlight-'.$hex;break;}
    }
    if(isset($style['font-size'])&&preg_match('/\A(\d{1,3}(?:\.\d{1,3})?)(pt|px|em|rem|%)\z/D',$style['font-size'],$size)){
        $n=(float)$size[1];$px=match($size[2]){'pt'=>$n*4/3,'em','rem'=>$n*16,'%'=>$n*.16,default=>$n};
        if($px>0){$classes[]='rich-size-'.($px<12?1:($px<15?2:($px<18?3:($px<21?4:($px<26?5:($px<30?6:7))))));}
    }
    if(isset($style['font-family'])){
        $face=trim(explode(',',$style['font-family'])[0]," \"'");
        $font=match($face){'georgia'=>'georgia','times new roman','times'=>'times','arial'=>'arial','calibri'=>'calibri','cambria'=>'cambria','verdana'=>'verdana','tahoma'=>'tahoma','courier new'=>'mono','serif'=>'serif','helvetica','sans-serif','aptos'=>'sans','monospace'=>'mono',default=>''};
        if($font!==''){$classes[]='rich-font-'.$font;}
    }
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

function rich_node(DOMNode $node,int $depth,int &$count,int &$images,int &$notes,bool $public=false,array $sourceImages=[]): string
{
    if(++$count>50000||$depth>80){throw new InvalidArgumentException('Слишком сложная структура текста.');}
    if($node instanceof DOMText){return e($node->nodeValue);}
    if(!$node instanceof DOMElement){return '';}
    $original=strtolower($node->tagName);
    // Never preserve children of executable, foreign or raw-text elements.
    if(in_array($original,['script','style','iframe','object','embed','svg','math','template','noscript','textarea','xmp','plaintext','head','title','link','meta','form','input','button','select','video','audio','canvas'],true)){return '';}
    $tag=match($original){'b'=>'strong','i'=>'em','strike','del'=>'s','font'=>'span','center'=>'div',default=>$original};
    $allowed=['p','div','br','h1','h2','h3','h4','h5','h6','strong','em','u','s','sub','sup','span','mark','blockquote','pre','code','ul','ol','li','hr','a','table','thead','tbody','tfoot','tr','td','th','caption','figure','figcaption','img','font'];
    // Footnotes are atomic, plain-text annotations. Never trust their displayed number
    // or accept arbitrary fragment IDs, markup, or event handlers from imported HTML.
    if($tag==='sup'&&in_array('rich-footnote',preg_split('/\s+/',$node->getAttribute('class'),-1,PREG_SPLIT_NO_EMPTY)?:[],true)&&$node->hasAttribute('data-note')){
        $note=trim($node->getAttribute('data-note'));
        if($note===''){return '';}
        if(strlen($note)>16000||++$notes>500){throw new InvalidArgumentException('Допускается до 500 сносок, каждая объёмом до 16 КБ.');}
        return '<sup class="rich-footnote" data-note="'.e($note).'"'.($public?'':' contenteditable="false"').'>['.$notes.']</sup>';
    }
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
    if($tag==='ol'||$tag==='li'){
        $attribute=$tag==='ol'?'start':'value';$number=$node->getAttribute($attribute);
        if(preg_match('/\A-?\d{1,6}\z/D',$number)){$attrs.=' '.$attribute.'="'.(int)$number.'"';}
        if($tag==='ol'&&in_array($node->getAttribute('type'),['1','a','A','i','I'],true)){$attrs.=' type="'.$node->getAttribute('type').'"';}
    }
    $color=rich_node_color($node);
    // A strict hexadecimal presentational attribute works without allowing arbitrary inline CSS.
    if($tag==='span'&&$color!==null){$tag='font';$attrs.=' color="'.$color.'"';}
    $classes=rich_classes($node,$tag);
    if($original==='center'){$classes[]='rich-center';}
    if($classes){$attrs.=' class="'.e(implode(' ',array_unique($classes))).'"';}
    if(in_array($tag,['img','br','hr'],true)){return '<'.$tag.$attrs.'>';}
    $children='';
    foreach($node->childNodes as $child){$children.=rich_node($child,$depth+1,$count,$images,$notes,$public,$sourceImages);}
    if(!in_array($tag,$allowed,true)){return $children;}
    $style=rich_style($node);
    $decor=$style['text-decoration-line']??$style['text-decoration']??'';
    $format=[
        'strong'=>preg_match('/\A(?:bold|[6-9]00|bolder)\z/D',$style['font-weight']??'')===1,
        'em'=>in_array($style['font-style']??'',['italic','oblique'],true),
        'u'=>preg_match('/(?:^|\s)underline(?:\s|$)/',$decor)===1,
        's'=>preg_match('/(?:^|\s)line-through(?:\s|$)/',$decor)===1,
        'sup'=>($style['vertical-align']??'')==='super',
        'sub'=>($style['vertical-align']??'')==='sub'
    ];
    foreach($format as $wrapper=>$enabled){if($enabled&&$tag!==$wrapper&&$children!==''){$children='<'.$wrapper.'>'.$children.'</'.$wrapper.'>';}}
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
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);$result='';$count=0;$images=0;$notes=0;
    if($body){foreach($body->childNodes as $child){$result.=rich_node($child,0,$count,$images,$notes,$public,$sourceImages);}}
    if(strlen($result)>rich_limit()){throw new InvalidArgumentException('Объём форматированного текста превышает 4 МБ.');}
    return $result;
}


// Transform only sanitizer-produced markers into document-local links and a note list.
// The stored HTML remains unchanged; IDs are scoped to the article, not the site URL.
function rich_footnotes_public(string $html,int $materialId): string
{
    if(!str_contains($html,'class="rich-footnote"')){return $html;}
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return $html;}
    $xpath=new DOMXPath($doc);
    $refs=$xpath->query('.//sup[@class="rich-footnote"][@data-note]',$body);
    if(!$refs||!$refs->length){return $html;}
    $section=$doc->createElement('div');$section->setAttribute('class','rich-footnotes');
    $heading=$doc->createElement('p');$heading->append($doc->createElement('strong','Примечания'));$section->append($heading);
    $list=$doc->createElement('ol');$section->append($list);
    foreach($refs as $i=>$marker){
        $n=$i+1;$base='cms-note-'.$materialId.'-'.$n;
        $note=$marker->getAttribute('data-note');$marker->removeAttribute('data-note');$marker->removeAttribute('contenteditable');
        // An imported marker in a hyperlink is moved immediately after that link.
        for($parent=$marker->parentNode;$parent&&$parent!==$body;$parent=$parent->parentNode){
            if($parent instanceof DOMElement&&strtolower($parent->tagName)==='a'){$parent->parentNode->insertBefore($marker,$parent->nextSibling);break;}
        }
        while($marker->firstChild){$marker->removeChild($marker->firstChild);}
        $ref=$doc->createElement('a','['.$n.']');$ref->setAttribute('id',$base.'-ref');$ref->setAttribute('href','#'.$base);
        $ref->setAttribute('aria-label','Примечание '.$n);$marker->append($ref);
        $li=$doc->createElement('li');$li->setAttribute('id',$base);
        $span=$doc->createElement('span');$span->append($doc->createTextNode($note));$li->append($span,$doc->createTextNode(' '));
        $back=$doc->createElement('a','↩');$back->setAttribute('href','#'.$base.'-ref');$back->setAttribute('aria-label','Вернуться к сноске '.$n);$li->append($back);$list->append($li);
    }
    $body->append($section);$result='';
    foreach($body->childNodes as $child){$result.=$doc->saveHTML($child);}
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
    return $text.(in_array($tag,['p','div','h1','h2','h3','h4','h5','h6','blockquote','li','tr','figure','figcaption','pre','hr'],true)?"\n":'');
}

function rich_plain(string $clean): string
{
    $doc=rich_document($clean);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return '';}
    $text=trim(str_replace("\u{00a0}",' ',rich_text_node($body)));
    $notes=[];
    foreach($body->getElementsByTagName('sup') as $node){
        if($node->getAttribute('class')==='rich-footnote'&&$node->hasAttribute('data-note')){$notes[]=(count($notes)+1).'. '.$node->getAttribute('data-note');}
    }
    return $text.($notes?"\n\nПримечания\n".implode("\n",$notes):'');
}

// Public teasers are distinct from searchable text: illustrations are not prose.
function excerpt_text(string $text): string
{
    $text=trim(preg_replace('/[\s\p{Z}]+/u',' ',$text)??'');
    preg_match('/\A.{0,360}/us',$text,$match);
    return rtrim($match[0]??'');
}

function view_excerpt_text(string $text, int $limit=360, string $mode='words', bool $ellipsis=true): string
{
    $text=trim(preg_replace('/[\s\p{Z}]+/u',' ',$text)??'');
    if($limit===0||mb_strlen($text,'UTF-8')<=$limit){return $text;}
    $budget=$limit-($ellipsis?1:0);
    $part=mb_substr($text,0,$budget,'UTF-8');
    $next=mb_substr($text,$budget,1,'UTF-8');
    // If the next character is whitespace, the cut already ends on a word.
    if(!preg_match('/^[\s\p{P}]/u',$next)&&!str_ends_with($part,' ')){
        $part=preg_replace('/ [^ ]*$/u','',$part)??$part;
    }
    $part=rtrim($part);
    if($mode==='sentences'){
        preg_match_all('/[.!?…]+[»”"\)]*(?= |$)/u',$part,$matches,PREG_OFFSET_CAPTURE);
        $last=end($matches[0]);
        if($last!==false){
            $sentence=substr($part,0,$last[1]+strlen($last[0]));
            // Avoid a tiny teaser consisting of just an abbreviation or heading.
            if(mb_strlen($sentence,'UTF-8')>=intdiv($budget,2)){$part=$sentence;}
        }
    }
    if($ellipsis){return str_ends_with($part,'…')?$part:rtrim($part," .,:;!?").'…';}
    return $part;
}

function rich_excerpt(string $html, ?array $options=null): string
{
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return '';}
    $text=rich_text_node($body,0,true);
    return $options===null?excerpt_text($text):view_excerpt_text($text,$options['excerpt_length'],$options['excerpt_mode'],$options['excerpt_ellipsis']);
}

// Read stored HTML in small batches; do not alter the article or search index.
function material_excerpts(array $rows, ?array $options=null): array
{
    if(!$rows){return $rows;}
    $positions=[];
    foreach($rows as $i=>&$row){
        if(trim((string)($row['summary']??''))!==''){$row['excerpt']=$options===null?$row['summary']:view_excerpt_text($row['summary'],$options['excerpt_length'],$options['excerpt_mode'],$options['excerpt_ellipsis']);continue;}
        $row['excerpt']=$options===null?excerpt_text((string)$row['excerpt']):view_excerpt_text((string)$row['excerpt'],$options['excerpt_length'],$options['excerpt_mode'],$options['excerpt_ellipsis']);
        $positions[(int)$row['id']][]=$i;
    }
    unset($row);
    if(!class_exists('DOMDocument')){return $rows;}
    foreach(array_chunk(array_keys($positions),5) as $ids){
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $q=database()->prepare('SELECT material_id,html FROM cms_rich_materials WHERE material_id IN ('.$marks.')');
        $q->execute($ids);
        while($rich=$q->fetch()){
            $record=longread_unpack($rich['html']);
            $excerpt=rich_excerpt($record['html'],$options);
            if($excerpt===''&&$record['longread']!==null){continue;}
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

function rich_record(int $id,bool $lock=false): ?array
{
    if(!$id){return null;}
    $q=database()->prepare('SELECT html FROM cms_rich_materials WHERE material_id=?'.($lock?' FOR UPDATE':''));$q->execute([$id]);
    $raw=$q->fetchColumn();
    return $raw===false?null:longread_unpack((string)$raw);
}

function rich_load(int $id): ?string
{
    return rich_record($id)['html']??null;
}

function rich_save(PDO $pdo,int $id,string $html,?array $longread=null): void
{
    $q=$pdo->prepare('INSERT INTO cms_rich_materials(material_id,html) VALUES(?,?) ON DUPLICATE KEY UPDATE html=VALUES(html)');
    $q->execute([$id,longread_pack($html,$longread)]);
}

function render_article_body(array $row): void
{
    $record=rich_record((int)$row['id']);
    if($record!==null){
        try{
            $article=material_rich_article($row,$record);
            echo '<div class="article-body rich-content">'.$article['html'].'</div>';
            if($record['longread']!==null){render_longread_embed($row);}
            return;
        }catch(Throwable $error){error_log('CMS rich rendering: '.get_class($error));}
        // Do not expose the packed source or duplicate the searchable body.
        if($record['longread']!==null){render_longread_embed($row);return;}
    }
    if(trim($row['body'])!==''){echo '<div class="article-body">'.extension_filter_article(e($row['body']),$row,false).'</div>';}
}

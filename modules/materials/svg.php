<?php
declare(strict_types=1);

// A deliberately small, static SVG dialect. Rebuild XML; never serve original input.
const CMS_SVG_NS='http://www.w3.org/2000/svg';
const CMS_SVG_LIMIT=524288;

function svg_fail(string $message): never
{
    throw new InvalidArgumentException('SVG: '.$message);
}

function svg_escape(string $value): string
{
    return htmlspecialchars($value,ENT_QUOTES|ENT_XML1|ENT_SUBSTITUTE,'UTF-8');
}

function svg_number(string $value,float $min=-1000000,float $max=1000000): bool
{
    return preg_match('/\A[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d{1,2})?\z/D',$value)===1
        && is_finite((float)$value) && (float)$value>=$min && (float)$value<=$max;
}

function svg_length(string $value,float $min=-1000000,float $max=1000000): bool
{
    if(!preg_match('/\A([+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d{1,2})?)(px|pt|pc|mm|cm|in|em|ex|%)?\z/D',$value,$m)){return false;}
    $unit=$m[2]??'';
    // Bound both absolute and relative dimensions, including physical units.
    $factor=match($unit){'in'=>96,'cm'=>96/2.54,'mm'=>96/25.4,'pt'=>96/72,'pc'=>16,'em','ex'=>32,default=>1};
    return svg_number($m[1],$min,$max) && abs((float)$m[1]*$factor)<=$max && ($unit!=='%'||abs((float)$m[1])<=10000);
}

function svg_numbers(string $value,int $maxCount=10000): ?array
{
    if(strlen($value)>120000||preg_match('/\A[0-9eE+.,\s-]+\z/D',$value)!==1){return null;}
    $parts=preg_split('/[\s,]+/',trim($value),-1,PREG_SPLIT_NO_EMPTY)?:[];
    if(!$parts||count($parts)>$maxCount){return null;}
    foreach($parts as $part){if(!svg_number($part)){return null;}}
    return $parts;
}

function svg_id(string $value): bool
{
    return preg_match('/\A[A-Za-z_][A-Za-z0-9_.-]{0,79}\z/D',$value)===1;
}

function svg_reference(string $value,array $types,array &$references): bool
{
    if(!preg_match('/\Aurl\(#([A-Za-z_][A-Za-z0-9_.-]{0,79})\)\z/D',$value,$m)){return false;}
    $references[]=[$m[1],$types];return true;
}

function svg_paint(string $value,bool $local,array &$references): bool
{
    if(preg_match('/\A#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{1}|[0-9a-fA-F]{3}|[0-9a-fA-F]{5})?\z/D',$value)){return true;}
    if(preg_match('/\A[A-Za-z]{1,24}\z/D',$value)){return true;} // colour keywords, none, currentColor
    if(preg_match('/\Argb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)\z/Di',$value,$m)){
        return max((int)$m[1],(int)$m[2],(int)$m[3])<=255;
    }
    return $local&&svg_reference($value,['linearGradient','radialGradient'],$references);
}

function svg_transform(string $value): bool
{
    if(strlen($value)>4000){return false;}
    $rest=trim($value);$count=0;
    while($rest!==''){
        if(++$count>50||!preg_match('/\A(matrix|translate|scale|rotate|skewX|skewY)\s*\(([^()]*)\)\s*,?\s*/',$rest,$m)){return false;}
        $args=svg_numbers($m[2],6);if($args===null){return false;}
        $sizes=match($m[1]){'matrix'=>[6],'translate','scale'=>[1,2],'rotate'=>[1,3],default=>[1]};
        if(!in_array(count($args),$sizes,true)){return false;}
        $rest=substr($rest,strlen($m[0]));
    }
    return $count>0;
}

function svg_path(string $value): bool
{
    if(strlen($value)>120000||preg_match('/\A\s*[Mm][MmZzLlHhVvCcSsQqTtAa0-9eE+.,\s-]*\z/D',$value)!==1){return false;}
    // Consume complete tokens, including exponent digits, before bounding numbers.
    $pattern='/[MmZzLlHhVvCcSsQqTtAa]|[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?/';
    preg_match_all($pattern,$value,$matches);
    if(count($matches[0])>12000||preg_match('/\A[\s,]*\z/D',preg_replace($pattern,'',$value))!==1){return false;}
    foreach($matches[0] as $n){if(strlen($n)===1&&str_contains('MmZzLlHhVvCcSsQqTtAa',$n)){continue;}if(!svg_number($n)){return false;}}
    return true;
}

function svg_presentation(): array
{
    return ['fill','stroke','color','opacity','fill-opacity','stroke-opacity','stroke-width','stroke-linecap','stroke-linejoin','stroke-miterlimit','stroke-dasharray','stroke-dashoffset','fill-rule','clip-rule','font-size','font-family','font-weight','font-style','text-anchor','dominant-baseline','alignment-baseline','letter-spacing','word-spacing','visibility','display','vector-effect','marker-start','marker-mid','marker-end','clip-path','stop-color','stop-opacity'];
}

function svg_value(string $name,string $value,string $tag,bool $inDefs,array &$references): bool
{
    if($value===''||strlen($value)>120000){return false;}
    if(in_array($name,['fill','stroke','color','stop-color'],true)){
        return svg_paint($value,in_array($name,['fill','stroke'],true),$references);
    }
    if(in_array($name,['marker-start','marker-mid','marker-end','clip-path'],true)){
        if($value==='none'){return true;}
        // No recursive marker or clip-path references inside definitions.
        if($inDefs){return false;}
        if($name==='clip-path'&&!in_array($tag,['g','path','rect','circle','ellipse','line','polyline','polygon','text','tspan'],true)){return false;}
        if($name!=='clip-path'&&!in_array($tag,['path','line','polyline','polygon'],true)){return false;}
        return svg_reference($value,$name==='clip-path'?['clipPath']:['marker'],$references);
    }
    if(in_array($name,['opacity','fill-opacity','stroke-opacity','stop-opacity'],true)){return svg_number($value,0,1);}
    if(in_array($name,['transform','gradientTransform'],true)){return svg_transform($value);}
    if($name==='d'){return svg_path($value);}
    if($name==='points'){$nums=svg_numbers($value);return $nums!==null&&count($nums)>=2&&count($nums)%2===0;}
    if($name==='viewBox'){$nums=svg_numbers($value,4);return $nums!==null&&count($nums)===4&&(float)$nums[2]>0&&(float)$nums[3]>0;}
    if($name==='preserveAspectRatio'){return preg_match('/\A(?:none|x(?:Min|Mid|Max)Y(?:Min|Mid|Max)(?: (?:meet|slice))?)\z/D',$value)===1;}
    if($name==='offset'){return svg_number($value,0,1)||(str_ends_with($value,'%')&&svg_number(substr($value,0,-1),0,100));}
    if($name==='orient'){return in_array($value,['auto','auto-start-reverse'],true)||svg_number($value,-3600,3600);}
    if(in_array($name,['gradientUnits','clipPathUnits'],true)){return in_array($value,['userSpaceOnUse','objectBoundingBox'],true);}
    if($name==='markerUnits'){return in_array($value,['strokeWidth','userSpaceOnUse'],true);}
    if($name==='spreadMethod'){return in_array($value,['pad','reflect','repeat'],true);}
    if($name==='font-family'){return strlen($value)<=200&&preg_match('/\A[\p{L}\p{N} ,_\x27"-]+\z/uD',$value)===1;}
    if($name==='font-weight'){return in_array($value,['normal','bold','bolder','lighter','100','200','300','400','500','600','700','800','900'],true);}
    if($name==='stroke-dasharray'){return $value==='none'||svg_numbers($value,100)!==null;}
    if($name==='stroke-miterlimit'){return svg_number($value,1,100);}
    $enums=[
        'stroke-linecap'=>['butt','round','square'],'stroke-linejoin'=>['miter','round','bevel'],
        'fill-rule'=>['nonzero','evenodd'],'clip-rule'=>['nonzero','evenodd'],
        'font-style'=>['normal','italic','oblique'],'text-anchor'=>['start','middle','end'],
        'dominant-baseline'=>['auto','middle','central','hanging','alphabetic','mathematical','text-before-edge','text-after-edge'],
        'alignment-baseline'=>['auto','baseline','middle','central','hanging','alphabetic','mathematical','text-before-edge','text-after-edge'],
        'visibility'=>['visible','hidden','collapse'],'display'=>['inline','none','block'],
        'vector-effect'=>['none','non-scaling-stroke'],
    ];
    if(isset($enums[$name])){return in_array($value,$enums[$name],true);}
    if(in_array($name,['x','y','dx','dy','x1','y1','x2','y2','cx','cy','fx','fy','refX','refY','stroke-dashoffset','letter-spacing','word-spacing'],true)){return svg_length($value);}
    if(in_array($name,['width','height','rx','ry','r','fr','markerWidth','markerHeight','font-size','stroke-width'],true)){
        $max=($tag==='svg'&&in_array($name,['width','height'],true))?4096:($name==='font-size'?1000:($name==='stroke-width'?1000:1000000));
        return svg_length($value,0,$max);
    }
    return false;
}

function svg_element(DOMElement $node,string $parent,int $depth,bool $inDefs,array &$ids,array &$references,int &$count): string
{
    if(++$count>2500||$depth>40){svg_fail('слишком сложная структура.');}
    if($node->namespaceURI!==null&&$node->namespaceURI!==''&&$node->namespaceURI!==CMS_SVG_NS){svg_fail('постороннее пространство имён.');}
    $tag=$node->localName;
    $geometry=['path','rect','circle','ellipse','line','polyline','polygon','text'];
    $definitions=['linearGradient','radialGradient','marker','clipPath'];
    $common=['id','transform'];
    $perTag=[
        'svg'=>['width','height','viewBox','preserveAspectRatio'],
        'g'=>[], 'defs'=>[],
        'path'=>['d'],'rect'=>['x','y','width','height','rx','ry'],
        'circle'=>['cx','cy','r'],'ellipse'=>['cx','cy','rx','ry'],
        'line'=>['x1','y1','x2','y2'],'polyline'=>['points'],'polygon'=>['points'],
        'text'=>['x','y','dx','dy'],'tspan'=>['x','y','dx','dy'],
        'title'=>[],'desc'=>[],
        'linearGradient'=>['x1','y1','x2','y2','gradientUnits','gradientTransform','spreadMethod'],
        'radialGradient'=>['cx','cy','r','fx','fy','fr','gradientUnits','gradientTransform','spreadMethod'],
        'stop'=>['offset'],
        'marker'=>['viewBox','preserveAspectRatio','refX','refY','markerWidth','markerHeight','markerUnits','orient'],
        'clipPath'=>['clipPathUnits']
    ];
    if(!array_key_exists($tag,$perTag)){svg_fail('элемент '.$tag.' не разрешён.');}
    if($depth===0){if($tag!=='svg'){svg_fail('корневой элемент должен быть svg.');}}
    else{
        $validChildren=match($parent){
            'svg'=>array_merge($geometry,['g','defs','title','desc']),
            'g'=>array_merge($geometry,['g','title','desc']),
            'defs'=>array_merge($definitions,['title','desc']),
            'marker','clipPath'=>array_merge($geometry,['g','title','desc']),
            'linearGradient','radialGradient'=>['stop','title','desc'],
            'text','tspan'=>['tspan','title','desc'],
            default=>['title','desc']
        };
        if(!in_array($tag,$validChildren,true)||($inDefs&&$tag==='defs')){svg_fail('недопустимое вложение '.$tag.'.');}
    }
    $inDefs=$inDefs||$tag==='defs';
    $allowed=array_merge($common,$perTag[$tag],svg_presentation());
    $attrs=[];
    foreach($node->attributes as $attribute){
        $name=$attribute->localName;$value=trim($attribute->value);
        if($attribute->namespaceURI==='http://www.w3.org/2000/xmlns/'){continue;}
        if($attribute->namespaceURI==='http://www.w3.org/XML/1998/namespace'&&$name==='space'&&in_array($value,['default','preserve'],true)){$attrs['xml:space']=$value;continue;}
        // Never accept links, events, foreign attributes or embedded resources.
        if(($attribute->namespaceURI!==null&&$attribute->namespaceURI!=='')||preg_match('/\Aon/i',$name)||in_array(strtolower($name),['href','src'],true)){
            svg_fail('атрибут '.$attribute->nodeName.' не разрешён.');
        }
        if($name==='style'){continue;}
        if($name==='id'){
            if(!svg_id($value)||isset($ids[$value])){svg_fail('некорректный или повторяющийся id.');}
            $ids[$value]=$tag;$attrs[$name]=$value;continue;
        }
        if(!in_array($name,$allowed,true)){continue;}
        if(!svg_value($name,$value,$tag,$inDefs,$references)){svg_fail('недопустимое значение атрибута '.$name.'.');}
        $attrs[$name]=$value;
    }
    // Inline presentation only; never copy a style attribute or stylesheet.
    foreach(explode(';',$node->getAttribute('style')) as $declaration){
        if(trim($declaration)===''){continue;}
        $parts=explode(':',$declaration,2);
        if(count($parts)!==2){svg_fail('некорректное свойство стиля.');}
        $name=trim($parts[0]);$value=trim($parts[1]);
        if(!in_array($name,svg_presentation(),true)){svg_fail('свойство стиля '.$name.' не разрешено.');}
        if(!svg_value($name,$value,$tag,$inDefs,$references)){svg_fail('недопустимое значение стиля '.$name.'.');}
        $attrs[$name]=$value;
    }
    $out='<'.$tag.($depth===0?' xmlns="'.CMS_SVG_NS.'"':'');
    foreach($attrs as $name=>$value){$out.=' '.$name.'="'.svg_escape($value).'"';}
    $out.='>';
    foreach($node->childNodes as $child){
        if($child instanceof DOMElement){$out.=svg_element($child,$tag,$depth+1,$inDefs,$ids,$references,$count);}
        elseif($child instanceof DOMText||$child instanceof DOMCdataSection){
            if(in_array($tag,['text','tspan','title','desc'],true)){$out.=svg_escape($child->nodeValue);}
            elseif(trim($child->nodeValue)!==''){svg_fail('неожиданный текст в '.$tag.'.');}
        }elseif(!$child instanceof DOMComment){svg_fail('недопустимый XML-узел.');}
    }
    return $out.'</'.$tag.'>';
}

function svg_clean(string $source): string
{
    if(!class_exists('DOMDocument')){svg_fail('расширение PHP DOM недоступно.');}
    if($source===''||strlen($source)>CMS_SVG_LIMIT||preg_match('//u',$source)!==1||str_contains($source,"\0")){svg_fail('требуется файл UTF-8 размером до 512 КБ.');}
    if(preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',$source)){svg_fail('DTD и сущности запрещены.');}
    $doc=new DOMDocument();
    $doc->resolveExternals=false;$doc->substituteEntities=false;$doc->validateOnParse=false;
    $previous=libxml_use_internal_errors(true);
    try{
        if(!$doc->loadXML($source,LIBXML_NONET|LIBXML_COMPACT)||$doc->doctype||!$doc->documentElement){svg_fail('некорректный XML.');}
        foreach($doc->childNodes as $child){if(!$child instanceof DOMElement&&!$child instanceof DOMComment&&!($child instanceof DOMText&&trim($child->nodeValue)==='')){svg_fail('инструкции XML и DTD запрещены.');}}
        $ids=[];$references=[];$count=0;
        $out=svg_element($doc->documentElement,'',0,false,$ids,$references,$count);
        foreach($references as [$id,$types]){if(!isset($ids[$id])||!in_array($ids[$id],$types,true)){svg_fail('неверная локальная ссылка #'.$id.'.');}}
        if(strlen($out)>CMS_SVG_LIMIT){svg_fail('очищенное изображение превышает 512 КБ.');}
        return $out;
    }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
}

function svg_data_uri(string $source): string
{
    return 'data:image/svg+xml;base64,'.base64_encode(svg_clean($source));
}

<?php
declare(strict_types=1);
if(!defined('CMS_ROOT')){http_response_code(404);exit;}

// PHP mbstring is optional. The fallback covers Cyrillic and ASCII.
function autolink_lower(string $s): string
{
    static $map=null;
    if($map===null){
        $map=array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY));
    }
    $s=function_exists('mb_strtolower')?mb_strtolower($s,'UTF-8'):strtolower(strtr($s,$map));
    return str_replace('ё','е',$s);
}

function autolink_tokens(string $s): array
{
    preg_match_all('/[\p{L}\p{M}\p{N}]+(?:-[\p{L}\p{M}\p{N}]+)*/u',$s,$m,PREG_OFFSET_CAPTURE);
    return $m[0]??[];
}

// Match only complete words and whitespace-separated phrases, not substrings.
function autolink_phrase(string $s): array
{
    $s=trim($s);
    if($s===''||strlen($s)>400||!preg_match('/\A[\p{L}\p{M}\p{N}]+(?:-[\p{L}\p{M}\p{N}]+)*(?:\s+[\p{L}\p{M}\p{N}]+(?:-[\p{L}\p{M}\p{N}]+)*)*\z/u',$s)){return [];}
    $words=array_map(static fn($t)=>autolink_lower($t[0]),autolink_tokens($s));
    if(count($words)>10||!preg_match('/\p{L}/u',$s)){return [];}
    if(count($words)===1&&preg_match('/\A.{1,2}\z/u',$words[0])){return [];}
    return $words;
}

function autolink_word_forms(string $word,bool $person=false): array
{
    $w=autolink_lower($word);$out=[$w=>true];
    if(!preg_match('/\A[а-я]{3,}\z/u',$w)){return $out;}
    // This is deliberately a conservative inflection rule set, not a lemmatizer.
    $rules=[
        'ия'=>['ии','ию','ией','иею','ий','иям','иями','иях'],
        'ие'=>['ия','ию','ием','ии','ий','иям','иями','иях'],
        'ость'=>['ости','остью','остей','остям','остями','остях'],
        'ность'=>['ности','ностью','ностей','ностям','ностями','ностях'],
        'ый'=>['ого','ому','ым','ом','ая','ой','ую','ое','ые','ых','ыми'],
        'ой'=>['ого','ому','ым','ом','ая','ой','ую','ое','ые','ых','ыми'],
        'ий'=>['его','ему','им','ем','яя','ей','юю','ее','ие','их','ими','ия','ию','ием','ии'],
        'ая'=>['ой','ую','ою','ые','ых','ым','ыми'],
        'яя'=>['ей','юю','ею','ие','их','им','ими'],
        'ое'=>['ого','ому','ым','ом','ые','ых','ыми'],
        'ее'=>['его','ему','им','ем','ие','их','ими'],
        'а'=>['ы','и','е','у','ой','ою','ам','ами','ах'],
        'я'=>['и','е','ю','ей','ею','ям','ями','ях'],
        'о'=>['а','у','ом','е','ам','ами','ах'],
        'е'=>['я','ю','ем','и','ям','ями','ях'],
        'й'=>['я','ю','ем','е','и','ев','ям','ями','ях'],
        'ь'=>['и','ью','ю','ем','е','я','ям','ями','ях','ей'],
    ];
    // Common indeclinable names and borrowed nouns.
    if(in_array($w,['делез','фуко','деррида','бодрийяр','пиаже','бовуар','жижек','эссе','интервью','кино'],true)&&in_array($w,['фуко','пиаже','эссе','интервью','кино'],true)){return $out;}
    // Avoid arbitrary inflections of already oblique plural/genitive endings.
    if(!$person&&preg_match('/(?:ов|ев|ей|ых|их|ами|ями|ах|ях|остью|остью)\z/u',$w)){return $out;}
    foreach($rules as $suffix=>$endings){
        if(!str_ends_with($w,$suffix)||strlen($w)<=strlen($suffix)){continue;}
        $stem=substr($w,0,-strlen($suffix));
        foreach($endings as $ending){
            if($suffix==='а'&&(($ending==='ы'&&preg_match('/[гкхжчшщ]\z/u',$stem))||($ending==='и'&&!preg_match('/[гкхжчшщ]\z/u',$stem)))){continue;}
            $out[$stem.$ending]=true;
        }
        return $out;
    }
    if(preg_match('/[бвгджзклмнпрстфхцчшщ]\z/u',$w)){
        $plural=preg_match('/[гкхжчшщ]\z/u',$w)?'и':'ы';
        foreach(['а','у','ом','е',$plural,'ов','ам','ами','ах'] as $end){$out[$w.$end]=true;}
        if($person&&preg_match('/(?:ов|ев|ин)\z/u',$w)){$out[$w.'ым']=true;}
    }
    return $out;
}

function autolink_name_order(string $title,bool $person): string
{
    if($person&&preg_match('/\A\s*([^,]+),\s*([^,]+)\s*\z/u',$title,$m)){return trim($m[2]).' '.trim($m[1]);}
    return trim($title);
}

function autolink_index(array $rows,array $aliases,array $config): array
{
    $index=['by_first'=>[],'ids'=>[],'exclude'=>[]];$keys=[];
    $add=function(int $id,string $phrase,bool $person,bool $morph)use(&$index,&$keys):void{
        $words=autolink_phrase($phrase);if(!$words){return;}
        $key=$id.'|'.implode(' ',$words).'|'.(int)$morph;if(isset($keys[$key])){return;}$keys[$key]=true;
        $sets=[];
        // A noun phrase such as "смерть автора" normally changes its head only.
        // In adjective+noun phrases and personal names, more words may change.
        $adjective=count($words)>1&&preg_match('/(?:ый|ий|ой|ая|яя|ое|ее)\z/u',$words[0]);
        foreach($words as $i=>$w){$sets[]=$morph&&($person||$i===0||$adjective)?autolink_word_forms($w,$person):[$w=>true];}
        $entry=['id'=>$id,'sets'=>$sets,'count'=>count($sets)];
        foreach($sets[0] as $form=>$_){$index['by_first'][$form][]=$entry;}
    };
    foreach($rows as $row){
        $id=(int)$row['id'];if($id<1){continue;}$index['ids'][$id]=true;
        $person=($row['machine_name']??'')==='person';
        $title=autolink_name_order($row['title'],$person);
        $add($id,$title,$person,$config['morph']);
        if(!$config['aliases']){continue;}
        $names=array_merge([$title],$aliases[$id]??[]);
        foreach($names as $name){
            $name=autolink_name_order($name,$person);
            $add($id,$name,$person,$config['morph']);
            if($person){
                $words=autolink_phrase($name);
                if(count($words)>=2){
                    $surname=$words[count($words)-1];
                    if(preg_match('/\A.{4,}\z/u',$surname)){$add($id,$surname,true,$config['morph']);}
                }
            }
        }
    }
    foreach(preg_split('/\R/u',$config['manual']??'')?:[] as $line){
        if(preg_match('/\A\s*([1-9][0-9]*)\s*\|\s*(.+?)\s*\z/u',$line,$m)&&isset($index['ids'][(int)$m[1]])){
            $add((int)$m[1],$m[2],false,false);
        }
    }
    foreach(preg_split('/\R/u',$config['exclude']??'')?:[] as $line){
        $words=autolink_phrase($line);if($words){$index['exclude'][implode(' ',$words)]=true;}
    }
    return $index;
}

// Return non-overlapping spans in source order. Longest phrase wins; ties for
// different materials are ambiguous and deliberately left unlinked.
function autolink_matches(string $text,array $index,array &$seen,bool $firstOnly): array
{
    $tokens=autolink_tokens($text);$norm=array_map(static fn($t)=>autolink_lower($t[0]),$tokens);
    $out=[];$n=count($tokens);$urlRanges=[];
    preg_match_all('~(?:https?://|www\.)[^\s<>]+|[\p{L}\p{N}._%+-]+@[\p{L}\p{N}.-]+\.[\p{L}]{2,}~iu',$text,$urls,PREG_OFFSET_CAPTURE);
    foreach($urls[0]??[] as [$value,$offset]){$urlRanges[]=[$offset,$offset+strlen($value)];}
    $range=0;
    for($i=0;$i<$n;$i++){
        $start=$tokens[$i][1];
        while(isset($urlRanges[$range])&&$urlRanges[$range][1]<=$start){$range++;}
        if(isset($urlRanges[$range])&&$start>=$urlRanges[$range][0]&&$start<$urlRanges[$range][1]){continue;}
        $best=0;$ids=[];$end=0;
        foreach($index['by_first'][$norm[$i]]??[] as $entry){
            $count=$entry['count'];if($count<$best||$i+$count>$n){continue;}
            $ok=true;
            for($j=0;$j<$count;$j++){
                $pos=$i+$j;
                if(!isset($entry['sets'][$j][$norm[$pos]])){$ok=false;break;}
                if($j){
                    $prevEnd=$tokens[$pos-1][1]+strlen($tokens[$pos-1][0]);
                    if(!preg_match('/\A\s+\z/u',substr($text,$prevEnd,$tokens[$pos][1]-$prevEnd))){$ok=false;break;}
                }
            }
            if(!$ok){continue;}
            if($count>$best){$best=$count;$ids=[];}
            $ids[$entry['id']]=true;
            $end=$tokens[$i+$count-1][1]+strlen($tokens[$i+$count-1][0]);
        }
        if(!$best){continue;}
        $phrase=implode(' ',array_slice($norm,$i,$best));$i+=$best-1;
        if(isset($index['exclude'][$phrase])||count($ids)!==1){continue;}
        if(isset($urlRanges[$range])&&$urlRanges[$range][0]<$end&&$urlRanges[$range][1]>$start){continue;}
        $id=(int)array_key_first($ids);
        // false marks targets excluded regardless of repetition settings (self).
        if(array_key_exists($id,$seen)&&($seen[$id]===false||$firstOnly)){continue;}
        $seen[$id]=true;$out[]=[$start,$end-$start,$id];
    }
    return $out;
}

function autolink_preview_text(string $text): string
{
    $text=trim(preg_replace('/\s+/u',' ',$text)??'');
    if(preg_match('/\A(.{0,420})/us',$text,$m)&&strlen($m[1])<strlen($text)){
        $short=preg_replace('/\s+\S*\z/u','',$m[1])??$m[1];
        return rtrim($short!==''?$short:$m[1]).'…';
    }
    return $text;
}

function autolink_preview_attributes(array $preview): array
{
    if(!is_string($preview['title']??null)||trim($preview['title'])===''){return [];}
    return ['data-autolink-title'=>$preview['title'],'data-autolink-summary'=>autolink_preview_text((string)($preview['summary']??''))];
}

function autolink_filter(string $html,bool $rich,array $index,int $self,callable $href,bool $firstOnly=true,array $previews=[]): string
{
    $seen=[$self=>false];
    if(!$rich){
        $text=html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $matches=autolink_matches($text,$index,$seen,$firstOnly);if(!$matches){return $html;}
        $out='';$last=0;
        foreach($matches as [$start,$length,$id]){
            $attrs='';foreach(autolink_preview_attributes($previews[$id]??[]) as $name=>$value){$attrs.=' '.$name.'="'.e($value).'"';}
            $out.=e(substr($text,$last,$start-$last)).'<a class="autolink" href="'.e($href($id)).'"'.$attrs.'>'.e(substr($text,$start,$length)).'</a>';
            $last=$start+$length;
        }
        return $out.e(substr($text,$last));
    }
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return $html;}
    // Preserve existing links, and avoid adding another link to their target.
    $targets=[];
    foreach($index['ids'] as $id=>$_){$targets[$href((int)$id)]=(int)$id;}
    foreach($body->getElementsByTagName('a') as $a){
        $existing=$a->getAttribute('href');
        if(isset($targets[$existing])){$seen[$targets[$existing]]=false;}
    }
    $nodes=[];
    $walk=function(DOMNode $node)use(&$walk,&$nodes):void{
        if($node instanceof DOMText){$nodes[]=$node;return;}
        if($node instanceof DOMElement&&in_array(strtolower($node->tagName),['a','h1','h2','h3','h4','h5','h6','pre','code','script','style','figcaption','caption','textarea'],true)){return;}
        foreach($node->childNodes as $child){$walk($child);}
    };
    $walk($body);$changed=false;
    foreach($nodes as $node){
        $text=$node->nodeValue;$matches=autolink_matches($text,$index,$seen,$firstOnly);
        if(!$matches){continue;}
        $parent=$node->parentNode;if(!$parent){continue;}
        $last=0;
        foreach($matches as [$start,$length,$id]){
            if($start>$last){$parent->insertBefore($doc->createTextNode(substr($text,$last,$start-$last)),$node);}
            $a=$doc->createElement('a');$a->setAttribute('class','autolink');$a->setAttribute('href',$href($id));
            foreach(autolink_preview_attributes($previews[$id]??[]) as $name=>$value){$a->setAttribute($name,$value);}
            $a->appendChild($doc->createTextNode(substr($text,$start,$length)));$parent->insertBefore($a,$node);
            $last=$start+$length;
        }
        if($last<strlen($text)){$parent->insertBefore($doc->createTextNode(substr($text,$last)),$node);}
        $parent->removeChild($node);$changed=true;
    }
    if(!$changed){return $html;}
    $out='';foreach($body->childNodes as $child){$out.=$doc->saveHTML($child);}
    return $out;
}

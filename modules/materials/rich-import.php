<?php
declare(strict_types=1);

/** Convert a stream of paragraphs/list items into properly nested HTML lists. */
function rich_import_blocks(array $blocks): string
{
    $out='';$stack=[];
    $close=function(int $level)use(&$out,&$stack):void{
        while(count($stack)>$level){$item=array_pop($stack);$out.='</li></'.$item['tag'].'>';}
    };
    foreach($blocks as $block){
        if(!isset($block['list'])){$close(0);$out.=$block['html'];continue;}
        $list=$block['list'];$depth=min(9,max(1,(int)$list['level']));
        // Missing parent levels are collapsed instead of generating empty list items.
        $depth=min($depth,count($stack)+1);
        $close($depth);
        if(count($stack)===$depth&&($stack[$depth-1]['key']!==$list['key']||$stack[$depth-1]['tag']!==$list['tag'])){$close($depth-1);}
        if(count($stack)<$depth){
            $tag=$list['tag']==='ol'?'ol':'ul';$start=(int)($list['start']??1);
            $type=$list['type']??'1';
            $out.='<'.$tag.($tag==='ol'&&$start!==1?' start="'.$start.'"':'').($tag==='ol'&&in_array($type,['a','A','i','I'],true)?' type="'.$type.'"':'').'><li>';
            $stack[]=['key'=>$list['key'],'tag'=>$tag];
        }else{$out.='</li><li>';}
        $out.=$block['html'];
    }
    $close(0);return $out;
}

/** Office HTML uses paragraphs with an mso-list marker instead of actual lists. */
function rich_import_office_lists(DOMElement $parent): void
{
    foreach(iterator_to_array($parent->childNodes) as $child){if($child instanceof DOMElement){rich_import_office_lists($child);}}
    $nodes=iterator_to_array($parent->childNodes);$run=[];$meta=[];
    $flush=function()use(&$run,&$meta,$parent):void{
        if(!$meta){$run=[];return;}
        $doc=$parent->ownerDocument;$blocks=[];
        foreach($meta as [$node,$list]){
            $html='';foreach($node->childNodes as $child){$html.=$doc->saveHTML($child);}
            $attrs='';foreach(['style','align','class'] as $attr){if($node->hasAttribute($attr)){$attrs.=' '.$attr.'="'.e($node->getAttribute($attr)).'"';}}
            $blocks[]=['html'=>'<p'.$attrs.'>'.$html.'</p>','list'=>$list];
        }
        $generated=rich_document(rich_import_blocks($blocks));
        $body=$generated->getElementsByTagName('body')->item(0);
        if($body){foreach(iterator_to_array($body->childNodes) as $n){$parent->insertBefore($doc->importNode($n,true),$run[0]);}}
        foreach($run as $n){$parent->removeChild($n);}
        $run=[];$meta=[];
    };
    foreach($nodes as $node){
        if($run&&($node instanceof DOMComment||($node instanceof DOMText&&trim($node->nodeValue)===''))){$run[]=$node;continue;}
        if(!$node instanceof DOMElement||strtolower($node->tagName)!=='p'||!preg_match('/mso-list\s*:\s*([^;]+?)[ ]+level(\d+)[ ]+([^;]+)/i',$node->getAttribute('style'),$m)){$flush();continue;}
        $mark='';
        foreach(iterator_to_array($node->getElementsByTagName('span')) as $span){
            if(preg_match('/mso-list\s*:\s*ignore\b/i',$span->getAttribute('style'))&&$span->parentNode){$mark.=trim($span->textContent);$span->parentNode->removeChild($span);}
        }
        $number=preg_match('/^\s*(\d{1,6})[.)]/u',$mark,$n)===1;
        $ordered=$number||preg_match('/^\s*[a-zа-яivxlcdm]+[.)]/iu',$mark)===1;
        $run[]=$node;$meta[]=[$node,['key'=>trim($m[1].' '.$m[3]),'level'=>(int)$m[2],'tag'=>$ordered?'ol':'ul','start'=>$number?(int)$n[1]:1]];
    }
    $flush();
}

// Embedded raster files in newly imported documents use the same upload optimizer.
function rich_import_image(string $src,?array $options,array &$warnings): string
{
    if(!$options||!$options['enabled']||!preg_match('~\Adata:(image/(?:png|jpeg|webp|gif));base64,~D',$src,$m)){return $src;}
    $raw=base64_decode(substr($src,strpos($src,',')+1),true);
    $info=is_string($raw)?@getimagesizefromstring($raw):false;
    if(!$info){return $src;}
    $tmp=null;
    try{
        $path='';
        if($m[1]==='image/jpeg'){
            $tmp=tmpfile();
            if(!$tmp||fwrite($tmp,$raw)!==strlen($raw)||!fflush($tmp)){throw new InvalidArgumentException('Не удалось записать временное изображение.');}
            $path=stream_get_meta_data($tmp)['uri'];
        }
        $out=image_optimized_raster(['raw'=>$raw,'mime'=>$m[1],'width'=>$info[0],'height'=>$info[1],'path'=>$path],$options,true);
        $result=rich_image('data:'.$out['mime'].';base64,'.base64_encode($out['raw']));
        if($result!==null){return $result;}
    }catch(InvalidArgumentException $error){
        // An optional conversion must not drop an otherwise accepted document image.
    }finally{if(is_resource($tmp)){fclose($tmp);}}
    $warnings['optimization']='Одно или несколько изображений сохранены в исходном формате: оптимизация не удалась. Их можно повторно загрузить через меню «Изображения».';
    return $src;
}

function rich_import_html(string $raw,?array $imageOptions=null): array
{
    $doc=rich_document($raw);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return ['html'=>'','warnings'=>[]];}
    $warnings=[];$images=0;$nodes=iterator_to_array($body->getElementsByTagName('*'));
    if(count($nodes)>25000){throw new InvalidArgumentException('Слишком сложная структура импортируемого текста.');}
    // Inspect detached server DOM only. Never fetch links, CSS or remote resources.
    foreach($nodes as $node){
        if(!$node->parentNode){continue;}
        $tag=strtolower($node->tagName);
        if($tag==='input'&&strtolower($node->getAttribute('type'))==='checkbox'){
            $node->parentNode->replaceChild($doc->createTextNode($node->hasAttribute('checked')?'☑ ':'☐ '),$node);
        }elseif($tag==='img'){
            $src=rich_image($node->getAttribute('src'));
            if($src===null||$images>=12){
                $alt=trim($node->getAttribute('alt'));
                $node->parentNode->replaceChild($doc->createTextNode($alt!==''?'[Изображение: '.$alt.']':'[Изображение не перенесено]'),$node);
                $warnings['images']='Недоступные, внешние или превышающие лимит изображения заменены текстовыми пометками. Вставьте их отдельно через меню «Изображения».';
            }else{$node->setAttribute('src',rich_import_image($src,$imageOptions,$warnings));$images++;}
        }elseif($tag==='p'||$tag==='div'){
            $class=$node->getAttribute('class');$style=rich_style($node);
            $target=null;
            if(preg_match('/(?:^|\s)MsoHeading([1-6])(?:\s|$)/i',$class,$m)){$target='h'.$m[1];}
            elseif(preg_match('/(?:^|\s)Mso(?:Intense)?Quote(?:\s|$)/i',$class)){$target='blockquote';}
            elseif(isset($style['border-bottom'])&&!in_array($style['border-bottom'],['none','0','0px'],true)){
                if(trim(str_replace("\u{00a0}",' ',$node->textContent))===''&&!$node->getElementsByTagName('img')->length){$target='hr';}
                else{$node->setAttribute('class',$class.' rich-rule-after');}
            }
            if($target!==null){
                $replacement=$doc->createElement($target);
                if($target!=='hr'){foreach(iterator_to_array($node->attributes) as $attr){$replacement->setAttribute($attr->name,$attr->value);}while($node->firstChild){$replacement->appendChild($node->firstChild);}}
                $node->parentNode->replaceChild($replacement,$node);
            }
        }
    }
    rich_import_office_lists($body);
    $html='';foreach($body->childNodes as $node){$html.=$doc->saveHTML($node);}
    return ['html'=>rich_clean($html),'warnings'=>array_values($warnings)];
}

/** The importer opens only named entries in the package; it never extracts a ZIP to disk. */
final class RichDocxImport
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const R='http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const A='http://schemas.openxmlformats.org/drawingml/2006/main';
    private ZipArchive $zip;
    private array $styles=[],$numbers=[],$abstract=[],$relations=[],$warnings=[],$listValues=[];
    private int $images=0,$imageBytes=0,$nodes=0;
    public function __construct(private ?array $imageOptions=null){}
    private function warn(string $key,string $text):void{$this->warnings[$key]=$text;}
    private function children(DOMNode $node,string $name=''):array
    {
        $out=[];foreach($node->childNodes as $child){if($child instanceof DOMElement&&$child->namespaceURI===self::W&&($name===''||$child->localName===$name)){$out[]=$child;}}
        return $out;
    }
    private function child(?DOMNode $node,string $name):?DOMElement
    {if(!$node){return null;}foreach($this->children($node,$name) as $child){return $child;}return null;}
    private function val(?DOMElement $node,string $name='val'):string{return $node?$node->getAttributeNS(self::W,$name):'';}
    private function flag(DOMElement $node):bool{return !in_array(strtolower($this->val($node)),['0','false','off','none'],true);}
    private function read(string $name,int $limit,bool $required=false):?string
    {
        $stat=$this->zip->statName($name);
        if($stat===false){if($required){throw new InvalidArgumentException('Файл не является поддерживаемым документом DOCX.');}return null;}
        if($stat['size']>$limit){throw new InvalidArgumentException('Часть документа превышает допустимый размер.');}
        $data=$this->zip->getFromName($name,$limit+1);
        if($data===false||strlen($data)!==(int)$stat['size']){throw new InvalidArgumentException('Не удалось прочитать часть документа.');}
        return $data;
    }
    private function xml(string $name,bool $required=false):?DOMElement
    {
        $raw=$this->read($name,8*1024*1024,$required);if($raw===null){return null;}
        if(preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i',str_replace("\0",'',$raw))){throw new InvalidArgumentException('Документ содержит неподдерживаемые XML-объявления.');}
        $doc=new DOMDocument();$previous=libxml_use_internal_errors(true);
        try{$ok=$doc->loadXML($raw,LIBXML_NONET|LIBXML_COMPACT);}finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        if(!$ok||$doc->doctype||!$doc->documentElement||$doc->getElementsByTagName('*')->length>100000){throw new InvalidArgumentException('Повреждённая или слишком сложная XML-структура документа.');}
        return $doc->documentElement;
    }
    private function runProperties(?DOMElement $props):array
    {
        $out=[];if(!$props){return $out;}
        foreach($this->children($props) as $p){
            $name=$p->localName;$value=$this->val($p);
            if(in_array($name,['b','i','strike','dstrike'],true)){$out[$name==='dstrike'?'strike':$name]=$this->flag($p);}
            elseif($name==='u'){$out['u']=$this->flag($p);}
            elseif($name==='color'&&preg_match('/\A[0-9a-f]{6}\z/iD',$value)){$out['color']='#'.$value;}
            elseif($name==='highlight'&&preg_match('/\A[A-Za-z]{1,20}\z/D',$value)){$out['background-color']=['darkBlue'=>'#000080','darkCyan'=>'#008080','darkGreen'=>'#008000','darkMagenta'=>'#800080','darkRed'=>'#800000','darkYellow'=>'#808000','darkGray'=>'#808080','lightGray'=>'#c0c0c0','cyan'=>'#00ffff','magenta'=>'#ff00ff','green'=>'#00ff00'][$value]??$value;}
            elseif($name==='shd'&&preg_match('/\A[0-9a-f]{6}\z/iD',$this->val($p,'fill'))){$out['background-color']='#'.$this->val($p,'fill');}
            elseif($name==='sz'&&ctype_digit($value)&&(int)$value<=200){$out['font-size']=((int)$value/2).'pt';}
            elseif($name==='rFonts'){$face=$this->val($p,'ascii')?:$this->val($p,'hAnsi');if(preg_match('/\A[A-Za-z0-9 -]{1,60}\z/D',$face)){$out['font-family']=$face;}}
            elseif($name==='vertAlign'){$out['vertical-align']=match($value){'superscript'=>'super','subscript'=>'sub',default=>'baseline'};}
        }
        return $out;
    }
    private function paragraphProperties(?DOMElement $p):array
    {
        if(!$p){return [];}
        $out=[];$jc=$this->val($this->child($p,'jc'));
        if(in_array($jc,['left','right','center','both','start','end'],true)){$out['align']=match($jc){'both'=>'justify','start'=>'left','end'=>'right',default=>$jc};}
        $outline=$this->val($this->child($p,'outlineLvl'));
        if(preg_match('/\A[0-5]\z/D',$outline)){$out['tag']='h'.((int)$outline+1);}
        $border=$this->child($this->child($p,'pBdr'),'bottom');
        if($border&&!in_array($this->val($border),['nil','none',''],true)){$out['rule']=true;}
        if($num=$this->child($p,'numPr')){
            if($id=$this->child($num,'numId')){$out['num']=$this->val($id);}
            if($level=$this->child($num,'ilvl')){$out['level']=(int)$this->val($level);}
        }
        return $out;
    }
    private function style(string $id,array $seen=[]):array
    {
        if($id===''||!isset($this->styles[$id])||isset($seen[$id])||count($seen)>=20){return ['p'=>[],'r'=>[]];}
        $seen[$id]=true;$s=$this->styles[$id];$base=$this->style($s['base'],$seen);
        return ['p'=>array_replace($base['p'],$s['p']),'r'=>array_replace($base['r'],$s['r'])];
    }
    private function metadata():void
    {
        if($root=$this->xml('word/styles.xml')){
            foreach($this->children($root,'style') as $s){
                $id=$this->val($s,'styleId');$name=$this->val($this->child($s,'name'));
                $p=$this->paragraphProperties($this->child($s,'pPr'));
                if(preg_match('/(?:heading|заголовок)\s*([1-6])$/iu',$name,$m)||preg_match('/^heading([1-6])$/i',$id,$m)){$p['tag']='h'.$m[1];}
                elseif(preg_match('/^(intense\s*)?quote$|^(цитата)$/iu',$name)){$p['tag']='blockquote';}
                $this->styles[$id]=['base'=>$this->val($this->child($s,'basedOn')),'p'=>$p,'r'=>$this->runProperties($this->child($s,'rPr'))];
            }
        }
        if($root=$this->xml('word/numbering.xml')){
            foreach($this->children($root,'abstractNum') as $a){
                $id=$this->val($a,'abstractNumId');foreach($this->children($a,'lvl') as $l){
                    $level=(int)$this->val($l,'ilvl');
                    $fmt=$this->val($this->child($l,'numFmt'));
                    $this->abstract[$id][$level]=['tag'=>$fmt==='bullet'?'ul':'ol','type'=>match($fmt){'lowerLetter'=>'a','upperLetter'=>'A','lowerRoman'=>'i','upperRoman'=>'I',default=>'1'},'start'=>(int)($this->val($this->child($l,'start'))?:1)];
                }
            }
            foreach($this->children($root,'num') as $n){
                $id=$this->val($n,'numId');$this->numbers[$id]=['abstract'=>$this->val($this->child($n,'abstractNumId')),'overrides'=>[]];
                foreach($this->children($n,'lvlOverride') as $l){
                    $start=$this->val($this->child($l,'startOverride'));if($start!==''){$this->numbers[$id]['overrides'][(int)$this->val($l,'ilvl')]=(int)$start;}
                }
            }
        }
        if($root=$this->xml('word/_rels/document.xml.rels')){
            foreach($root->childNodes as $r){if($r instanceof DOMElement&&$r->localName==='Relationship'&&$r->namespaceURI==='http://schemas.openxmlformats.org/package/2006/relationships'){$this->relations[$r->getAttribute('Id')]=['target'=>$r->getAttribute('Target'),'type'=>$r->getAttribute('Type'),'external'=>strtolower($r->getAttribute('TargetMode'))==='external'];}}
        }
    }
    private function image(DOMElement $drawing):string
    {
        $blip=$drawing->getElementsByTagNameNS(self::A,'blip')->item(0);
        $id=$blip instanceof DOMElement?$blip->getAttributeNS(self::R,'embed'):'';
        $r=$this->relations[$id]??null;
        $alt='';foreach($drawing->getElementsByTagName('*') as $n){if($n instanceof DOMElement&&$n->localName==='docPr'){$alt=$n->getAttribute('descr')?:$n->getAttribute('name');break;}}
        if($r&&!$r['external']&&str_ends_with($r['type'],'/image')&&preg_match('~\A(?:/word/|word/)?media/[A-Za-z0-9._-]+\z~D',$r['target'])&&$this->images<12){
            $path='word/media/'.basename($r['target']);$stat=$this->zip->statName($path);
            if($stat!==false&&$stat['size']<=1048576&&$this->imageBytes+$stat['size']<=2500000){
                $raw=$this->read($path,1048576);
                if($raw!==null&&($info=@getimagesizefromstring($raw))){
                    $src=rich_image('data:'.$info['mime'].';base64,'.base64_encode($raw));
                    if($src!==null){$this->images++;$this->imageBytes+=strlen($raw);$src=rich_import_image($src,$this->imageOptions,$this->warnings);return '<img src="'.e($src).'" alt="'.e($alt).'">';}
                }
            }
        }
        $this->warn('images','Не все изображения перенесены: поддерживаются встроенные растровые изображения до 1 МБ, не более 12. Остальные отмечены в тексте.');
        return e($alt!==''?'[Изображение: '.$alt.']':'[Изображение не перенесено]');
    }
    private function run(DOMElement $r,array $base):string
    {
        $rp=$this->child($r,'rPr');$style=$this->style($this->val($this->child($rp,'rStyle')));
        $props=array_replace($base,$style['r'],$this->runProperties($rp));$out='';
        foreach($this->children($r) as $n){
            $out.=match($n->localName){
                't'=>e($n->textContent),'tab'=>'&emsp;','br','cr'=>'<br>','noBreakHyphen'=>'&#8209;','softHyphen'=>'&shy;','drawing'=>$this->image($n),'pict','object'=>'[Объект не перенесён]','footnoteReference','endnoteReference'=>'[Сноска]',default=>''
            };
            if(in_array($n->localName,['pict','object','footnoteReference','endnoteReference'],true)){$this->warn('objects','Сноски, старые графические и вложенные объекты Word не переносятся автоматически.');}
        }
        foreach(['b'=>'strong','i'=>'em','u'=>'u','strike'=>'s'] as $prop=>$tag){if(!empty($props[$prop])){$out='<'.$tag.'>'.$out.'</'.$tag.'>';}}
        $css=[];foreach(['color','background-color','font-size','font-family','vertical-align'] as $key){if(isset($props[$key])){$css[]=$key.':'.$props[$key];}}
        return $css&&$out!==''?'<span style="'.e(implode(';',$css)).'">'.$out.'</span>':$out;
    }
    private function inline(DOMElement $parent,array $base,int $depth=0):string
    {
        if($depth>32||++$this->nodes>100000){throw new InvalidArgumentException('Слишком сложный документ.');}
        $out='';
        foreach($this->children($parent) as $n){
            if($n->localName==='r'){$out.=$this->run($n,$base);}
            elseif($n->localName==='hyperlink'){
                $label=$this->inline($n,$base,$depth+1);$r=$this->relations[$n->getAttributeNS(self::R,'id')]??null;
                $out.=$r&&$r['external']&&str_ends_with($r['type'],'/hyperlink')&&rich_link($r['target'])?'<a href="'.e($r['target']).'">'.$label.'</a>':$label;
            }elseif(in_array($n->localName,['ins','smartTag','sdt','sdtContent','customXml','fldSimple'],true)){$out.=$this->inline($n,$base,$depth+1);}
        }
        return $out;
    }
    private function paragraph(DOMElement $node):array
    {
        $p=$this->child($node,'pPr');$style=$this->style($this->val($this->child($p,'pStyle')));
        $format=array_replace($style['p'],$this->paragraphProperties($p));$tag=$format['tag']??'p';
        $text=$this->inline($node,array_replace($style['r'],$this->runProperties($this->child($p,'rPr'))));
        if(!empty($format['rule'])&&trim(strip_tags($text))===''&&!str_contains($text,'<img')){return ['html'=>'<hr>'];}
        $classes=[];if(isset($format['align'])){$classes[]='rich-'.$format['align'];}if(!empty($format['rule'])){$classes[]='rich-rule-after';}
        $attrs=$classes?' class="'.e(implode(' ',$classes)).'"':'';
        $html='<'.$tag.$attrs.'>'.($text===''?'<br>':$text).'</'.$tag.'>';
        $id=$format['num']??'';if($id!==''&&$id!=='0'){
            $level=max(0,min(8,(int)($format['level']??0)));$number=$this->numbers[$id]??null;
            $definition=$number?($this->abstract[$number['abstract']][$level]??[]):[];
            $initial=$number['overrides'][$level]??$definition['start']??1;
            $value=$this->listValues[$id][$level]??($initial-1);$value++;
            $this->listValues[$id][$level]=$value;
            foreach(array_keys($this->listValues[$id]) as $deeper){if($deeper>$level){unset($this->listValues[$id][$deeper]);}}
            return ['html'=>$html,'list'=>['level'=>$level+1,'key'=>$id,'tag'=>$definition['tag']??'ol','type'=>$definition['type']??'1','start'=>$value]];
        }
        return ['html'=>$html];
    }
    private function table(DOMElement $table,int $depth):string
    {
        $rows=[];$active=[];
        foreach($this->children($table,'tr') as $row){
            $cells=[];$next=[];$column=0;$index=count($rows);
            $header=$this->child($this->child($row,'trPr'),'tblHeader')!==null;
            foreach($this->children($row,'tc') as $cell){
                $p=$this->child($cell,'tcPr');$span=max(1,min(30,(int)$this->val($this->child($p,'gridSpan'))));
                $merge=$this->child($p,'vMerge');$continue=$merge&&$this->val($merge)!=='restart';
                if($continue&&isset($active[$column])){
                    [$r,$c]=$active[$column];$rows[$r][$c]['rowspan']=min(30,$rows[$r][$c]['rowspan']+1);$next[$column]=[$r,$c];
                    $content=$this->blocks($cell,$depth+1);
                    if(trim(strip_tags($content))!==''||str_contains($content,'<img')||str_contains($content,'<table')){$rows[$r][$c]['html'].=$content;}
                }else{
                    if($merge){$next[$column]=[$index,count($cells)];}
                    $cells[]=['tag'=>$header?'th':'td','colspan'=>$span,'rowspan'=>1,'html'=>$this->blocks($cell,$depth+1)];
                }
                $column+=$span;
            }
            $rows[]=$cells;$active=$next;
        }
        $out='<table><tbody>';
        foreach($rows as $row){$out.='<tr>';foreach($row as $c){$out.='<'.$c['tag'].($c['colspan']>1?' colspan="'.$c['colspan'].'"':'').($c['rowspan']>1?' rowspan="'.$c['rowspan'].'"':'').'>'.$c['html'].'</'.$c['tag'].'>';}$out.='</tr>';}
        return $out.'</tbody></table>';
    }
    private function blocks(DOMElement $node,int $depth=0):string
    {
        if($depth>20||++$this->nodes>100000){throw new InvalidArgumentException('Слишком сложный документ.');}
        $blocks=[];
        foreach($this->children($node) as $n){
            if($n->localName==='p'){$blocks[]=$this->paragraph($n);}
            elseif($n->localName==='tbl'){$blocks[]=['html'=>$this->table($n,$depth)];}
            elseif(in_array($n->localName,['sdt','sdtContent','customXml','ins'],true)){$blocks[]=['html'=>$this->blocks($n,$depth+1)];}
        }
        return rich_import_blocks($blocks);
    }
    public function convert(string $path):array
    {
        if(!class_exists('ZipArchive')){throw new InvalidArgumentException('Для DOCX требуется расширение PHP ZIP.');}
        $this->zip=new ZipArchive();
        if($this->zip->open($path,ZipArchive::RDONLY)!==true){throw new InvalidArgumentException('Не удалось открыть документ DOCX.');}
        try{
            if($this->zip->numFiles>2000){throw new InvalidArgumentException('Слишком много частей документа.');}
            $total=0;$seen=[];for($i=0;$i<$this->zip->numFiles;$i++){
                $stat=$this->zip->statIndex($i);if(!$stat||isset($seen[$stat['name']])){throw new InvalidArgumentException('Неоднозначная структура документа.');}
                $seen[$stat['name']]=true;$total+=$stat['size'];if($total>64*1024*1024){throw new InvalidArgumentException('Слишком большой распакованный документ.');}
            }
            $document=$this->xml('word/document.xml',true);$body=$this->child($document,'body');
            if(!$body){throw new InvalidArgumentException('Не найден текст документа Word.');}
            $this->metadata();$html=$this->blocks($body);
            return ['html'=>rich_clean($html),'warnings'=>array_values($this->warnings)];
        }finally{$this->zip->close();}
    }
}

<?php
declare(strict_types=1);

// Semantic mappings are local configuration, not a second store of material data.
function geo_types(): array
{
    return ['Article'=>'Статья','BlogPosting'=>'Запись блога','ScholarlyArticle'=>'Научная статья','Book'=>'Книга','Person'=>'Автор / персона','DefinedTerm'=>'Понятие','CreativeWorkSeries'=>'Цикл произведений','Movie'=>'Фильм','CollectionPage'=>'Коллекция','WebPage'=>'Страница'];
}
function geo_properties(string $type): array
{
    $common=['description'=>'Описание','image'=>'Изображение','sameAs'=>'Внешние страницы'];
    if($type==='Person'){return $common+['alternateName'=>'Имя на латинице / другое имя','identifier'=>'ORCID','knowsAbout'=>'Научные интересы'];}
    if($type==='DefinedTerm'){return $common+['alternateName'=>'Другие названия','termCode'=>'Код понятия'];}
    $p=$common+['inLanguage'=>'Язык','about'=>'Тематика','datePublished'=>'Дата публикации','dateModified'=>'Дата изменения','isPartOf'=>'Цикл / часть','author'=>'Автор','citation'=>'Источники','publisher'=>'Издательство / организация','identifier'=>'DOI / иной идентификатор'];
    if($type==='Book'){$p+=['isbn'=>'ISBN','numberOfPages'=>'Число страниц'];}
    if($type==='ScholarlyArticle'){$p+=['periodicalName'=>'Название журнала','issn'=>'ISSN журнала'];}
    return $p;
}
function geo_config(array $settings,int $typeId): array
{
    $v=json_decode((string)($settings['geo_type_'.$typeId]??''),true);
    if(!is_array($v)||!is_string($v['type']??null)||!isset(geo_types()[$v['type']])){return ['type'=>'Article','map'=>[],'social'=>[]];}
    $map=static fn($raw):array=>is_array($raw)?array_filter($raw,'is_string'):[];
    return ['type'=>$v['type'],'map'=>$map($v['map']??null),'social'=>$map($v['social']??null)];
}
function geo_social_properties(): array{return ['title'=>'Заголовок карточки','description'=>'Описание карточки','image'=>'Изображение карточки'];}
function geo_field_options(array $fields,string $property,array $settings): array
{
    $out=[''=>'Автоматически / не указывать'];
    $standard=match($property){
        'title'=>['title'=>'Заголовок'],
        'description'=>['summary'=>'Анонс','body'=>'Основной текст'],
        'image'=>['image_name'=>'Основное изображение'],
        'datePublished'=>['material_date'=>'Дата публикации (редактор)'],
        'dateModified'=>['updated_at'=>'Дата изменения (системная)'],
        'about','knowsAbout'=>['terms'=>'Термины словарей'],
        default=>[],
    };
    foreach($standard as $k=>$v){$out['s_'.$k]=$v;}
    $kinds=match($property){
        'image','sameAs'=>['url','text','textarea'],
        'datePublished','dateModified'=>['date','text'],
        'author','about','knowsAbout','isPartOf','publisher','citation'=>['text','textarea','select','entity_reference','term_reference','url'],
        'numberOfPages'=>['integer'],
        default=>['text','textarea','select','url'],
    };
    foreach($fields as $f){
        if(empty($f['public_flag'])||!field_attachment_enabled($settings,(int)$f['id'])||!in_array($f['field_type'],$kinds,true)){continue;}
        $key=field_shared_key($settings,(int)$f['id']);
        $out[$key!==''?'c_'.$key:'f_'.$f['id']]=$f['label'].($key!==''?' (общее)':'');
    }
    return $out;
}
function geo_normalize(array $input,array $fields,array $settings): array
{
    $type=$input['type']??'';
    foreach(['map','social'] as $g){if(isset($input[$g])&&!is_array($input[$g])){throw new InvalidArgumentException('Некорректное сопоставление.');}}
    if(!is_string($type)||!isset(geo_types()[$type])){throw new InvalidArgumentException('Выберите семантический тип.');}
    $out=['type'=>$type,'map'=>[],'social'=>[]];
    foreach(['map'=>geo_properties($type),'social'=>geo_social_properties()] as $group=>$props){
        foreach($props as $prop=>$label){
            $v=$input[$group][$prop]??'';
            if(!is_string($v)||!array_key_exists($v,geo_field_options($fields,$prop,$settings))){throw new InvalidArgumentException('Недоступный источник: '.$label);}
            if($v!==''){$out[$group][$prop]=$v;}
        }
    }
    return $out;
}
function geo_url(string $value): string
{
    $value=trim($value);
    if(strlen($value)>2048||preg_match('/[\x00-\x20\x7f]/',$value)||!filter_var($value,FILTER_VALIDATE_URL)){return '';}
    $p=parse_url($value);
    return in_array(strtolower($p['scheme']??''),['http','https'],true)&&!isset($p['user'])&&!isset($p['pass'])&&!empty($p['host'])?$value:'';
}
function geo_orcid(string $raw): string
{
    $raw=preg_replace('~^https://orcid\.org/~i','',trim($raw));
    if(!preg_match('/\A\d{4}-\d{4}-\d{4}-\d{3}[\dX]\z/D',$raw)){return '';}
    $digits=str_replace('-','',$raw);$n=0;
    for($i=0;$i<15;$i++){$n=($n+(int)$digits[$i])*2;}
    $check=(12-$n%11)%11;
    return $digits[15]===($check===10?'X':(string)$check)?'https://orcid.org/'.$raw:'';
}
function geo_book_number(string $raw,string $kind): string
{
    $v=strtoupper(preg_replace('/[ -]/','',trim($raw))??'');$sum=0;
    if($kind==='isbn'&&preg_match('/\A\d{13}\z/D',$v)){
        for($i=0;$i<13;$i++){$sum+=(int)$v[$i]*($i%2?3:1);}return $sum%10===0?$v:'';
    }
    $length=$kind==='issn'?8:10;
    if(strlen($v)!==$length||!preg_match('/\A\d+[\dX]\z/D',$v)){return '';}
    for($i=0;$i<$length;$i++){$sum+=($v[$i]==='X'?10:(int)$v[$i])*($length-$i);}
    if($sum%11!==0){return '';}
    return $kind==='issn'?substr($v,0,4).'-'.substr($v,4):$v;
}
function geo_date(string $raw): string
{
    if(!preg_match('/\A(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2}):(\d{2}))?\z/D',$raw,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])){return '';}
    if(isset($m[4])){if((int)$m[4]>23||(int)$m[5]>59||(int)$m[6]>59){return '';}return str_replace(' ','T',$raw).'Z';}
    return $raw;
}
function geo_entity_url(string $scope,int $id,array $settings): string
{
    $path=seo_canonical_path(['scope'=>$scope,'page_id'=>$id],$settings);
    return $path===null?'':seo_absolute($path,$settings);
}
function geo_source(array $source,string $key,array $settings): array
{
    if($key===''){return [];}
    $row=$source['row']??[];
    if($key==='s_terms'){
        $values=[];
        foreach($source['terms']??[] as $t){$values[]=['@type'=>'DefinedTerm','name'=>seo_text($t['label'],255),'url'=>geo_entity_url('term',(int)$t['id'],$settings)];}
        return $values;
    }
    if(str_starts_with($key,'s_')){
        $name=substr($key,2);
        if(!in_array($name,['title','summary','body','image_name','material_date','updated_at'],true)){return [];}
        if($name==='image_name'){return !empty($row['image_name'])&&image_path($row['image_name'])!==null?[seo_absolute('image.php?id='.(int)$row['id'],$settings)]:[];}
        return isset($row[$name])?[(string)$row[$name]]:[];
    }
    $f=null;
    if(str_starts_with($key,'c_')){$f=common_field_public_value($source['fields']??[],substr($key,2),$settings);}
    elseif(preg_match('/\Af_([1-9][0-9]*)\z/D',$key,$m)){
        foreach($source['fields']??[] as $candidate){if((int)$candidate['id']===(int)$m[1]){$f=$candidate;break;}}
    }
    if(!$f||(isset($f['public_flag'])&&!$f['public_flag'])||!field_attachment_enabled($settings,(int)$f['id'])){return [];}
    if($f['field_type']==='entity_reference'){
        $def=content_field((int)($source['type']['id']??0),(int)$f['id']);
        if(!$def||empty($def['public_flag'])){return [];}
        $out=[];
        foreach($f['links']??[] as $link){$out[]=['material_id'=>(int)$link['id'],'name'=>seo_text($link['title'],255)];}
        return $out;
    }
    if($f['field_type']==='term_reference'){
        $term=field_term_value($f,(string)$f['field_value']);
        return $term?[['@type'=>'DefinedTerm','name'=>seo_text($term['label'],255),'url'=>geo_entity_url('term',(int)$term['id'],$settings)]]:[];
    }
    return isset($f['field_value'])?[(string)$f['field_value']]:[];
}
function geo_person(int $id,array $settings,bool $profile=true): ?array
{
    $row=material_find($id,true);
    if(!$row){return null;}
    $type=content_type_for_material($id);
    if(!$type||geo_config($settings,(int)$type['id'])['type']!=='Person'){return null;}
    $url=geo_entity_url('material',$id,$settings);
    if($url===''){return null;}
    $p=['@type'=>'Person','@id'=>$url.'#person','name'=>seo_text($row['title'],255),'url'=>$url];
    if(!$profile){return $p;}
    $src=['row'=>$row,'type'=>$type,'fields'=>public_field_values($id),'terms'=>material_terms($id)];
    $cfg=geo_config($settings,(int)$type['id']);
    foreach(geo_properties('Person') as $prop=>$label){
        $v=geo_value($prop,geo_source($src,$cfg['map'][$prop]??'',$settings),$settings);
        if($prop==='identifier'){$orcid=is_string($v)?geo_orcid($v):'';if($orcid!==''){$p['identifier']=['@type'=>'PropertyValue','propertyID'=>'ORCID','value'=>substr($orcid,strlen('https://orcid.org/'))];$p['sameAs']=array_values(array_unique(array_merge((array)($p['sameAs']??[]),[$orcid])));}}elseif($v!==null){$p[$prop]=$v;}
    }
    if(!isset($p['description'])&&($desc=seo_text((string)($row['summary']??'')))!==''){$p['description']=$desc;}
    if(!isset($p['image'])&&!empty($row['image_name'])&&image_path($row['image_name'])!==null){$p['image']=seo_absolute('image.php?id='.$id,$settings);}
    return $p;
}
function geo_value(string $prop,array $values,array $settings): mixed
{
    $out=[];
    foreach($values as $v){
        if(is_array($v)){
            if(isset($v['material_id'])){
                if($prop==='author'){$v=geo_person($v['material_id'],$settings);if(!$v){continue;}}
                elseif(in_array($prop,['about','knowsAbout','isPartOf','citation','publisher'],true)){
                    $target=material_find($v['material_id'],true);if(!$target){continue;}
                    $type=content_type_for_material((int)$target['id']);$kind=$type?geo_config($settings,(int)$type['id'])['type']:'WebPage';
                    $v=['@type'=>$prop==='publisher'?($kind==='Person'?'Person':'Organization'):$kind,'name'=>seo_text($target['title'],255),'url'=>geo_entity_url('material',(int)$target['id'],$settings)];
                }else{continue;}
            }elseif($prop==='author'){$v=['@type'=>'Person','name'=>$v['name'],'url'=>$v['url']??''];}
            elseif(!in_array($prop,['about','knowsAbout','isPartOf','citation'],true)){continue;}
            $out[]=$v;continue;
        }
        if(!is_string($v)){continue;}
        if($prop==='sameAs'){
            foreach(preg_split('/\R/u',$v)?:[] as $line){if(($url=geo_url($line))!==''){$out[]=$url;}}continue;
        }
        if($prop==='image'){$v=geo_url($v);}
        elseif(in_array($prop,['datePublished','dateModified'],true)){$v=geo_date(trim($v));}
        elseif(in_array($prop,['isbn','issn'],true)){$v=geo_book_number($v,$prop);}
        elseif($prop==='numberOfPages'){$v=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($v===false){continue;}}
        elseif($prop==='inLanguage'){$v=preg_match('/\A[a-z]{2,3}(?:-[A-Za-z0-9]{2,8})*\z/D',trim($v))?trim($v):'';}
        else{$v=seo_text($v,$prop==='description'?160:500);}
        if($v===''){continue;}
        if($prop==='author'){$v=['@type'=>'Person','name'=>$v];}
        elseif($prop==='publisher'){$v=['@type'=>'Organization','name'=>$v];}
        $out[]=$v;
    }
    if(!$out){return null;}
    return in_array($prop,['author','about','knowsAbout','sameAs','citation'],true)?(count($out)===1?$out[0]:$out):$out[0];
}
function geo_metadata(array $meta,array $source,array $settings): array
{
    if(!$meta['public']||$meta['noindex']||$meta['canonical']===''||($source['row']['status']??'')!=='published'){return $meta;}
    $cfg=geo_config($settings,(int)($source['type']['id']??0));$type=$cfg['type'];$url=$meta['canonical'];
    $data=['@context'=>'https://schema.org','@type'=>$type,'@id'=>$url.($type==='Person'?'#person':'#work'),'url'=>$url];
    $data[in_array($type,['Article','BlogPosting','ScholarlyArticle'],true)?'headline':'name']=$meta['label'];
    if($meta['description']!==''){$data['description']=$meta['description'];}
    if($meta['image']!==''){$data['image']=$meta['image'];}
    if($type!=='Person'&&$type!=='DefinedTerm'){$data['mainEntityOfPage']=$url;}
    foreach(geo_properties($type) as $prop=>$label){
        $v=geo_value($prop,geo_source($source,$cfg['map'][$prop]??'',$settings),$settings);
        if($type==='Person'&&$prop==='identifier'){
            $orcid=is_string($v)?geo_orcid($v):'';
            if($orcid!==''){$data['identifier']=['@type'=>'PropertyValue','propertyID'=>'ORCID','value'=>substr($orcid,strlen('https://orcid.org/'))];$data['sameAs']=array_values(array_unique(array_merge((array)($data['sameAs']??[]),[$orcid])));}
        }elseif($v!==null){$data[$prop]=$v;}
    }
    // ISSN describes the periodical, not the individual article.
    if($type==='ScholarlyArticle'&&isset($data['periodicalName'])){
        $periodical=['@type'=>'Periodical','name'=>$data['periodicalName']];
        if(isset($data['issn'])){$periodical['issn']=$data['issn'];}
        if(isset($data['isPartOf'])){$data['isPartOf']=[$data['isPartOf'],$periodical];}else{$data['isPartOf']=$periodical;}
    }
    unset($data['issn'],$data['periodicalName']);
    if($type==='Person'){$data=['@context'=>'https://schema.org','@type'=>'ProfilePage','@id'=>$url.'#page','url'=>$url,'mainEntity'=>array_diff_key($data,['@context'=>true])];}
    $meta['structured']=$data;
    $meta['type']=in_array($type,['Article','BlogPosting','ScholarlyArticle'],true)?'article':($type==='Book'?'book':'website');
    $meta['social']=['title'=>$meta['label'],'description'=>$meta['description'],'image'=>$meta['image']];
    foreach(geo_social_properties() as $prop=>$label){
        $val=geo_value($prop,geo_source($source,$cfg['social'][$prop]??'',$settings),$settings);
        if(is_string($val)&&$val!==''){$meta['social'][$prop]=$val;}
    }
    if($meta['social']['image']===''){$meta['social']['image']=geo_url((string)($settings['geo_social_image']??''));}
    $meta['extra_og']=[];
    if($meta['type']==='article'){
        foreach(['datePublished'=>'article:published_time','dateModified'=>'article:modified_time'] as $p=>$tag){if(isset($data[$p])){$meta['extra_og'][$tag]=[$data[$p]];}}
        $authors=$data['author']??[];if(isset($authors['@type'])){$authors=[$authors];}
        foreach($authors as $a){if(!empty($a['url'])){$meta['extra_og']['article:author'][]=$a['url'];}}
        foreach($source['terms']??[] as $t){$meta['extra_og']['article:tag'][]=seo_text($t['label'],255);}
    }
    return $meta;
}
function geo_robots(): array
{
    return ['GPTBot'=>'OpenAI: обучение','OAI-SearchBot'=>'OpenAI: поиск','ClaudeBot'=>'Anthropic: обучение','Claude-SearchBot'=>'Anthropic: поиск','PerplexityBot'=>'Perplexity: поиск','Google-Extended'=>'Google: использование для генеративного ИИ'];
}

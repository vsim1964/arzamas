<?php
declare(strict_types=1);

// The input is already sanitized public article HTML, not imported raw markup.
// Never alter the stored text. The same prepared HTML feeds both the text and TOC.
function material_toc_document(string $html,int $materialId): array
{
    $empty=['html'=>$html,'entries'=>[],'roots'=>[]];
    if(!class_exists('DOMDocument')||!preg_match('/<h[1-6](?:\s|>)/i',$html)){return $empty;}
    $doc=rich_document($html);$body=$doc->getElementsByTagName('body')->item(0);
    if(!$body){return $empty;}
    $xpath=new DOMXPath($doc);
    $nodes=$xpath->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6',$body);
    if($nodes===false){return $empty;}
    $used=[];
    foreach($xpath->query('.//*[@id]',$body) as $node){$used[$node->getAttribute('id')]=true;}
    $entries=[];$roots=[];$stack=[];$occurrences=[];
    foreach($nodes as $node){
        $label=trim(preg_replace('/[\s\x{00a0}]+/u',' ',$node->textContent)??'');
        if($label===''){continue;}
        $level=(int)substr($node->tagName,1);
        $key=substr(hash('sha256',$label),0,20);
        $base='cms-toc-'.$materialId.'-'.$key;
        $occurrences[$key]=($occurrences[$key]??0)+1;
        $anchor=$base.'-'.$occurrences[$key];
        while(isset($used[$anchor])){$anchor=$base.'-'.(++$occurrences[$key]);}
        $used[$anchor]=true;
        // Preserve any extension-provided ID by adding a separate anchor in that case.
        if($node->hasAttribute('id')){
            $marker=$doc->createElement('span');$marker->setAttribute('id',$anchor);
            $node->insertBefore($marker,$node->firstChild);
        }else{$node->setAttribute('id',$anchor);}
        while($stack&&$entries[end($stack)]['level']>=$level){array_pop($stack);}
        $index=count($entries);
        $entries[]=['id'=>$anchor,'label'=>$label,'level'=>$level,'children'=>[]];
        if($stack){$entries[end($stack)]['children'][]=$index;}else{$roots[]=$index;}
        $stack[]=$index;
    }
    if(!$entries){return $empty;}
    $result='';
    foreach($body->childNodes as $child){$result.=$doc->saveHTML($child);}
    return ['html'=>$result,'entries'=>$entries,'roots'=>$roots];
}

// Cache only for the current request. Changes/imports need no backfill or storage.
function material_rich_article(array $row,array $record): array
{
    static $cache=[];
    $id=(int)$row['id'];
    $key=$id.':'.hash('sha256',$record['html']).':'.($row['status']??'').':'.($GLOBALS['cms_render_theme']??'');
    if(!isset($cache[$key])){
        $html=rich_footnotes_public(rich_clean($record['html'],true),$id);
        $html=extension_filter_article($html,$row,true);
        try{$cache[$key]=material_toc_document($html,$id);}
        catch(Throwable $error){
            error_log('CMS material TOC: '.get_class($error));
            $cache[$key]=['html'=>$html,'entries'=>[],'roots'=>[]];
        }
    }
    return $cache[$key];
}

function material_toc_list(array $entries,array $indices): void
{
    echo '<ul class="material-toc-list">';
    foreach($indices as $i){
        $entry=$entries[$i];
        $link='<a href="#'.e($entry['id']).'">'.e($entry['label']).'</a>';
        echo '<li>';
        if($entry['children']){
            // Native details/summary works without JavaScript, including keyboard control.
            echo '<details><summary>'.$link.'</summary>';
            material_toc_list($entries,$entry['children']);
            echo '</details>';
        }else{echo '<div class="material-toc-leaf">'.$link.'</div>';}
        echo '</li>';
    }
    echo '</ul>';
}
function render_material_toc(array $row): void
{
    $record=rich_record((int)$row['id']);
    if($record===null){return;}
    try{$article=material_rich_article($row,$record);}
    catch(Throwable $error){error_log('CMS material TOC: '.get_class($error));return;}
    if(!$article['entries']){return;}
    echo '<nav class="material-toc" aria-label="Оглавление материала">';
    material_toc_list($article['entries'],$article['roots']);
    echo '</nav>';
}

// Existing installations need no migration. The built-in field and block type
// exist immediately; create a library record only on explicit placement.
function material_toc_library_block(): int
{
    foreach(block_library_list() as $block){
        if($block['kind']==='material_toc'&&!empty($block['enabled'])){return (int)$block['id'];}
    }
    return block_save(0,array_replace(block_definition_defaults(),['label'=>'Оглавление материала','kind'=>'material_toc']));
}

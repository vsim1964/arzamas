<?php
declare(strict_types=1);

// The context is supplied by a successful public controller, never read from request parameters here.
function context_material_fields(array $fields): array
{
    $info=[];$links=[];$subtitle='';
    foreach($fields as $field){
        if(($field['machine_name']??'')==='subtitle'&&in_array($field['field_type'],['text','textarea'],true)){$subtitle=$field['field_value'];continue;}
        if($field['field_type']==='entity_reference'||(($field['machine_name']??'')==='see_also'&&$field['field_type']!=='image')){$links[]=$field;}
        else{$info[]=$field;}
    }
    return ['info'=>$info,'links'=>$links,'subtitle'=>$subtitle];
}
// Resolve the exact public value used by an independent field block.
function context_material_individual_field(array $block,array $fields,array $settings): ?array
{
    switch($block['kind']){
        case 'material_common_field':
            return common_field_public_value($fields,(string)($block['body']??''),$settings);
        case 'material_field':
            foreach($fields as $f){if((int)$f['id']===material_id($block['body']??'')){return $f;}}
            break;
        case 'material_subtitle':
            foreach($fields as $f){
                if(($f['machine_name']??'')==='subtitle'&&in_array($f['field_type'],['text','textarea'],true)){return $f;}
            }
            break;
    }
    return null;
}
function render_material_individual_field(string $kind,array $field): void
{
    if($kind==='material_subtitle'){
        if(trim($field['field_value'])!==''){echo '<p class="material-subtitle">'.e($field['field_value']).'</p>';}
    }else{render_public_fields([$field],theme_render_option('field_paragraphs'),false);}
}
function render_context_block(array $block,array $context): void
{
    $kind=$block['kind'];
    if(block_context_kind($kind)===null||!block_context_available($kind,$context)){return;}
    $source=$context['source'];$row=$source['row'];$id=(int)$row['id'];
    switch($kind){
        case 'material_title':
            $tag=isset($context['layout_mode'])||isset($block['field_element'])?'h1':'h2';echo '<'.$tag.' class="context-object-title">'.e($row['title']).'</'.$tag.'>';break;
        case 'material_summary':
            if(trim((string)($row['summary']??''))!==''){echo '<p class="excerpt">'.e($row['summary']).'</p>';}break;
        case 'material_type_label':
            if(!empty($source['type']['label'])){echo '<p class="muted">'.e($source['type']['label']).'</p>';}break;
        case 'material_date':
            if(!empty($row['material_date'])){echo '<time datetime="'.e($row['material_date']).'">'.e($row['material_date']).'</time>';}break;
        case 'material_updated':
            if(!empty($row['updated_at'])){echo '<time>'.e($row['updated_at']).'</time>';}break;
        case 'material_author':
            $q=database()->prepare('SELECT username FROM cms_users WHERE id=?');$q->execute([(int)$row['author_id']]);$name=$q->fetchColumn();
            if($name!==false){echo '<p>'.e($name).'</p>';}break;
        case 'material_status':
            echo '<p>'.e(material_statuses()[$row['status']]??'').'</p>';break;
        case 'material_common_field':
        case 'material_field':
        case 'material_subtitle':
            $field=context_material_individual_field($block,$source['fields']??[],$kind==='material_common_field'?site_settings():[]);
            if($field){render_material_individual_field($kind,$field);}break;
        case 'material_text':
            render_article_body($row);break;
        case 'material_toc':
            if((($context['layout_mode']??'native')!=='blocks'||($context['scope']??'')==='home')&&!in_array('material_text',$context['group_standard_placed']??[],true)
                &&!type_group_standard_options($context['group_settings']??site_settings(),(int)($source['type']['id']??0))['body']){break;}
            render_material_toc($row);break;
        case 'material_image':
            if(!empty($row['image_name'])){echo '<img class="article-image" src="'.e(url('image.php?id='.$id)).'" alt="'.e($row['title']).'">';}break;
        case 'material_sidebar_image':
            if(material_sidebar_image($id)!==null){echo '<img class="article-image" src="'.e(url('image.php?id='.$id.'&slot=sidebar')).'" alt="'.e($row['title']).'">';}break;
        case 'material_fields':
            $group=$block['options']['group']??block_options($block['body']??'')['group']??null;
            $fields=$source['fields']??[];
            // An explicit block composition retains its own selection and formatting.
            if($group===null){
                $settings=$context['group_settings']??site_settings();
                $fields=field_group_filter($fields,$settings);
                $typeId=(int)($source['type']['id']??0);
                foreach(type_group_standard_block_kinds($settings,$typeId,$context['group_standard_placed']??[],($context['layout_mode']??'native')==='blocks') as $standardKind){
                    if($standardKind==='material_type_label'){
                        if(!empty($source['type']['label'])){echo '<p class="muted">'.e($source['type']['label']).'</p>';}
                    }elseif($standardKind==='material_toc'){
                        ob_start();render_context_block(array_replace($block,['kind'=>$standardKind]),$context);$toc=(string)ob_get_clean();
                        if($toc!==''){echo '<h2>Оглавление</h2>'.$toc;}
                    }else{render_context_block(array_replace($block,['kind'=>$standardKind]),$context);}
                }
            }
            $fields=block_group_fields($fields,$group);
            render_public_fields($fields,theme_render_option('field_paragraphs'));break;
        case 'material_terms':
            $heading=material_classification_context_heading(site_settings(),$context);
            // A legacy block with its own visible title keeps that label; otherwise
            // retain the historically visible native classification heading.
            $heading??=['show_title'=>true,'title'=>!empty($block['show_title'])?($block['label']??'Классификация'):'Классификация'];
            render_material_terms($source['terms']??[],$heading);break;
        case 'material_outgoing':
            $parts=context_material_fields($source['fields']??[]);
            if($parts['links']){if(empty($block['show_title'])){echo '<h2>Связи и дополнительные материалы</h2>';}render_material_link_fields($parts['links']);}break;
        case 'material_incoming':
            render_reverse_references($source['related']??[],$id,(int)($source['related_page']??1));break;
        case 'material_metadata':
            $type=$source['type']??[];
            $display=type_metadata_options(site_settings(),(int)($type['id']??0));
            $parts=[];
            if($display['show_type']&&!in_array('material_type_label',$context['group_standard_placed']??[],true)&&!empty($type['label'])){$parts[]=e($type['label']);}
            if($display['show_date']&&!in_array('material_date',$context['group_standard_placed']??[],true)&&!empty($row['material_date'])){$parts[]='<time datetime="'.e($row['material_date']).'">'.e($row['material_date']).'</time>';}
            if($parts){echo '<p class="muted">'.implode(' · ',$parts).'</p>';}break;
        case 'vocabulary_title':
        case 'term_title':
            $tag=($context['layout_mode']??'')==='blocks'?'h1':'h2';echo '<'.$tag.' class="context-object-title">'.e($row['label']).'</'.$tag.'>';break;
        case 'vocabulary_description':
        case 'term_description':
            if(trim((string)($row['description']??''))!==''){echo '<div class="article-body">'.e($row['description']).'</div>';}break;
        case 'vocabulary_terms':
            $terms=$source['terms']??[];
            if(!$terms){if(($context['layout_mode']??'')==='blocks'){echo '<p>Терминов пока нет.</p>';}break;}
            render_index_list($terms,'term');break;
        case 'term_children':
            $children=$source['children']??[];
            if(!$children){break;}
            if(empty($block['show_title'])){echo '<h2 class="index-subheading">Подрубрики</h2>';}render_index_list($children,'term');break;
        case 'term_path':
            $parent=$source['parent']??null;
            ?><nav aria-label="Навигационная цепочка"><a href="<?= e(url('taxonomy.php')) ?>">Рубрики</a> / <a href="<?= e(url('vocabulary.php?id='.$row['vocabulary_id'])) ?>"><?= e($row['vocabulary_label']) ?></a><?php if($parent): ?> / <a href="<?= e(url('term.php?id='.$parent['id'])) ?>"><?= e($parent['label']) ?></a><?php endif; ?> / <span aria-current="page"><?= e($row['label']) ?></span></nav><?php break;
        case 'term_materials':
            $rows=$source['materials']??[];$page=(int)($source['page']??1);
            if(!$rows&&$page===1){if(($context['layout_mode']??'')==='blocks'){echo '<p>Опубликованных материалов пока нет.</p>';}break;}
            if(empty($block['show_title'])){echo '<h2 class="catalog-heading index-subheading">Материалы рубрики</h2>';}
            if($rows){render_index_list(array_slice($rows,0,20));}
            if($page>1||count($rows)>20): ?><div class="pagination"><?php if($page>1): ?><a href="<?= e(url('term.php?id='.$id.'&page='.($page-1))) ?>">Назад</a><?php endif; ?><?php if(count($rows)>20&&$page<100000): ?><a href="<?= e(url('term.php?id='.$id.'&page='.($page+1))) ?>">Далее</a><?php endif; ?></div><?php endif;
            break;
    }
}

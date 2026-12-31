<?php
declare(strict_types=1);

// Automatic fields are virtual placements. No library block or published layout is modified.
function field_display_block_plan(array $blocks,array $context,array $groups): array
{
    $title=null;$text=null;$metadata=null;
    foreach($blocks as $i=>$b){
        if(!block_matches($b,$context)){continue;}
        if($b['kind']==='material_title'&&$title===null){$title=$i;}
        if($b['kind']==='material_text'&&$text===null){$text=$i;}
        if($b['kind']==='material_metadata'&&$metadata===null){$metadata=$i;}
    }
    // If full material parts are unavailable, preserve the layout/fallback behavior.
    if($title===null||$text===null){return [$blocks,false];}
    $header=$title;
    if($metadata!==null&&$metadata>$title&&$blocks[$metadata]['region']===$blocks[$title]['region']){$header=$metadata;}
    $virtual=static function(array $fields,string $position,array $anchor,?string $region=null): array {
        $items=[];
        foreach($fields as $field){
            $items[]=array_replace($anchor,['id'=>0,'placement_id'=>0,'kind'=>'material_field','label'=>$field['label'],
                'body'=>(string)$field['id'],'show_title'=>false,'options'=>[],'region'=>$region??$anchor['region'],
                'auto_field'=>$field,'auto_position'=>$position,'weight'=>(int)$field['weight']]);
        }
        return $items;
    };
    $out=[];
    foreach($blocks as $i=>$b){
        if($i===$text){array_push($out,...$virtual($groups['before'],'before',$b));}
        $out[]=$b;
        if($i===$header){array_push($out,...$virtual($groups['header'],'header',$b));}
        if($i===$text){array_push($out,...$virtual($groups['after'],'after',$b));}
    }
    array_push($out,...$virtual($groups['sidebar'],'sidebar',$blocks[$title],'right'));
    // Full-layout sidebar fields and blocks share the same ordering.
    $right=[];foreach($out as $i=>$item){if($item['region']==='right'){$right[$i]=$item;}}
    if($groups['sidebar']&&$right){
        uasort($right,static fn($a,$b)=>(int)$a['weight']<=>(int)$b['weight']);
        $indices=array_keys(array_filter($out,static fn($item)=>$item['region']==='right'));
        foreach(array_values($right) as $i=>$item){$out[$indices[$i]]=$item;}
    }
    return [$out,true];
}

// Resolve and render independent field blocks before planning automatic output.
// Cache the inner HTML to avoid a second render; only successful blocks claim values.
function field_independent_block_plan(array $blocks,array $context,array $settings,array $placementSettings): array
{
    $claimed=[];
    foreach($blocks as &$block){
        if(!in_array($block['kind'],['material_field','material_common_field','material_subtitle'],true)||!block_matches($block,$context)){continue;}
        $level=ob_get_level();ob_start();
        try{
            $block['options']=block_options($block['options']??$placementSettings['placement_options_'.($block['placement_id']??0)]??[]);
            $field=context_material_individual_field($block,$context['source']['fields']??[],$settings);
            if($field&&!isset($claimed[(int)$field['id']])&&($field['field_type']==='entity_reference'? !empty($field['links']):trim((string)($field['field_value']??''))!=='')){render_material_individual_field($block['kind'],$field);}
            $html=(string)ob_get_clean();
            $block['independent_field_html']=$html;
            if($field&&trim($html)!==''){$claimed[(int)$field['id']]=true;}
        }catch(Throwable $error){
            while(ob_get_level()>$level){ob_end_clean();}
            $block['independent_field_html']='';
            error_log('CMS independent field '.(int)$block['id'].': '.get_class($error));
        }
    }
    unset($block);
    return [$blocks,$claimed];
}

// Build region contents before the outer layout is emitted. A broken block
// never prevents the main page from being displayed.
function prepare_public_regions(array $context,?array $placements=null,?array &$renderedKinds=null,?array &$regionParts=null,?array &$placedFieldIds=null): array
{
    $placedFieldIds=[];
    $regions=region_empty_map($context);
    if(!$context||!installed()){return $regions;}
    try{
        if(!materials_ready()){return $regions;}
        $blocks=$placements??blocks_list(true);
        $fieldSettings=site_settings();
        $settings=$placements===null?$fieldSettings:[];
    }catch(Throwable $error){error_log('CMS blocks: '.get_class($error));return $regions;}
    $fieldContext=$context;
    if(($context['source']['kind']??null)==='material'){
        $overrides=$context['material_field_overrides']??layout_field_context_config($fieldSettings,$context);
        [$blocks,$hidden,$hiddenStandard]=layout_field_virtual_plan($blocks,$context,$fieldSettings,$overrides);
        [$blocks,$claimed]=field_independent_block_plan($blocks,$context,$fieldSettings,$settings);
        $placedFieldIds=$hidden+$claimed;
        $blocks=layout_set_plan($blocks,$context,$fieldSettings,$overrides,$placedFieldIds);
        $context['material_explicit_field_ids']=$placedFieldIds;
        $allFields=field_exclude_placed($context['source']['fields']??[],$placedFieldIds);
        $fieldContext['source']['fields']=$allFields;
        $included=field_group_filter($allFields,$fieldSettings);
        $groups=field_display_groups($included,$fieldSettings);
        if(count($groups['legacy'])!==count($included)){
            $auto=($context['layout_mode']??'native')!=='blocks';
            if(!$auto){[$blocks,$auto]=field_display_block_plan($blocks,$context,$groups);}
            if($auto){
                $automatic=array_column(array_merge($groups['header'],$groups['before'],$groups['after'],$groups['sidebar']),null,'id');
                // Excluded fields are still available to their independent blocks.
                $fieldContext['source']['fields']=array_values(array_filter($allFields,static fn($f)=>!isset($automatic[$f['id']])));
            }
        }
        $fieldContext['group_settings']=$fieldSettings;
        $fieldContext['group_standard_placed']=array_merge($hiddenStandard,array_values(array_map(static fn($b)=>$b['kind'],array_filter($blocks,static fn($b)=>block_matches($b,$context)))));

    }
    $catalog=null;$types=null;$standardRendered=[];
    foreach($blocks as $block){
        if(!block_matches($block,$context)){continue;}
        $standardKind=in_array($block['kind'],layout_standard_field_map(),true);
        if(($placements!==null||!empty($overrides))&&$standardKind&&isset($standardRendered[$block['kind']])){continue;}
        $level=ob_get_level();ob_start();
        try{
            $localOptions=block_options($block['options']??$settings['placement_options_'.($block['placement_id']??0)]??[]);
            $block['options']=block_effective_options($localOptions,block_library_style($fieldSettings,(int)$block['id']));
            if(isset($block['set_members'])){
                render_public_fields($block['set_members'],theme_render_option('field_paragraphs'));
            }elseif(isset($block['auto_field'])){
                render_positioned_fields([$block['auto_field']],$block['auto_position'],theme_render_option('field_paragraphs'));
            }elseif(isset($block['independent_field_html'])){
                echo $block['independent_field_html'];
            }elseif($block['kind']==='text'){
                ?><div class="block-text"><?php foreach(preg_split('/\R[ \t]*\R/u',trim($block['body']))?:[] as $part): ?><p><?= e($part) ?></p><?php endforeach; ?></div><?php
            }elseif($block['kind']==='html'){
                echo '<div class="block-html rich-content">'.rich_clean($block['body'],true).'</div>';
            }elseif($block['kind']==='image_block'){
                $path=image_path($block['body']);if(!$path||!is_file($path)||is_link($path)){ob_end_clean();continue;}
                echo '<img class="block-image" src="'.e(url('block-image.php?id='.$block['id'])).'" alt="'.e($block['label']).'" loading="lazy">';
            }elseif($block['kind']==='taxonomy'){
                $vocab=vocabulary((int)$block['vocabulary_id']);
                if(!$vocab){ob_end_clean();continue;}
                $terms=taxonomy_tree(vocabulary_terms((int)$vocab['id']));
                if(!$terms){ob_end_clean();continue;}
                ?><ul class="taxonomy-tree"><?php foreach($terms as $term): ?><li><?= e(str_repeat('— ',min(20,$term['depth']))) ?><a href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a></li><?php endforeach; ?></ul><?php
            }elseif($block['kind']==='view'){
                $view=view_find((int)$block['view_id']);
                if(!$view||!$view['enabled']){ob_end_clean();continue;}
                $catalog??=view_catalog();$types??=content_types();
                $config=view_normalize_config(view_decode($view),$catalog,$types);
                $config['page_size']=(int)$block['item_limit'];
                [$rows,$more]=view_results($config,$catalog,[],1);
                render_view_results($config,$catalog,$rows);
                ?><p class="block-more"><a href="<?= e(url('view.php?name='.$view['machine_name'])) ?>">Открыть массив</a></p><?php
            }elseif(isset(page_main_block_types()[$block['kind']])){
                ($context['main_renderer'])($context);
            }elseif(isset(block_registry()[$block['kind']]['extension'])){
                extension_render_block($block,$context);
            }elseif(block_context_kind($block['kind'])!==null){
                render_context_block($block,in_array($block['kind'],['material_fields','material_outgoing','material_toc','material_metadata'],true)?$fieldContext:$context);
            }else{
                render_library_block($block,$context);
            }
            $html=ob_get_clean();
            if($html===false||trim($html)===''){continue;}
            // The classification renderer owns its heading; do not repeat it in the wrapper.
            if($block['kind']==='material_terms'){$block['show_title']=false;}
            ob_start();
            require theme_template('block');
            $blockHtml=(string)ob_get_clean();
            $regions[$block['region']].=$blockHtml;
            if($standardKind){$standardRendered[$block['kind']]=true;}
            if($regionParts!==null){$regionParts[$block['region']][]=['kind'=>$block['kind'],'html'=>$blockHtml,'weight'=>(int)$block['weight'],'field_element'=>$block['field_element']??null];}
            if($renderedKinds!==null){$renderedKinds[$block['kind']]=($renderedKinds[$block['kind']]??0)+1;}
        }catch(Throwable $error){
            while(ob_get_level()>$level){ob_end_clean();}
            error_log('CMS block '.(int)$block['id'].': '.get_class($error));
        }
    }
    return $regions;
}

function render_library_block(array $block,array $context): void
{
    switch($block['kind']){
        case 'site_title':
            $state=theme_public_state();echo '<a class="block-site-title" href="'.e(url()).'">'.e($state['site_name']).'</a>';break;
        case 'site_logo':
            $state=theme_public_state();if($state['logo']!==''){echo '<a href="'.e(url()).'"><img class="site-logo" src="'.e(url('logo.php')).'" alt="'.e($state['site_name']).'"></a>';}break;
        case 'search':
            ?><form method="get" action="<?= e(base_path().'search.php') ?>" role="search" class="library-search"><input name="q" type="search" required maxlength="200" aria-label="Поиск по сайту" placeholder="Поиск по сайту…"><button type="submit" aria-label="Найти"><svg class="library-search-icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg><span class="library-search-label">Найти</span></button></form><?php break;
        case 'alphabet':
            $type=(int)($context['catalog_type_id']??0);$letter=$context['catalog_letter']??'';
            ?><nav class="library-alphabet" aria-label="Алфавитный указатель"><a href="<?= e(page_catalog_url('',$type)) ?>"<?= $letter===''?' aria-current="page"':'' ?>>Все</a><?php foreach(page_catalog_letters() as $l): ?><a href="<?= e(page_catalog_url($l,$type)) ?>"<?= $letter===$l?' aria-current="page"':'' ?>><?= e($l==='latin'?'A–Z':($l==='other'?'#':$l)) ?></a><?php endforeach; ?></nav><?php break;
        case 'login':
            echo '<a href="'.e(url('admin/')).'">Вход / управление</a>';break;
        case 'taxonomy_map':
            render_taxonomy_map_block();break;
        case 'site_map':
            echo '<a href="'.e(url('taxonomy.php')).'">Каталог словарей</a>';break;
        case 'views_link':
            echo '<a href="'.e(url('views.php')).'">Массивы данных</a>';break;
        case 'site_footer':
            if(trim($block['body'])!==''){echo '<div class="block-html rich-content">'.rich_clean(str_replace('{{year}}',date('Y'),$block['body']),true).'</div>';break;}
            $state=theme_public_state();echo '<span>&copy; '.e(date('Y')).' '.e($state['site_name']).'</span>';break;
        case 'menu_map':
        case 'menu':
            $menu=menu_find(material_id($block['body']));if(!$menu||!$menu['enabled']){break;}
            $mode=$block['kind']==='menu_map'?'tree':menu_mode_resolve(site_settings(),(int)$menu['id'],$block['region']??'',(int)$block['id']);
            render_site_menu($menu,$mode);break;
    }
}

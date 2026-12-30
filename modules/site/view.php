<?php
declare(strict_types=1);

function menu_public_branch(array $index,int $parent,string $mode,array $seen=[]): string
{
    $html='';
    foreach($index[$parent]??[] as $item){
        $id=(int)$item['id'];if(!$item['enabled']||isset($seen[$id])||count($seen)>30){continue;}
        $heading=$item['target_kind']==='heading';
        $path=$heading?null:site_target_path($item['target_kind'],(int)$item['target_id'],$item['external_url']);
        // Unavailable targets cannot leave an empty link; preserve the existing rule for their branches.
        if(!$heading&&$path===null){continue;}
        $children=menu_public_branch($index,$id,$mode,$seen+[$id=>true]);
        $label=e($item['label']);
        if($heading){
            $link='<span class="site-menu-heading">'.$label.'</span>';
        }else{
            $href=$item['target_kind']==='external'?$path:url(public_path($path));
            $link='<a href="'.e($href).'"'.($item['target_kind']==='external'?' rel="noopener noreferrer"':'').'>'.$label.'</a>';
        }
        $toggle='';
        if($children!==''&&$mode!=='tree'){
            // Render precisely the closed state from the server; no flash or
            // label movement while the deferred script initializes.
            $toggle='<button type="button" class="site-menu-toggle'.($heading?' site-menu-group-toggle':'').'" aria-expanded="false" aria-label="'.e('Раскрыть или свернуть '.$item['label']).'">'.($heading?$link:'').'<span aria-hidden="true">▾</span></button>';
            if($heading){$link='';}
        }
        $html.='<li'.($children!==''?' class="site-menu-branch"':'').'><div class="site-menu-entry">'.$link.$toggle.'</div>'.$children.'</li>';
    }
    return $html!==''?'<ul class="site-menu-list"'.($parent!==0&&$mode!=='tree'?' hidden':'').'>'.$html.'</ul>':'';
}
function render_menu_items(array $items,int $parent=0,array $seen=[]): void
{
    echo menu_public_branch(menu_child_index($items),$parent,'tree',$seen);
}
function menu_public_markup(array $index,string $mode,string $label): string
{
    $html=menu_public_branch($index,0,$mode);
    if($html===''){return '';}
    // The fallback is parsed as markup only when JavaScript is disabled.
    // It retains all links without expanding the interactive menu at first paint.
    if($mode!=='tree'){$html.='<noscript><div class="site-menu-fallback site-menu-tree">'.menu_public_branch($index,0,'tree').'</div></noscript>';}
    return '<nav class="site-menu site-menu-'.e($mode).'" data-site-menu aria-label="'.e($label).'">'.$html.'</nav>';
}
function render_site_menu(array $menu,string $mode): void
{
    echo menu_public_markup(menu_child_index(menu_items((int)$menu['id'])),$mode,$menu['label']);
}
function prepare_site_menus(array $regions): array
{
    try{
        if(!materials_ready()){return $regions;}
        $settings=site_settings();
        foreach(menu_list() as $menu){
            if(!$menu['enabled']||!isset($regions[$menu['region']])){continue;}
            $level=ob_get_level();ob_start();
            try{render_site_menu($menu,menu_mode_resolve($settings,(int)$menu['id'],$menu['region']));$html=(string)ob_get_clean();}
            catch(Throwable $e){while(ob_get_level()>$level){ob_end_clean();}throw $e;}
            if($html===''){continue;}
            $title=$menu['show_title']?'<h2 class="block-title">'.e($menu['label']).'</h2>':'';
            $regions[$menu['region']].='<section class="site-block menu-block">'.$title.$html.'</section>';
        }
    }catch(Throwable $e){error_log('CMS menus: '.get_class($e));}
    return $regions;
}

function render_target_select(array $options,int $selected,string $kind): void
{
    ?><label>Страница<select name="target_id" data-target-select data-options="<?= e(json_encode($options,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) ?>"><option value="0">— Выберите —</option><?php foreach($options[$kind]??[] as $row): ?><option value="<?= e($row['id']) ?>" <?= (int)$row['id']===$selected?'selected':'' ?>><?= e($row['label'].' (№'.$row['id'].')') ?></option><?php endforeach; ?></select></label><?php
}


// One compact index renderer for lists of published materials, terms and vocabularies.
// Callers control selection, ordering and pagination; the renderer never queries data.
function render_index_list(array $rows,string $kind='material',bool $showType=true): void
{
    if(!in_array($kind,['material','term','vocabulary'],true)){throw new InvalidArgumentException('Неизвестный вид списка.');}
    require theme_template('index-list');
}

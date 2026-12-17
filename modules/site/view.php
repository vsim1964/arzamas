<?php
declare(strict_types=1);

function render_menu_items(array $items,int $parent=0,array $seen=[]): void
{
    $html='';
    foreach($items as $item){
        $id=(int)$item['id'];
        if((int)($item['parent_id']??0)!==$parent||!$item['enabled']||isset($seen[$id])||count($seen)>30){continue;}
        $path=site_target_path($item['target_kind'],(int)$item['target_id'],$item['external_url']);
        if($path===null){continue;}
        $href=$item['target_kind']==='external'?$path:url(public_path($path));
        ob_start();render_menu_items($items,$id,$seen+[$id=>true]);$children=(string)ob_get_clean();
        $html.='<li><a href="'.e($href).'"'.($item['target_kind']==='external'?' rel="noopener noreferrer"':'').'>'.e($item['label']).'</a>'.$children.'</li>';
    }
    if($html!==''){echo '<ul class="site-menu-list">'.$html.'</ul>';}
}
function prepare_site_menus(array $regions): array
{
    try{
        if(!materials_ready()){return $regions;}
        foreach(menu_list() as $menu){
            if(!$menu['enabled']||!isset($regions[$menu['region']])){continue;}
            $level=ob_get_level();ob_start();
            try{render_menu_items(menu_items((int)$menu['id']));$html=(string)ob_get_clean();}
            catch(Throwable $e){while(ob_get_level()>$level){ob_end_clean();}throw $e;}
            if($html===''){continue;}
            $title=$menu['show_title']?'<h2 class="block-title">'.e($menu['label']).'</h2>':'';
            $regions[$menu['region']].='<section class="site-block menu-block">'.$title.'<nav class="site-menu" aria-label="'.e($menu['label']).'">'.$html.'</nav></section>';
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

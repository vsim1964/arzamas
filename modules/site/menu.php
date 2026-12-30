<?php
declare(strict_types=1);

const MENU_MAX_DEPTH=10;
function menu_modes(): array{return ['auto'=>'Автоматически по региону','dropdown'=>'Горизонтальное выпадающее','vertical'=>'Вертикальное раскрывающееся','tree'=>'Полностью раскрытое дерево'];}
function menu_mode(array $settings,int $id): string
{
    $mode=$settings['menu_mode_'.$id]??'auto';return isset(menu_modes()[$mode])?$mode:'auto';
}
function menu_mode_resolve(array $settings,int $id,string $region,int $blockId=0): string
{
    $mode=$blockId?($settings['menu_block_mode_'.$blockId]??'inherit'):'inherit';
    if(!isset(menu_modes()[$mode])){$mode=menu_mode($settings,$id);}
    if($mode==='auto'){return in_array($region,['header','navigation'],true)?'dropdown':(in_array($region,['left','right','material_sidebar'],true)?'vertical':'tree');}
    return $mode;
}
function menu_mode_save(PDO $pdo,string $key,string $mode,bool $block=false): void
{
    if(!preg_match('/\Amenu_(?:block_)?mode_[1-9][0-9]*\z/D',$key)||(!isset(menu_modes()[$mode])&&!($block&&$mode==='inherit'))){throw new InvalidArgumentException('Выберите способ вывода меню.');}
    if($mode===($block?'inherit':'auto')){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute([$key]);}
    else{theme_setting_set($pdo,$key,$mode);}
}
function menu_item_kinds(): array{return ['heading'=>'Заголовок группы (без ссылки)']+site_target_kinds();}
function menu_child_index(array $rows): array
{
    $children=[];
    usort($rows,static fn($a,$b)=>[(int)$a['weight'],(int)$a['id']]<=>[(int)$b['weight'],(int)$b['id']]);
    foreach($rows as $r){$children[(int)($r['parent_id']??0)][]=$r;}
    return $children;
}
function menu_depth(array $rows,int $id): int
{
    $parents=[];foreach($rows as $r){$parents[(int)$r['id']]=(int)($r['parent_id']??0);}
    $seen=[];$depth=0;
    while($id){if(isset($seen[$id])||!array_key_exists($id,$parents)){throw new InvalidArgumentException('Повреждена структура меню.');}$seen[$id]=true;$depth++;$id=$parents[$id];}
    return $depth;
}
function menu_flatten(array $rows): array
{
    $children=menu_child_index($rows);$out=[];$seen=[];
    $walk=static function(int $parent,int $level)use(&$walk,&$out,&$seen,$children):void{
        foreach($children[$parent]??[] as $r){$id=(int)$r['id'];if(isset($seen[$id])||$level>100){continue;}$seen[$id]=true;$out[]=$r+['depth'=>$level];$walk($id,$level+1);}
    };
    $walk(0,1);return $out;
}
function menu_validate_reparent(array $rows,int $id,int $parent): void
{
    if(!menu_valid_parent($rows,$id,$parent)){throw new InvalidArgumentException('Нельзя создать цикл или выбрать родителя из другого меню.');}
    $byId=array_column($rows,null,'id');
    if($id&&isset($byId[$id])&&(int)($byId[$id]['parent_id']??0)===$parent){return;} // existing deep trees remain editable
    $depth=$parent?menu_depth($rows,$parent):0;$height=1;
    if($id&&isset($byId[$id])){
        $children=menu_child_index($rows);
        $walk=static function(int $node,int $level)use(&$walk,&$height,$children):void{
            if($level>MENU_MAX_DEPTH){throw new InvalidArgumentException('Ветка слишком глубокая.');}
            $height=max($height,$level);foreach($children[$node]??[] as $r){$walk((int)$r['id'],$level+1);}
        };$walk($id,1);
    }
    if($depth+$height>MENU_MAX_DEPTH){throw new InvalidArgumentException('Допускается до '.MENU_MAX_DEPTH.' уровней меню.');}
}
function menu_revision(array $rows): string
{
    usort($rows,static fn($a,$b)=>(int)$a['id']<=>(int)$b['id']);
    return hash('sha256',json_encode($rows,JSON_THROW_ON_ERROR));
}
// Return only rows whose parent or sibling order changes; descendants keep their IDs and parent links.
function menu_move_plan(array $rows,int $source,int $target,string $position): array
{
    $byId=array_column($rows,null,'id');
    if(!isset($byId[$source])||!in_array($position,['before','after','inside','root'],true)||($position!=='root'&&(!isset($byId[$target])||$target===$source))){throw new InvalidArgumentException('Некорректное перемещение.');}
    $old=(int)($byId[$source]['parent_id']??0);
    $parent=match($position){'root'=>0,'inside'=>$target,default=>(int)($byId[$target]['parent_id']??0)};
    menu_validate_reparent($rows,$source,$parent);
    $index=menu_child_index($rows);
    $siblings=static fn(int $pid)=>array_values(array_filter(array_map('intval',array_column($index[$pid]??[],'id')),static fn($x)=>$x!==$source));
    $dest=$siblings($parent);
    if(in_array($position,['before','after'],true)){
        $pos=array_search($target,$dest,true);if($pos===false){throw new InvalidArgumentException('Пункт назначения изменился.');}
        array_splice($dest,$pos+($position==='after'?1:0),0,[$source]);
    }else{$dest[]=$source;}
    $groups=[$parent=>$dest];if($old!==$parent){$groups[$old]=$siblings($old);}
    $out=[];
    foreach($groups as $pid=>$ids){
        if(count($ids)>20001){throw new InvalidArgumentException('Слишком много пунктов на одном уровне.');}
        $step=min(10,max(1,intdiv(20000,max(1,count($ids)-1))));
        $start=count($ids)*$step<=10000?$step:-10000;
        foreach($ids as $i=>$id){$weight=$start+$i*$step;if($weight>10000){throw new InvalidArgumentException('Слишком много пунктов.');}$out[$id]=['parent_id'=>$pid?:null,'weight'=>$weight];}
    }
    return $out;
}
function menu_render_admin_tree(array $index,int $menuId,string $bulkForm,int $parent=0,array $seen=[],bool $ancestorEnabled=true): void
{
    if(empty($index[$parent])){return;}
    echo '<ul class="menu-admin-list" data-tree-parent="'.$parent.'">';
    foreach($index[$parent] as $r){
        $id=(int)$r['id'];if(isset($seen[$id])||count($seen)>100){continue;}$has=!empty($index[$id]);$enabled=$ancestorEnabled&&(bool)$r['enabled'];
        $base='admin/menu-items.php?menu='.$menuId;
        echo '<li data-menu-node="'.$id.'"><div class="menu-admin-row" data-menu-row="'.$id.'">';
        echo '<span class="menu-drag-handle" draggable="true" data-menu-drag="'.$id.'" title="Перетащить ветку" aria-hidden="true">⠿</span>';
        echo '<input type="checkbox" aria-label="'.e('Выбрать '.$r['label']).'" data-bulk-row="'.e($bulkForm).'" value="'.$id.'">';
        if($has){echo '<button type="button" class="menu-tree-toggle" data-menu-collapse aria-expanded="true" aria-label="'.e('Свернуть или раскрыть '.$r['label']).'">−</button>';}
        else{echo '<span class="menu-tree-spacer"></span>';}
        echo '<a class="menu-admin-name" href="'.e(url($base.'&item='.$id)).'">'.e($r['label']).'</a>';
        if($r['target_kind']==='heading'){echo '<small>Группа</small>';}
        if(!$enabled){echo '<small>'.($r['enabled']?'Скрыт родителем':'Отключён').'</small>';}
        echo '<a href="'.e(url($base.'&parent='.$id.'#menu-item-form')).'">Добавить дочерний</a> <a href="'.e(url($base.'&item='.$id.'#menu-item-form')).'">Настроить</a></div>';
        if($has){menu_render_admin_tree($index,$menuId,$bulkForm,$id,$seen+[$id=>true],$enabled);}
        echo '</li>';
    }
    echo '</ul>';
}

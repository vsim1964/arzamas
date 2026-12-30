<?php
declare(strict_types=1);
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/site/pages.php';
require __DIR__.'/../modules/site/model.php';
require __DIR__.'/../modules/site/menu.php';
require __DIR__.'/../modules/site/view.php';
require __DIR__.'/../modules/blocks/regions.php';
require __DIR__.'/../modules/blocks/model.php';
require __DIR__.'/../modules/blocks/layout.php';
function check(bool $yes,string $msg):void{if(!$yes){throw new RuntimeException($msg);}echo "OK: $msg\n";}
function rejected(callable $f):bool{try{$f();return false;}catch(InvalidArgumentException $e){return true;}}
function row(int $id,?int $parent,int $weight=10,string $kind='heading',string $label='',int $enabled=1,string $external=''):array{return ['id'=>$id,'parent_id'=>$parent,'weight'=>$weight,'target_kind'=>$kind,'label'=>$label?:("Item ".$id),'target_id'=>0,'external_url'=>$external,'enabled'=>$enabled];}
$rows=[row(1,null,20,'heading','<Group>'),row(2,1),row(3,2,10,'external','Link',1,'https://example.org/?a=1&b=2'),row(4,null,10),row(5,4,10,'heading','Disabled',0),row(6,5,10,'heading','Invisible'),row(7,4,20,'external','Unsafe',1,'javascript:alert(1)')];
check(array_column(menu_flatten($rows),'id')===[4,5,6,7,1,2,3],'tree ordering and depth');
check(menu_depth($rows,3)===3,'three levels');
check(menu_mode_resolve([],1,'navigation')==='dropdown'&&menu_mode_resolve([],1,'right')==='vertical'&&menu_mode_resolve([],1,'content')==='tree','auto modes by region');
check(menu_mode_resolve(['menu_mode_1'=>'vertical','menu_block_mode_9'=>'tree'],1,'header',9)==='tree','block override');
check(menu_mode_resolve(['menu_mode_1'=>'vertical'],1,'header')==='vertical','menu override');
check(menu_move_plan($rows,1,4,'inside')[1]['parent_id']===4,'move entire branch inside');
check(menu_move_plan($rows,1,4,'before')[1]['weight']<menu_move_plan($rows,1,4,'before')[4]['weight'],'move before');
check(menu_move_plan($rows,2,0,'root')[2]['parent_id']===null,'move to root');
check(rejected(fn()=>menu_move_plan($rows,1,3,'inside')),'cycle rejected');
check(rejected(fn()=>menu_move_plan($rows,1,999,'after')),'unknown target rejected');
$deep=[];for($i=1;$i<=10;$i++){$deep[]=row($i,$i===1?null:$i-1);}
check(rejected(fn()=>menu_validate_reparent($deep,0,10)),'eleventh level rejected');
$deep[]=row(11,null);$deep[]=row(12,11);
check(rejected(fn()=>menu_move_plan($deep,11,9,'inside')),'depth of entire branch validated');
check(menu_revision($rows)===menu_revision(array_reverse($rows)),'revision independent of row order');
$html=menu_public_branch(menu_child_index($rows),0,'dropdown');
check(str_contains($html,'&lt;Group&gt;')&&str_contains($html,'a=1&amp;b=2'),'escaping');
check(!str_contains($html,'Invisible')&&!str_contains($html,'Unsafe'),'disabled subtree and unsafe URL omitted');
check(substr_count($html,'site-menu-toggle')===2,'nested toggles');
check(substr_count($html,'aria-expanded="false"')===2&&substr_count($html,'class="site-menu-list" hidden')===2,'all branches initially closed in server HTML');
check(str_contains($html,'site-menu-group-toggle" aria-expanded="false"')&&str_contains($html,'site-menu-heading">&lt;Group&gt;</span>'),'heading already inside toggle');
$tree=menu_public_branch(menu_child_index($rows),0,'tree');
check(!str_contains($tree,' hidden')&&!str_contains($tree,'aria-expanded'),'map has no hidden nested lists');
$markup=menu_public_markup(menu_child_index($rows),'dropdown','Main');
check(str_contains($markup,'<noscript><div class="site-menu-fallback site-menu-tree">')&&str_contains($markup,$tree),'no-script full tree fallback');

check(!str_contains(menu_public_branch(menu_child_index($rows),0,'tree'),'site-menu-toggle'),'map fully expanded');
check(isset(menu_item_kinds()['heading'])&&!isset(site_target_kinds()['heading']),'heading only in menus');
check(isset(block_kinds()['menu_map']),'map library block');
$lib=[['id'=>1,'kind'=>'search','enabled'=>1],['id'=>2,'kind'=>'site_title','enabled'=>1],['id'=>3,'kind'=>'page_home_main','enabled'=>1]];
foreach(['site_logo','login','site_map','views_link','site_footer'] as $kind){$lib[]=['id'=>count($lib)+1,'kind'=>$kind,'enabled'=>1];}
$preset=layout_preset('home',$lib);
check(in_array('header',array_column(array_filter($preset['items'],fn($i)=>$i['block_id']===1),'region'),true),'default search header');

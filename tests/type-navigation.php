<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['core/admin-navigation.php','modules/users/model.php','core/http.php','modules/materials/model.php','modules/site/pages.php','modules/blocks/regions.php','modules/blocks/model.php','modules/blocks/layout.php','modules/users/permissions.php','modules/types/view.php'] as $file){require __DIR__.'/../'.$file;}
function verify_type_navigation(bool $ok,string $name):void{if(!$ok){fwrite(STDERR,"FAIL: $name\n");exit(1);}echo "OK: $name\n";}
$admin=['role'=>'administrator'];$editor=['role'=>'editor','grants'=>['global'=>['manage_types']]];$manager=['role'=>'editor','grants'=>['global'=>['manage_blocks']]];
$links=type_navigation_links(7,$admin);
verify_type_navigation(array_keys($links)===['fields','presentation','blocks','layout','taxonomy','settings'],'action order');
verify_type_navigation($links['layout'][1]==='admin/layout.php?scope=material&level=type&id=7','direct type layout');
verify_type_navigation($links['presentation'][1]==='admin/type-presentation.php?id=7'&&$links['blocks']===['Библиотека блоков','admin/block-library.php?type=7'],'context routes');
verify_type_navigation(array_keys(type_navigation_links(7,$editor))===['fields','presentation','taxonomy','settings'],'types permission only');
verify_type_navigation(array_keys(type_navigation_links(7,$manager))===['blocks'],'blocks permission only');
verify_type_navigation(type_navigation_links(7,null)===[],'anonymous no links');
$fields=[13=>['id'=>13]];
verify_type_navigation(type_block_compatible(['kind'=>'material_field','body'=>'13'],$fields),'own field');
verify_type_navigation(!type_block_compatible(['kind'=>'material_field','body'=>'14'],$fields),'other type field');
verify_type_navigation(!type_block_compatible(['kind'=>'term_title'],$fields),'wrong context');
verify_type_navigation(type_block_compatible(['kind'=>'text'],$fields),'shared block');
$inventory=[['id'=>1,'kind'=>'text'],['id'=>2,'kind'=>'term_title'],['id'=>3,'kind'=>'term_title']];
verify_type_navigation(array_column(type_block_library_rows($inventory,$fields,[3=>['used']]),'id')===[1,3],'library keeps compatible and already used blocks');
$p=['id'=>1,'kind'=>'text','page_scope'=>'material','page_key'=>'','material_type_id'=>7];
verify_type_navigation(type_block_placement_matches($p,7)&&!type_block_placement_matches($p,8),'type placement');
verify_type_navigation(!type_block_placement_matches(array_replace($p,['page_key'=>'20']),7),'individual page excluded');
verify_type_navigation(type_block_placement_matches(array_replace($p,['page_scope'=>'all','material_type_id'=>null]),7),'shared placement');
$lib=[['id'=>1,'kind'=>'text','label'=>'test','enabled'=>1]];
$layout=layout_normalize('material','native',[['block_id'=>'1','region'=>'right','weight'=>'10','enabled'=>'1']],$lib);
$settings=[layout_key('material','draft','type',7)=>json_encode($layout),layout_key('material','active')=>json_encode($layout)];
$use=type_block_usage(7,$settings,$lib,[$p]);
verify_type_navigation($use[1]===['Общая компоновка материалов (если нет собственной)','Встроенная компоновка: этот тип'],'archive excluded, common layout and placement');
verify_type_navigation(type_block_usage(8,$settings,$lib,[$p])[1]===['Общая компоновка материалов (если нет собственной)'],'other type not included');

$groups=admin_navigation_groups($admin);
verify_type_navigation(array_keys($groups)===['Управление материалами','Таксономия','Сайт и оформление','Система','Учётная запись'],'grouped admin menu');
verify_type_navigation(array_column($groups['Управление материалами'],0)===['Материалы','Создать материал','Типы материалов','Поля','Массивы данных (Arrays)','Блоки','Компоновки страниц'],'material menu order');
verify_type_navigation(end($groups['Управление материалами'])[1]==='admin/page-presentations.php','dedicated layout overview');
$restricted=admin_navigation_groups(['role'=>'member','grants'=>['global'=>['manage_taxonomy']]]);
verify_type_navigation(array_keys($restricted)===['Таксономия','Учётная запись'],'no empty or restricted groups');
$authorGroups=admin_navigation_groups(['role'=>'member','grants'=>['types'=>[7=>['create','edit_own']]]]);
verify_type_navigation(array_column($authorGroups['Управление материалами'],0)===['Материалы','Создать материал'],'type-specific author grants');
verify_type_navigation(array_column(admin_navigation_groups($editor)['Управление материалами'],0)===['Типы материалов','Поля'],'types-only menu');
verify_type_navigation(admin_navigation_groups(null)===[],'no management groups for anonymous user');

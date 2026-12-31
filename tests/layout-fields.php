<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
const CMS_ROOT=__DIR__.'/..';
require CMS_ROOT.'/core/http.php';
require CMS_ROOT.'/modules/materials/model.php';
require CMS_ROOT.'/modules/types/model.php';
require CMS_ROOT.'/modules/types/field-registry.php';
require CMS_ROOT.'/modules/types/view.php';
require CMS_ROOT.'/modules/site/pages.php';
require CMS_ROOT.'/modules/blocks/regions.php';
require CMS_ROOT.'/modules/blocks/model.php';
require CMS_ROOT.'/modules/blocks/layout.php';
require CMS_ROOT.'/modules/blocks/context.php';
require CMS_ROOT.'/modules/blocks/view.php';
function check(bool $ok,string $name): void{
    if(!$ok){throw new RuntimeException('FAIL: '.$name);}
    echo "PASS: $name\n";
}
$shared=str_repeat('a',32);
$settings=['field_shared_10'=>$shared,'field_shared_11'=>$shared,'field_disabled_13'=>'1'];
$fields=[
    ['id'=>10,'type_id'=>1,'label'=>'Автор материала','type_label'=>'Понятие','public_flag'=>1],
    ['id'=>11,'type_id'=>2,'label'=>'Автор материала','type_label'=>'Персоналия','public_flag'=>1],
    ['id'=>12,'type_id'=>1,'label'=>'Литература','type_label'=>'Понятие','public_flag'=>1],
    ['id'=>13,'type_id'=>1,'label'=>'Отключено','type_label'=>'Понятие','public_flag'=>1],
    ['id'=>14,'type_id'=>1,'label'=>'Скрыто','type_label'=>'Понятие','public_flag'=>0],
    ['id'=>15,'type_id'=>2,'label'=>'Дата рождения','type_label'=>'Персоналия','public_flag'=>1],
];
$choices=layout_field_choices(standard_field_registry(),$fields,$settings,1);
check(isset($choices['standard']['s_title'],$choices['standard']['s_body'],$choices['standard']['s_author_id'],$choices['standard']['s_type_label']),'standard choices');
check(array_keys($choices['common'])===['c_'.$shared]&&$choices['common']['c_'.$shared]['body']===$shared,'common field identity');
check(array_keys($choices['typed'])===['f_12'],'only public attached fields of current type');
$all=layout_field_choices(standard_field_registry(),$fields,$settings);
check(count($all['common'])===1&&array_keys($all['typed'])===['f_12','f_15'],'global choice deduplicates common identity');
check($all['typed']['f_15']['label']==='Дата рождения'&&str_contains($all['typed']['f_15']['display_label'],'Персоналия'),'type suffix is for selector, not the block title');
$choice=$choices['common']['c_'.$shared];
$library=[['id'=>9,'kind'=>'material_common_field','label'=>'Existing','body'=>$shared,'enabled'=>1]];
check(layout_field_library_block($choice,$library)===9,'reuse existing definition without database write');
check(layout_field_already_placed([['block_id'=>'9']],$library,$choice),'existing placement detected');
check(!layout_field_already_placed([['block_id'=>'9','remove'=>'1']],$library,$choice),'removed placement can be added again');
if(!in_array('sqlite',PDO::getAvailableDrivers(),true)){throw new RuntimeException('SQLite required');}
$pdo=new PDO('sqlite::memory:',null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE cms_blocks(id INTEGER PRIMARY KEY AUTOINCREMENT,label TEXT,kind TEXT,body TEXT,view_id INTEGER,vocabulary_id INTEGER,region TEXT,weight INTEGER,enabled INTEGER,show_title INTEGER,page_scope TEXT,page_key TEXT,material_type_id INTEGER,item_limit INTEGER);CREATE TABLE cms_block_placements(id INTEGER PRIMARY KEY,block_id INTEGER);');
function database(): PDO{return $GLOBALS['pdo'];}
function site_settings(): array{return $GLOBALS['settings'];}
function installed(): bool{return true;}
function materials_ready(): bool{return true;}
function theme_template(string $slot): string{return CMS_ROOT.'/themes/base/templates/'.$slot.'.php';}
function theme_render_option(string $name,bool $default=false): bool{return $default;}
function render_article_body(array $row): void{echo '<p>'.e($row['body']).'</p>';}
function material_sidebar_image(int $id): ?string{return null;}
function render_material_terms(array $terms): void{}
function render_reverse_references(array $rows,int $id,int $page): void{}
$id=layout_field_library_block($choice,[]);
check($id>0&&$pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn()===1&&$pdo->query('SELECT COUNT(*) FROM cms_block_placements')->fetchColumn()===0,'automatic creation is unplaced');
check(layout_field_library_block($choice,block_library_list())===$id&&$pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn()===1,'reuse automatic renderer');
$raw=[['block_id'=>(string)$id,'region'=>'right','weight'=>'10','enabled'=>'1','show_title'=>'1','options'=>['style'=>['color'=>'#123456']]]];
$layout=layout_normalize('material','native',$raw,block_library_list());
layout_validate_active('material',$layout,block_library_list());
check(layout_decode(json_encode($layout))===$layout,'placement settings round trip');
$resolved=layout_candidate_rows(['layout'=>$layout,'level'=>'type','id'=>1],block_library_list());
check($resolved['rows'][0]['options']['style']['color']==='#123456','local style survives resolution');
$source=['kind'=>'material','row'=>['id'=>7,'title'=>'TITLE','body'=>'BODY','summary'=>'SUMMARY','status'=>'published','material_date'=>'2026-12-31','image_name'=>''],'type'=>['id'=>1,'label'=>'Понятие'],'fields'=>[['id'=>10,'label'=>'Автор материала','machine_name'=>'author','field_type'=>'text','field_value'=>'AUTHOR-ONLY-ONCE','weight'=>10]],'terms'=>[],'related'=>[]];
$context=['scope'=>'material','key'=>'7','type_id'=>1,'layout_mode'=>'native','source'=>$source];
$settings['field_display_10']='sidebar';
$groups=field_display_groups($source['fields'],$settings);
check(count($groups['sidebar'])===1,'automatic sidebar preserved');
$rows=$resolved['rows'];
$rows[]=array_replace(block_definition_defaults(),placement_defaults(),['id'=>99,'kind'=>'material_field','body'=>'10','region'=>'after_content']);
$rendered=[];$parts=[];$claimed=[];
$regions=prepare_public_regions($context,$rows,$rendered,$parts,$claimed);
check(substr_count(implode('',$regions),'AUTHOR-ONLY-ONCE')===1&&$claimed===[10=>true]&&str_contains($regions['right'],'data-block-style'),'explicit common field wins and styled output is rendered once');
check(!field_exclude_placed($source['fields'],$claimed),'automatic/group exclusion uses claimed field ID');
$rows[0]['enabled']=false;$rows[1]['enabled']=false;
$regions=prepare_public_regions($context,$rows,placedFieldIds:$claimed);
check(!$claimed&&count(field_display_groups(field_exclude_placed($source['fields'],$claimed),$settings)['sidebar'])===1,'disabled placement restores automatic output');
$empty=$context;$empty['source']['fields'][0]['field_value']='';
$rows[0]['enabled']=true;
$regions=prepare_public_regions($empty,$rows,placedFieldIds:$claimed);
check(!$claimed&&$regions['right']==='','empty field does not render a card');
$other=$context;$other['source']['fields']=[];
$regions=prepare_public_regions($other,$rows,placedFieldIds:$claimed);
check(!$claimed&&$regions['right']==='','missing/nonpublic attachment is not rendered');
$summary=array_replace(block_definition_defaults(),placement_defaults(),['id'=>100,'kind'=>'material_summary','region'=>'right','show_title'=>0]);
$rendered=[];
$regions=prepare_public_regions($context,[$summary,$summary],$rendered);
check(substr_count($regions['right'],'SUMMARY')===1&&$rendered['material_summary']===1,'standard field appears once');
$standard=layout_standard_exclude_rendered(type_group_standard_options($settings,1),$rendered);
check(!$standard['summary']&&$standard['title']&&$standard['body'],'only successful explicit standard field is excluded from native rendering');
$summary['enabled']=false;$rendered=[];
prepare_public_regions($context,[$summary],$rendered);
check(layout_standard_exclude_rendered(type_group_standard_options($settings,1),$rendered)['summary'],'disabled standard placement restores native display');
$source['fields'][]=['id'=>12,'label'=>'Литература','machine_name'=>'references','field_type'=>'text','field_value'=>'OTHER-GROUP-FIELD','weight'=>20];
$context['source']=$source;$settings['field_display_12']='legacy';
$rows[0]['enabled']=true;
$group=array_replace(block_definition_defaults(),placement_defaults(),['id'=>101,'kind'=>'material_fields','region'=>'after_content','body'=>'']);
$rendered=[];$claimed=[];
$regions=prepare_public_regions($context,array_merge([$group],$rows),$rendered,placedFieldIds:$claimed);
check(substr_count(implode('',$regions),'AUTHOR-ONLY-ONCE')===1&&str_contains($regions['after_content'],'OTHER-GROUP-FIELD'),'group retains other fields and does not duplicate explicit field');
$summary['enabled']=true;$rendered=[];
$regions=prepare_public_regions($context,[$summary,$rows[0]],$rendered,placedFieldIds:$claimed);
$GLOBALS['cms_page_layout']=['layout_mode'=>'native','regions'=>$regions,'rendered_kinds'=>$rendered,'material_explicit_field_ids'=>$claimed];
$row=$source['row'];$type=$source['type'];$fields=$source['fields'];$terms=[];$related=[];$relatedPage=1;
ob_start();require CMS_ROOT.'/themes/base/templates/material.php';$native=ob_get_clean();
check(!str_contains($native,'SUMMARY')&&!str_contains($native,'AUTHOR-ONLY-ONCE')&&str_contains($native,'BODY')&&str_contains($native,'OTHER-GROUP-FIELD'),'native template yields only explicitly rendered fields');
unset($GLOBALS['cms_page_layout']);

$settings[layout_field_config_key()]=json_encode(['c_'.$shared=>['mode'=>'custom','region'=>'right','weight'=>-10,'show_title'=>false,'options'=>['style'=>['color'=>'#112233']]]]);
$settings[layout_field_config_key('type',1)]=json_encode(['c_'.$shared=>['mode'=>'custom','region'=>'left','weight'=>-20,'show_title'=>true,'options'=>['style'=>['font-weight'=>'bold']]]]);
$effective=layout_field_context_config($settings,$context);
check($effective['c_'.$shared]['region']==='left'&&$effective['c_'.$shared]['options']['style']===['color'=>'#112233','font-weight'=>'bold'],'field elements inherit from scope and override individual properties at type');
$countsBefore=$pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn();
$claimed=[];$rendered=[];
$regions=prepare_public_regions($context,array_merge([$group],$rows),$rendered,placedFieldIds:$claimed);
check(str_contains($regions['left'],'AUTHOR-ONLY-ONCE')&&substr_count(implode('',$regions),'AUTHOR-ONLY-ONCE')===1&&str_contains($regions['left'],'data-field-element="c_'.$shared.'"'),'direct field overrides old renderer and automatic group without duplicate');
check($pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn()===$countsBefore,'virtual field never creates library records');
check(str_contains($regions['after_content'],'OTHER-GROUP-FIELD'),'direct override preserves remaining group');
$settings[layout_field_config_key('page',7)]=json_encode(['c_'.$shared=>['mode'=>'hidden'],'s_summary'=>['mode'=>'custom','region'=>'right','weight'=>5,'show_title'=>false,'options'=>[]]]);
$claimed=[];$rendered=[];
$regions=prepare_public_regions($context,array_merge([$group],$rows,[$summary]),$rendered,placedFieldIds:$claimed);
check(!str_contains(implode('',$regions),'AUTHOR-ONLY-ONCE')&&isset($claimed[10]),'page hide excludes inherited and legacy renderer and group');
check(substr_count($regions['right'],'SUMMARY')===1&&isset($rendered['material_summary']),'standard direct element overrides legacy standard renderer');
$choices=layout_field_choices(standard_field_registry(),[['id'=>10,'type_id'=>1,'label'=>'Автор материала','type_label'=>'Понятие','public_flag'=>1]],$settings,1);
$raw=[];foreach($choices as $category){foreach($category as $key=>$choice){$raw[$key]=['mode'=>'inherit'];}}
check(layout_field_form_config($raw,$choices,['c_'.$shared=>$effective['c_'.$shared]])===[],'inherit removes local configuration without creating a block');
try{layout_field_form_config([], $choices,[]);check(false,'incomplete submission');}catch(InvalidArgumentException $e){check(true,'incomplete submission rejected');}
$full=$context;$full['layout_mode']='blocks';$full['layout_direct_fields']=true;$full['material_field_overrides']=[];
$rendered=[];$regions=prepare_public_regions($full,[$group],$rendered);
check(layout_render_complete('material',$rendered)&&str_contains(implode('',$regions),'TITLE')&&str_contains(implode('',$regions),'BODY'),'full direct layout supplies required title and body without library blocks');
layout_validate_active('material',['mode'=>'blocks','items'=>[],'direct_fields'=>true],[]);
check(true,'new full layout accepts direct required fields');

$settings['field_display_12']='legacy';
$regions=prepare_public_regions($full,[]);
check(str_contains($regions['after_content'],'OTHER-GROUP-FIELD'),'new full layout retains automatic group even without a group block');

// 3.5.26: availability is not placement. A sparse submission must preserve
// hidden rules and disabled/unavailable identities without displaying cards.
$key='c_'.$shared;
$parent=[$key=>$effective[$key]];
check(layout_field_placed($choices,[],[])[$key]['region']==='material_sidebar','assigned sidebar is projected in native mode');
check(layout_field_placed($choices,[],[],'blocks')[$key]['region']==='right','assigned sidebar is projected in full layout');
$legacyChoices=layout_field_editor_choices($choices,$layout,block_library_list(),$settings,[]);
check(!isset(layout_field_placed($legacyChoices,[],[])[$key]),'legacy standalone block prevents a second automatic tile');
$excluded=$settings;$excluded['field_group_hidden_10']='1';
$excludedChoices=layout_field_choices(standard_field_registry(),[['id'=>10,'type_id'=>1,'label'=>'Автор материала','type_label'=>'Понятие','public_flag'=>1]],$excluded,1);
check(!isset(layout_field_placed($excludedChoices,[],[])[$key]),'field excluded from ordinary group does not get an automatic tile');
$choices['common'][$key]['automatic']=false;
check(layout_field_placed($choices,[],[])===[],'unassigned field stays in palette');
$added=layout_field_add_placement($choices,[],[],$key,'right',$settings,'native');
check(count(layout_field_placed($choices,[],$added))===1&&$added[$key]['region']==='right','add one field creates one virtual placement');
check($added[$key]['mode']==='custom'&&$pdo->query('SELECT COUNT(*) FROM cms_blocks')->fetchColumn()===$countsBefore,'adding selected field does not create block');
$removed=layout_field_placement_form([$key=>['mode'=>'custom','remove'=>'1']],$choices,$added,[]);
check(layout_field_placed($choices,[],$removed)===[]&&layout_field_merge([],$removed)===[$key=>['mode'=>'hidden']],'remove placement suppresses public field and returns it to palette');
$removedInherited=layout_field_placement_form([$key=>['mode'=>'inherit','remove'=>'1']],$choices,[],$parent);
check(layout_field_merge($parent,$removedInherited)[$key]['mode']==='hidden','remove inherited direct placement at child does not change parent');
check(layout_field_placed($choices,$parent,[])[$key]['region']==='left','inherited placement still exists at parent');
$hidden=['s_summary'=>['mode'=>'hidden'],'f_999'=>['mode'=>'hidden']];
check(layout_field_placement_form([],$choices,$hidden,[])===$hidden,'sparse save does not erase hidden or unavailable rules');
try{layout_field_placement_form([],$choices,$added,[]);check(false,'truncated form');}catch(InvalidArgumentException $e){check(true,'missing placed item rejected');}
try{layout_field_add_placement($choices,[],$added,$key,'right',$settings,'native');check(false,'duplicate direct placement');}catch(InvalidArgumentException $e){check(true,'duplicate direct placement rejected');}
$readded=layout_field_add_placement($choices,$parent,$removedInherited,$key,'right',$settings,'native');
check(layout_field_merge($parent,$readded)[$key]['region']==='right','removed field may be placed again');
$settings[layout_field_config_key('page',7)]=json_encode($removedInherited);
$context['material_field_overrides']=layout_field_context_config($settings,$context);
$claimed=[];$regions=prepare_public_regions($context,[$group],placedFieldIds:$claimed);
check(isset($claimed[10])&&!str_contains(implode('',$regions),'AUTHOR-ONLY-ONCE'),'removal suppresses automatic and group output for that page');

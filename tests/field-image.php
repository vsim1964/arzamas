<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
foreach(['core/http.php','modules/materials/model.php','modules/materials/rich.php','modules/types/model.php','modules/types/view.php','modules/types/field-registry.php','modules/site/pages.php','modules/blocks/regions.php','modules/blocks/model.php','modules/blocks/layout.php','modules/site/page-presentations.php','modules/views/model.php','modules/views/view.php'] as $f){require_once __DIR__.'/../'.$f;}
function check344(bool $ok,string $label):void{if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
$src='data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a+1sAAAAASUVORK5CYII=';
$val=json_encode(['src'=>$src,'alt'=>'<Книга>'],JSON_THROW_ON_ERROR);
$f=['id'=>7,'field_type'=>'image','required_flag'=>1,'label'=>'Обложка','help_text'=>'','machine_name'=>'cover'];
check344(field_types()['image']==='Изображение'&&valid_field_value($f,$val),'image kind and valid raster');
check344(!valid_field_value($f,'')&&!valid_field_value($f,'https://example.org/a.png'),'required and no remote reference');
foreach(['data:image/svg+xml;base64,PHN2Zz4=',str_replace('image/png','image/jpeg',$src),'data:image/png;base64,AAAA'] as $bad){
 check344(!valid_field_value($f,json_encode(['src'=>$bad,'alt'=>''])), 'reject invalid raster');
}
check344(!valid_field_value($f,json_encode(['src'=>$src,'alt'=>str_repeat('x',256)])),'reject oversized alt');
[$values,$errors]=submitted_fields([$f],[7=>$val]);
check344(!$errors&&$values[7]===$val,'value survives material validation');
ob_start();render_public_fields([$f+['field_value'=>$val]],false);$html=ob_get_clean();
check344(str_contains($html,'<img')&&str_contains($html,'&lt;Книга&gt;'),'image renders and alt escaped');
check344(!view_sortable(['kind'=>'image','expr'=>'x'])&&!view_operators('image'),'no filtering/sorting binary data');
ob_start();render_view_cell('f_7',['kind'=>'image'],['id'=>2,'values'=>['f_7'=>'<Книга>']]);$html=ob_get_clean();
check344(str_contains($html,'slot=field&amp;field=7')&&str_contains($html,'&lt;Книга&gt;'),'array uses protected image URL');
$lib=[['id'=>1,'kind'=>'text','label'=>'test','enabled'=>1]];
$a=layout_normalize('material','native',[['block_id'=>'1','region'=>'right','weight'=>'10','enabled'=>'1']],$lib);
$ak=layout_key('material','active');$dk=layout_key('material','draft');
check344(page_presentation_status([$ak=>json_encode($a),$dk=>json_encode($a)],'material',$lib)==='Общая компоновка','unchanged draft not called unpublished');
$b=$a;$b['items'][0]['region']='left';
check344(layout_has_archive([$ak=>json_encode($a),$dk=>json_encode($b)],'material'),'changed draft status');
check344(layout_has_archive([$dk=>json_encode($b)],'material')&&page_presentation_status([$dk=>json_encode($b)],'material',$lib)==='Встроенная компоновка','draft only');
$row=['scope'=>'material','level'=>'scope','id'=>0,'stage'=>'active','placement'=>$a['items'][0]];
$pair=field_layout_usage_groups([$row,array_replace($row,['stage'=>'draft'])]);
check344(count($pair)===1&&$pair[0]['active_count']===1&&$pair[0]['draft_count']===1,'identical placement grouped');
check344(count(field_layout_usage_groups([$row,array_replace($row,['stage'=>'draft','placement'=>$b['items'][0]])]))===2,'changed placement distinct');

check344(layout_target_usage_label('home','scope',0)==='Единственная страница','home label does not repeat page kind');
check344(!layout_has_archive([$ak=>json_encode($a),$dk=>json_encode($a)],'material'),'identical old settings need no archive');
$group=['id'=>2,'kind'=>'material_fields','label'=>'Group','enabled'=>1];
check344(str_starts_with(layout_placement_explanation('home','scope',0,['enabled'=>true],$group,['home_kind'=>'default']),'Не отображается:'),'home catalog cannot show material fields');
check344(str_starts_with(layout_placement_explanation('material','scope',0,['enabled'=>true],$group,[]),'Условный вывод:'),'material group conditional, not actual visibility');
check344(str_contains(layout_placement_explanation('material','scope',0,['enabled'=>false],$group,[]),'отключён'),'disabled placement explanation');

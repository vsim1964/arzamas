<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
define('CMS_ROOT',dirname(__DIR__));
foreach(['core/http','modules/materials/model','modules/types/model','modules/types/view','modules/site/pages','modules/blocks/regions',
    'modules/blocks/model','modules/blocks/context','modules/blocks/layout','modules/types/field-registry','modules/themes/model'] as $path){
    require CMS_ROOT.'/'.$path.'.php';
}
function expect_option(bool $ok,string $msg): void {
    if(!$ok){throw new RuntimeException($msg);}
    echo "PASS: $msg\n";
}
$fields=[];
foreach([1,2,3] as $id){
    $fields[]=['id'=>$id,'weight'=>10*$id,'label'=>'Label'.$id,'field_value'=>'Value'.$id,'field_type'=>'text'];
}
$g=['mode'=>'exclude','fields'=>[1=>['checked'=>true,'label'=>true,'weight'=>null],3=>['checked'=>false,'label'=>false,'weight'=>1]]];
$options=block_options(['group'=>$g,'class'=>'definition','style'=>['width'=>'100%','font-size'=>'20px','padding'=>'10px 0']]);
expect_option(block_group_fields($fields,null)===$fields,'legacy order');
expect_option(array_column(block_group_fields($fields,$g),'id')===[3,2],'exclude and reorder');
expect_option(array_column(block_group_fields($fields,['mode'=>'include']+$g),'id')===[1],'include only');
expect_option(count(block_group_fields($fields,['mode'=>'all']+$g))===3,'all');
expect_option(block_group_fields($fields,['mode'=>'include','fields'=>[]])===[],'empty selection');
$context=['scope'=>'material','key'=>'7','source'=>['kind'=>'material','row'=>['id'=>7,'status'=>'published'],'fields'=>$fields]];
$block=['id'=>5,'kind'=>'material_fields','body'=>'','enabled'=>1,'label'=>'Group','show_title'=>false];
$raw=['block_id'=>'5','region'=>'right','weight'=>'10','enabled'=>'1'];
$d=layout_normalize('material','blocks',[['options'=>json_encode($options)]+$raw,$raw],[$block]);
$rows=layout_candidate_rows(['layout'=>layout_decode(json_encode($d)),'level'=>'type','id'=>1],[$block])['rows'];
expect_option($rows[0]['options']===$options&&!isset($rows[1]['options']),'same block, independent placements');
ob_start();render_context_block($rows[0],$context);$html=ob_get_clean();
expect_option(!str_contains($html,'Value1')&&str_contains($html,'<dt hidden>Label3')&&str_contains($html,'Value2'),'render hidden label and exclude value');
ob_start();render_context_block(['kind'=>'material_field','body'=>'1'],$context);$single=ob_get_clean();
expect_option(str_contains($single,'Value1')&&!str_contains($single,'Value2'),'individual field remains available');
$context['group_settings']=['field_group_hidden_1'=>'1','field_group_hidden_3'=>'1','type_group_standard_7'=>'["summary"]'];
$context['source']['type']=['id'=>7,'label'=>'Book'];
$context['source']['row']['summary']='Summary fixture';
$context['layout_mode']='blocks';
ob_start();render_context_block($block,$context);$common=ob_get_clean();
expect_option(!str_contains($common,'Value1')&&!str_contains($common,'Value3')&&str_contains($common,'Value2')&&str_contains($common,'Summary fixture'),'default group respects type selection');
ob_start();render_context_block(['kind'=>'material_field','body'=>'1'],$context);$single=ob_get_clean();
expect_option(str_contains($single,'Value1'),'excluded public field still available as independent block');
ob_start();render_context_block($rows[0],$context);$explicit=ob_get_clean();
expect_option(str_contains($explicit,'Value3')&&!str_contains($explicit,'Summary fixture'),'explicit group retains own composition');
$attributes=block_style_attributes($options);
expect_option(str_contains($attributes,'data-block-style=')&&!str_contains($attributes,' style='),'no inline style attribute');
expect_option(block_style_attributes([])==='','unstyled placement stays unstyled');
$second=block_style_attributes(['style'=>['background-color'=>'#d53333']]);
expect_option($second!==$attributes,'distinct styles for separate placements');
block_style_attributes($options);
ob_start();render_block_styles();$css=ob_get_clean();
expect_option(str_contains($css,'nonce="'.block_style_nonce().'"')&&substr_count($css,'width:100%')===1
    &&str_contains($css,'background-color:#d53333!important'),'nonce, deduplication and background');
$ctx=['blocks'=>[$block],'placements'=>[],'views'=>[],'layouts'=>[['stage'=>'active','items'=>$d['items']]]];
$usage=field_registry_usage(['id'=>1,'view_keys'=>[],'public_flag'=>true],$ctx);
expect_option(count($usage['layouts'])===1,'registry respects exclusions');
foreach([['style'=>['color'=>'red;display:none']],['style'=>['width'=>'url(x)']],['class'=>'a" onclick="x'],['group'=>['mode'=>'wrong']]] as $bad){
    try{block_options($bad);throw new RuntimeException('unsafe input accepted');}catch(InvalidArgumentException){}
}

$base=['class'=>'subtitle','style'=>['font-size'=>'24px','font-family'=>'Georgia','color'=>'#223344']];
$stored=['block_library_style_5'=>json_encode($base,JSON_THROW_ON_ERROR)];
expect_option(block_library_style($stored,5)===$base&&block_library_style($stored,6)===[],'independent library styling by block ID');
expect_option(block_library_style_normalize($options)===array_intersect_key($options,['class'=>true,'style'=>true]),'library styling never stores group settings');
expect_option(block_effective_options([],$base)===$base,'empty placement inherits library');
$local=['group'=>$g,'style'=>['font-size'=>'18px'],'class'=>'local'];
$merged=block_effective_options($local,$base);
expect_option($merged['group']===$g&&$merged['class']==='local'&&$merged['style']===['font-size'=>'18px','font-family'=>'Georgia','color'=>'#223344'],'override individual property, preserve others and group');
expect_option(block_effective_options($local,[])===block_options($local),'existing placements without library settings retain appearance');
expect_option(block_effective_options(['inherit_style'=>false,'group'=>$g],$base)===['group'=>$g],'explicit opt-out uses theme and preserves group');
expect_option(block_effective_options(['inherit_style'=>false,'style'=>['font-size'=>'16px']],$base)===['style'=>['font-size'=>'16px']],'opt-out accepts individual style');
$changed=$base;$changed['style']['color']='#abcdef';$changed['style']['font-size']='30px';
expect_option(block_effective_options($local,$changed)['style']['font-size']==='18px'&&block_effective_options($local,$changed)['style']['color']==='#abcdef','changing defaults updates only inherited properties');
expect_option(block_effective_options(['group'=>$g],$changed)['style']===$changed['style'],'reset restores live library and leaves group intact');
$layoutWithOptOut=layout_normalize('material','blocks',[['options'=>json_encode(['inherit_style'=>false,'group'=>$g])]+$raw],[$block]);
expect_option(layout_decode(json_encode($layoutWithOptOut))['items'][0]['options']['inherit_style']===false,'layout save/load retains opt-out');
try{block_options(['inherit_style'=>'false']);throw new RuntimeException('invalid flag accepted');}catch(InvalidArgumentException){}

$nativeForm=array_fill_keys(array_keys(block_library_style_fields()),'');
$nativeForm['font-family']='sans-serif';
expect_option(block_library_style_from_form($nativeForm)===['style'=>['font-family'=>'sans-serif']],'native library form retains requested sans-serif');
$nativeForm['font-size']='24px';$nativeForm['class']='subtitle';
expect_option(block_library_style_from_form($nativeForm)===['class'=>'subtitle','style'=>['font-family'=>'sans-serif','font-size'=>'24px']],'native library style validates multiple properties');
try{block_library_style_from_form(['font-family'=>'sans-serif']);throw new RuntimeException('incomplete form accepted');}catch(InvalidArgumentException){}
$nativeForm['font-family']='sans-serif;display:none';
try{block_library_style_from_form($nativeForm);throw new RuntimeException('unsafe native form accepted');}catch(InvalidArgumentException){}

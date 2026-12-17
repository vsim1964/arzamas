<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
const CMS_ROOT=__DIR__.'/..';
require CMS_ROOT.'/core/http.php';
require CMS_ROOT.'/modules/types/model.php';
require CMS_ROOT.'/modules/themes/model.php';
function verify_cleanup(bool $value,string $label): void{if(!$value){throw new RuntimeException($label);}}
$defaults=theme_defaults();
$policy=['revision_key'=>'_layout_version','revision'=>3,'rules'=>[
    ['except'=>[2,3],'previous'=>['font'=>'sans','font_size'=>16,'custom_css'=>'old']],
    ['only'=>[2],'previous'=>['heading_font'=>'serif']],
]];
$saved=['font'=>'sans','font_size'=>19,'custom_css'=>'old'];
$result=theme_apply_compatibility($saved,$defaults,$policy);
verify_cleanup($result['font']===$defaults['font']&&$result['font_size']===19&&$result['custom_css']==='old','old default and custom values');
$saved=['_layout_version'=>2,'font'=>'sans','heading_font'=>'serif'];
$result=theme_apply_compatibility($saved,$defaults,$policy);
verify_cleanup($result['font']==='sans'&&$result['heading_font']===$defaults['heading_font'],'intermediate revision');
$saved=['_layout_version'=>3,'font'=>'sans','heading_font'=>'serif'];
verify_cleanup(theme_apply_compatibility($saved,$defaults,$policy)===$saved,'current revision preserved');
$GLOBALS['cms_render_theme']='modern';
verify_cleanup(theme_render_option('material_catalog_link',true)===true&&!theme_render_option('field_paragraphs'),'neutral default rendering');
verify_cleanup(theme_image_slot('unknown',['key'=>'modern','logo'=>''],['unknown'=>'private'])===null,'unknown image slot not exposed');
echo "PASS: generic theme compatibility\n";

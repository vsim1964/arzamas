<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../core/extensions.php';
function test_extension(bool $ok,string $label): void{if(!$ok){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "OK: $label\n";}
$d=extension_normalize_block_types('sample',['sample_title'=>['label'=>'Заголовок','context'=>'material']]);
test_extension($d['sample_title']['extension']==='sample'&&$d['sample_title']['context']==='material','namespace and context');
foreach(['title','other_title','sample_'.str_repeat('a',25)] as $bad){
    try{extension_normalize_block_types('sample',[$bad=>['label'=>'Test']]);test_extension(false,'reject '.$bad);}catch(InvalidArgumentException $e){test_extension(true,'reject '.$bad);}
}
test_extension(extension_block_registry()===[],'without installed CMS');

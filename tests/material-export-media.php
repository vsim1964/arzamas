<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/http.php';
require __DIR__.'/../modules/materials/model.php';
require __DIR__.'/../modules/materials/rich.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/materials/exchange.php';
function check(bool $ok,string $label):void {
    if(!$ok){throw new RuntimeException('FAIL: '.$label);}echo "PASS: $label\n";
}
function reject(callable $fn,string $label):void {
    try{$fn();}catch(InvalidArgumentException $e){check(true,$label);return;}
    throw new RuntimeException('FAIL: '.$label);
}
$png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jv6kAAAAASUVORK5CYII=',true);
$uri='data:image/png;base64,'.base64_encode($png);
$html='<p>Hello <a href="material.php?id=7">local</a></p><figure><img src="'.$uri.'" alt="Alt"><figcaption>Caption</figcaption></figure>';
$none=material_exchange_html($html,'none','',3);
check(!str_contains($none,'<img')&&str_contains($none,'Caption')&&str_contains($none,'local')&&!str_contains($none,'material.php'),'text only, caption and link text preserved');
$links=material_exchange_html($html,'links','https://example.org/',3);
check(!str_contains($links,'data:image')&&str_contains($links,'https://example.org/image.php?id=3&amp;slot=inline&amp;index=1')&&str_contains($links,'https://example.org/material.php?id=7'),'portable links');
$full=material_exchange_html($html,'zip','',3);
check(str_contains($full,$uri),'inline image preserved in ZIP JSON');
check(material_exchange_raster($png,'png')['raw']===$png,'raster validated');
reject(fn()=>material_exchange_raster($png,'jpg'),'MIME mismatch rejected');
reject(fn()=>material_exchange_raster('<?php echo 1;','png'),'non-image rejected');
$json=json_encode(['format'=>'arzamas-materials','version'=>1,'materials'=>[['key'=>'example','type'=>'page','title'=>'Example','body'=>$full]]],JSON_THROW_ON_ERROR);
$tmp=tempnam(sys_get_temp_dir(),'arz-test-');
try{
    $write=function(array $extra)use($tmp,$json):void {
        $z=new ZipArchive();if($z->open($tmp,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){throw new RuntimeException('ZIP open');}
        $z->addFromString('materials.json',$json);foreach($extra as $path=>$raw){$z->addFromString($path,$raw);}$z->close();
    };
    $write(['images/example-main.png'=>$png,'images/example-sidebar.png'=>$png]);
    $batch=material_archive_read($tmp,'2026-12-22');
    check($batch['input']['example']['media']['main']['raw']===$png&&$batch['input']['example']['media']['sidebar']['raw']===$png,'ZIP restores both image slots');
    check(str_contains($batch['input']['example']['html'],$uri),'ZIP restores inline HTML');
    $write(['../evil.php'=>'<?php echo 1;']);reject(fn()=>material_archive_read($tmp,'2026-12-22'),'path traversal rejected');
    $write(['images/absent-main.png'=>$png]);reject(fn()=>material_archive_read($tmp,'2026-12-22'),'orphan image rejected');
    $write(['images/example-main.png'=>$png,'images/example-main.gif'=>$png]);reject(fn()=>material_archive_read($tmp,'2026-12-22'),'duplicate slot or invalid MIME rejected');
}finally{@unlink($tmp);}

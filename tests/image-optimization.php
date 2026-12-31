<?php
declare(strict_types=1);
require __DIR__.'/../modules/materials/optimization.php';
function expect(bool $ok,string $message):void{if(!$ok){throw new RuntimeException($message);}echo "OK: $message\n";}
$options=image_optimization_settings([]);
expect($options['target_kb']===300,'default target');
expect(image_optimization_settings(['image_target_kb'=>'-1'])['target_kb']===300,'invalid setting fallback');
if(!image_optimizer_available()){fwrite(STDERR,"GD/WebP required\n");exit(77);}
$im=imagecreatetruecolor(1200,1000);
mt_srand(8);
for($y=0;$y<1000;$y++){for($x=0;$x<1200;$x++){imagesetpixel($im,$x,$y,mt_rand(0,0xffffff));}}
$raw=image_gd_webp($im,100);unset($im);
expect(strlen($raw)>300*1024,'large WebP fixture');
$input=['raw'=>$raw,'mime'=>'image/webp','width'=>1200,'height'=>1000,'path'=>''];
$out=image_optimized_raster($input,$options);
expect($out['mime']==='image/webp'&&strlen($out['raw'])<=300*1024,'large WebP recompressed within target');
expect(max($out['width'],$out['height'])<=1200,'no enlargement');
$inline=image_optimized_raster($input,$options,true);
expect(strlen($inline['raw'])<=300*1024,'inline target');
expect(image_optimized_raster($input,array_replace($options,['enabled'=>false]))['raw']===$raw,'original byte identical');
$im=imagecreatetruecolor(40,40);imagealphablending($im,false);imagesavealpha($im,true);imagefill($im,0,0,imagecolorallocatealpha($im,10,20,30,100));
$raw=image_gd_webp($im,85);unset($im);
expect(image_webp_flags($raw)['alpha'],'transparent fixture');
$out=image_optimized_raster(['raw'=>$raw,'mime'=>'image/webp','width'=>40,'height'=>40,'path'=>''],$options);
expect($out['raw']===$raw,'alpha preserved byte identical');

// Exercise both uploaded-file and embedded-image limits with static and animated fixtures.
function png_bytes(GdImage $im):string{ob_start();imagepng($im);return ob_get_clean();}
function png_input(string $raw):array{$i=getimagesizefromstring($raw);return ['raw'=>$raw,'mime'=>'image/png','width'=>$i[0],'height'=>$i[1],'path'=>''];}
$im=imagecreatetruecolor(64,32);imagealphablending($im,false);imagesavealpha($im,true);
imagefilledrectangle($im,0,0,31,31,imagecolorallocatealpha($im,10,20,30,127));
imagefilledrectangle($im,32,0,47,31,imagecolorallocatealpha($im,20,100,30,64));
imagefilledrectangle($im,48,0,63,31,imagecolorallocatealpha($im,100,20,30,0));
$input=png_input(png_bytes($im));
foreach([false,true] as $inline){
    $out=image_optimized_raster($input,$options,$inline);
    expect($out['mime']==='image/webp'&&image_webp_flags($out['raw'])['alpha'],'RGBA PNG converted to alpha WebP');
    $dec=imagecreatefromstring($out['raw']);
    expect((imagecolorat($dec,10,16)>>24&127)===127&&abs((imagecolorat($dec,40,16)>>24&127)-64)<=1&&(imagecolorat($dec,55,16)>>24&127)===0,'transparent, semi-transparent, and opaque pixels retained');
    expect($out['width']===64&&$out['height']===32,'small PNG not enlarged');
    expect(image_optimized_raster($input,array_replace($options,['enabled'=>false]),$inline)['raw']===$input['raw'],'PNG original unchanged');
}
$palette=imagecreate(32,32);$a=imagecolorallocate($palette,5,10,20);$b=imagecolorallocate($palette,90,100,110);imagecolortransparent($palette,$a);imagefill($palette,0,0,$a);imagefilledrectangle($palette,16,0,31,31,$b);
$out=image_optimized_raster(png_input(png_bytes($palette)),$options);
$dec=imagecreatefromstring($out['raw']);
expect($out['mime']==='image/webp'&&(imagecolorat($dec,2,2)>>24&127)===127&&(imagecolorat($dec,25,2)>>24&127)===0,'palette PNG transparency retained');
$keyed=imagecreatetruecolor(32,32);$a=imagecolorallocate($keyed,5,10,20);$b=imagecolorallocate($keyed,90,100,110);
imagecolortransparent($keyed,$a);imagefill($keyed,0,0,$a);imagefilledrectangle($keyed,16,0,31,31,$b);
$out=image_optimized_raster(png_input(png_bytes($keyed)),$options);
$dec=imagecreatefromstring($out['raw']);
expect($out['mime']==='image/webp'&&(imagecolorat($dec,2,2)>>24&127)===127&&(imagecolorat($dec,25,2)>>24&127)===0,'truecolor tRNS PNG transparency retained');
$im=imagecreatetruecolor(1100,1000);mt_srand(27);
for($y=0;$y<1000;$y++){for($x=0;$x<1100;$x++){imagesetpixel($im,$x,$y,mt_rand(0,0xffffff));}}
$input=png_input(png_bytes($im));
expect(strlen($input['raw'])>300*1024,'large PNG fixture');
$out=image_optimized_raster($input,$options,true);
expect($out['mime']==='image/webp'&&strlen($out['raw'])<=300*1024,'PNG converted and reduced to target');
expect(image_optimized_raster($input,image_optimization_settings(['image_png_lossless'=>'0']))['mime']==='image/webp','old PNG setting cannot block conversion');
if(function_exists('exif_read_data')){
    $tmp=tempnam(sys_get_temp_dir(),'jpeg-');
    try{
        imagejpeg($im,$tmp,95);$raw=file_get_contents($tmp);
        $out=image_optimized_raster(['raw'=>$raw,'mime'=>'image/jpeg','width'=>1100,'height'=>1000,'path'=>$tmp],$options);
        expect($out['mime']==='image/webp'&&strlen($out['raw'])<=300*1024,'JPEG converted and reduced to target');
    }finally{unlink($tmp);}
}else{echo "SKIP: JPEG conversion requires EXIF extension\n";}
foreach (['animated.gif'=>'image/gif','animated.webp'=>'image/webp','animated.png'=>'image/png'] as $file=>$mime){
    $raw=file_get_contents(__DIR__.'/fixtures/image-optimization/'.$file);$info=getimagesizefromstring($raw);
    if($mime==='image/webp'){expect(image_webp_flags($raw)['animated'],'animated WebP fixture');}
    if($mime==='image/png'){expect(image_png_optimize($raw,false)['animated'],'APNG fixture');}
    foreach([true,false] as $inline){
        $out=image_optimized_raster(['raw'=>$raw,'mime'=>$mime,'width'=>$info[0],'height'=>$info[1],'path'=>''],$options,$inline);
        expect($out['mime']===$mime&&$out['raw']===$raw,'animation unchanged: '.$mime);
    }
}
echo "All optimizer checks passed.\n";

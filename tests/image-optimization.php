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
echo "All optimizer checks passed.\n";

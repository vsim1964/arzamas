<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/storage.php';
require __DIR__.'/../modules/types/model.php';
require __DIR__.'/../modules/themes/model.php';
require __DIR__.'/../modules/themes/package.php';
function tp_check(bool $ok,string $label): void{if(!$ok){throw new RuntimeException($label);}echo "PASS: $label\n";}
function tp_refuse(callable $f,string $label): void{
    try{$f();}catch(InvalidArgumentException|JsonException|RuntimeException $e){echo "PASS: $label\n";return;}
    throw new RuntimeException('Unexpected success: '.$label);
}
function tp_zip(string $path,array $files): void{
    $z=new ZipArchive();tp_check($z->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'create ZIP');
    foreach($files as $name=>$bytes){if(str_ends_with($name,'/')){$z->addEmptyDir(rtrim($name,'/'));}else{$z->addFromString($name,$bytes);}}
    $z->close();
}
$root=sys_get_temp_dir().'/arz-theme-test-'.bin2hex(random_bytes(8));
mkdir($root.'/site/themes',0755,true);mkdir($root.'/site/config');mkdir($root.'/themes');
copy(__DIR__.'/../site/themes/.htaccess',$root.'/site/themes/.htaccess');
file_put_contents($root.'/site/config/.htaccess','Require all denied');
$zip=$root.'/theme.zip';
$files=['theme.json'=>'{"label":"Test theme","defaults":{"radius":4}}','style.css'=>'.panel {}','templates/material.php'=>'<?php echo "fixture";','map-order.json'=>'[]'];
$prefix='site/themes/test_theme/';
$payload=[];foreach($files as $name=>$bytes){$payload[$prefix.$name]=$bytes;}
try{
    tp_zip($zip,['site/'=>'','site/themes/'=>'',$prefix=>'']+$payload);
    $package=theme_package_read($zip,hash_file('sha256',$zip));
    tp_check($package['key']==='test_theme'&&$package['files']===$files,'original rooted theme archive accepted');
    tp_refuse(fn()=>theme_package_read($zip,str_repeat('0',64)),'wrong SHA refused');
    theme_package_install($package,$root,'modern');
    $target=$root.'/site/themes/test_theme';
    tp_check(file_get_contents($target.'/templates/material.php')===$files['templates/material.php'],'nested template installed without execution');
    tp_refuse(fn()=>theme_package_install($package,$root,'modern'),'no accidental overwrite');
    tp_refuse(fn()=>theme_package_install($package,$root,'test_theme',true),'active overwrite rejected');
    tp_refuse(fn()=>theme_package_delete($root,'test_theme','test_theme'),'active deletion rejected');
    tp_refuse(fn()=>theme_package_delete($root,'modern','classic'),'built-in deletion rejected');
    $new=$package;$new['files']['style.css']='.panel { color: red; }';unset($new['files']['map-order.json']);
    theme_package_install($new,$root,'modern',true);
    tp_check(file_get_contents($target.'/style.css')===$new['files']['style.css']&&!file_exists($target.'/map-order.json'),'complete replacement without obsolete files');
    $backups=glob($root.'/site/config/.theme-backup-test_theme-*');
    tp_check(count($backups)===1&&file_get_contents($backups[0].'/style.css')===$files['style.css'],'original files retained privately');
    $export=$root.'/export.zip';theme_package_export($root,'test_theme',$export);
    tp_check(theme_package_read($export)['files']==$new['files'],'export/import round trip');
    theme_package_delete($root,'test_theme','modern');
    tp_check(!is_dir($target)&&count(glob($root.'/site/config/.theme-backup-test_theme-*'))===2,'inactive delete retains private backup');
    mkdir($root.'/themes/test_theme');
    tp_refuse(fn()=>theme_package_install($package,$root,'modern'),'legacy name protected');
    rmdir($root.'/themes/test_theme');
    mkdir($root.'/site/themes/TEST_THEME');
    tp_refuse(fn()=>theme_package_install($package,$root,'modern'),'case collision protected');
    rmdir($root.'/site/themes/TEST_THEME');
    foreach(['../outside.php','site/themes/test_theme/../outside.php',$prefix.'.htaccess',$prefix.'x.php.jpg',$prefix.'CON.css',$prefix.'style.CSS',$prefix.'templates','site/themes/other/style.css',$prefix.'Templates/other.php'] as $bad){
        tp_zip($zip,$payload+[$bad=>'bad']);tp_refuse(fn()=>theme_package_read($zip),'reject '.$bad);
    }
    tp_zip($zip,['modern/theme.json'=>$files['theme.json'],'modern/style.css'=>'']);tp_refuse(fn()=>theme_package_read($zip),'built-in package refused');
    tp_zip($zip,[$prefix.'style.css'=>'',$prefix.'theme.json'=>'{"label":"Bad","defaults":{"radius":999}}']);tp_refuse(fn()=>theme_package_read($zip),'invalid manifest refused');
    tp_zip($zip,$payload);$z=new ZipArchive();$z->open($zip);$z->setExternalAttributesName($prefix.'style.css',ZipArchive::OPSYS_UNIX,0120777<<16);$z->close();
    tp_refuse(fn()=>theme_package_read($zip),'symbolic link refused');
    file_put_contents($root.'/site/themes/.htaccess','Require all granted');
    tp_refuse(fn()=>theme_package_install($package,$root,'modern'),'unsafe server protection refused');
    tp_check(!file_exists($root.'/outside.php'),'no external writes');
}finally{theme_package_remove_tree($root);}

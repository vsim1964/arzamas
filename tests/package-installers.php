<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../core/storage.php';
require __DIR__.'/../core/extensions.php';
require __DIR__.'/../modules/site/update-package.php';
require __DIR__.'/../modules/site/core-installer.php';
require __DIR__.'/../modules/site/module-package.php';
if(!class_exists('ZipArchive')){fwrite(STDERR,"SKIP: PHP zip is not enabled\n");exit(77);}
function check(bool $ok,string $label): void{if(!$ok){throw new RuntimeException($label);}}
function refuse(callable $f,string $label): void
{
    try{$f();}catch(InvalidArgumentException|JsonException|RuntimeException $e){return;}
    throw new RuntimeException('Unexpected success: '.$label);
}
function put(string $root,string $path,string $data): void
{
    $dest=$root.'/'.$path;
    if(!is_dir(dirname($dest))){mkdir(dirname($dest),0700,true);}
    file_put_contents($dest,$data);
}
function makezip(string $file,array $payload): string
{
    $z=new ZipArchive();
    check($z->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)===true,'create ZIP');
    foreach($payload as $path=>$data){$z->addFromString($path,$data);}
    check($z->close(),'close ZIP');
    return hash_file('sha256',$file);
}
function cleanup(string $path): void
{
    if(is_dir($path)&&!is_link($path)){foreach(scandir($path) as $n){if($n!=='.'&&$n!=='..'){cleanup($path.'/'.$n);}}rmdir($path);}
    else{unlink($path);}
}
$root=sys_get_temp_dir().'/arz-install-test-'.bin2hex(random_bytes(8));mkdir($root,0700);
try{
    put($root,'site/config/.htaccess','Require all denied');
    put($root,'site/config/local.php','private config');
    put($root,'site/extensions/.htaccess','Require all denied');
    put($root,'site/uploads/photo.png','private image');
    $old=['core/bootstrap.php'=>"<?php\nconst CMS_VERSION = '3.3.0';\nconst CMS_SCHEMA_VERSION = 22;\ncore_update_guard(__DIR__);",
          'core/migrations.php'=>'migrations','admin/index.php'=>'old admin','index.php'=>'old index',
          'core/update-lock.php'=>'guard','modules/site/core-installer.php'=>'installer',
          'tools/recover-core-update.php'=>'recovery','admin/obsolete.php'=>'obsolete'];
    foreach($old as $path=>$data){put($root,$path,$data);}
    $new=$old;$new['core/bootstrap.php']=str_replace('3.3.0','3.3.1',$old['core/bootstrap.php']);
    $new['admin/index.php']='new admin';unset($new['admin/obsolete.php']);$new['admin/new.php']='new file';
    $manifest=['format'=>'arzamas-update-v1','from'=>'3.3.0','to'=>'3.3.1','from_schema'=>22,'to_schema'=>22,
        'source_files'=>array_map(fn($x)=>hash('sha256',$x),$old),'files'=>array_map(fn($x)=>hash('sha256',$x),$new),
        'delete'=>['admin/obsolete.php']];
    $payload=['manifest.json'=>json_encode($manifest,JSON_THROW_ON_ERROR)];
    foreach($new as $path=>$data){$payload['core/'.$path]=$data;}
    $archive=$root.'/test.zip';$hash=makezip($archive,$payload);
    put($root,'admin/index.php','local customization');
    refuse(fn()=>core_update_install($root,$archive,$hash,'3.3.0',22),'modified local core');
    check(file_get_contents($root.'/admin/index.php')==='local customization','local changes untouched');
    check(!file_exists($root.'/site/config/.core-update-pending'),'no pending marker on preflight refusal');
    check(glob($root.'/site/config/.core-update-*')===[],'preflight staging cleaned');
    put($root,'admin/index.php',$old['admin/index.php']);
    $bad=$manifest;$bad['to_schema']=23;$badPayload=$payload;$badPayload['manifest.json']=json_encode($bad);
    $badZip=$root.'/bad.zip';$badHash=makezip($badZip,$badPayload);
    refuse(fn()=>core_update_install($root,$badZip,$badHash,'3.3.0',22),'schema change');
    $calls=0;
    refuse(function()use($root,$archive,$hash,&$calls){
        core_update_install($root,$archive,$hash,'3.3.0',22,function()use(&$calls){
            if(++$calls===2){throw new RuntimeException('injected write failure');}
        });
    },'injected installation failure');
    check($calls===2,'fault occurred after two writes');
    foreach($old as $path=>$data){check(file_get_contents($root.'/'.$path)===$data,'automatic rollback: '.$path);}
    check(!file_exists($root.'/admin/new.php')&&!file_exists($root.'/site/config/.core-update-pending'),'automatic rollback completed');
    check(glob($root.'/site/config/.core-update-*')===[],'rolled-back staging cleaned');
    $result=core_update_install($root,$archive,$hash,'3.3.0',22);
    check($result['to']==='3.3.1'&&$result['changed']===4,'successful update');
    foreach($new as $path=>$data){check(file_get_contents($root.'/'.$path)===$data,'target bytes: '.$path);}
    check(!file_exists($root.'/admin/obsolete.php'),'delete obsolete');
    check(file_get_contents($root.'/site/config/local.php')==='private config','preserve site config');
    check(file_get_contents($root.'/site/uploads/photo.png')==='private image','preserve uploads');
    // Simulate recovery from the recorded pre-update bytes.
    $job=$root.'/site/config/'.$result['journal'];
    $j=json_decode(file_get_contents($job.'/journal.json'),true,32,JSON_THROW_ON_ERROR);
    core_update_rollback($root,$job,$j['records']);
    foreach($old as $path=>$data){check(file_get_contents($root.'/'.$path)===$data,'rollback bytes: '.$path);}
    check(!file_exists($root.'/admin/new.php'),'rollback removes new file');
    $m=['id'=>'autolink_test','name'=>'Test','version'=>'1.0.0','api'=>CMS_EXTENSION_API,'assets'=>['test.js']];
    $module=['module.json'=>json_encode($m),'module.php'=>'<?php return [];','test.js'=>'/* test */'];
    $zip=$root.'/module.zip';$hash=makezip($zip,$module);
    $package=module_package_read($zip,$hash);
    $key='extension.autolink_test';
    $retained=json_encode(['enabled'=>true,'config'=>['manual'=>'123 | пример','first_only'=>true]],JSON_THROW_ON_ERROR);
    $settings=[$key=>$retained];$calls=0;
    refuse(fn()=>module_package_install($package,$root,$settings),'retained settings without consent');
    check(!is_dir($root.'/site/extensions/autolink_test'),'no installation without consent');
    refuse(fn()=>module_package_install($package,$root,[$key=>'broken'],static function(){throw new RuntimeException('unexpected callback');}),'malformed retained settings');
    refuse(fn()=>module_package_install($package,$root,$settings,static function(){throw new RuntimeException('settings persistence failed');}),'cannot persist retained settings');
    check(!is_dir($root.'/site/extensions/autolink_test'),'no publication on settings failure');
    module_package_install($package,$root,$settings,function($name,$old,$disabled)use($root,$key,$retained,&$settings,&$calls){
        check($name===$key&&$old===$retained,'original setting retained');
        check(!is_dir($root.'/site/extensions/autolink_test'),'settings disabled before publication');
        $next=json_decode($disabled,true,32,JSON_THROW_ON_ERROR);
        check($next['enabled']===false&&$next['config']===json_decode($retained,true)['config'],'retained configuration unchanged and disabled');
        $settings[$key]=$disabled;$calls++;
    });
    check($calls===1,'retained settings callback invoked');
    refuse(fn()=>module_package_install($package,$root,$settings,static function(){throw new RuntimeException('unexpected callback');}),'existing module with settings');
    cleanup($root.'/site/extensions/autolink_test');
    module_package_install($package,$root,$settings,function($name,$old,$disabled)use($key,&$settings){
        check($name===$key&&$old===$disabled&&$old===$settings[$key],'already disabled settings unchanged');
    });
    cleanup($root.'/site/extensions/autolink_test');
    module_package_install($package,$root,[]);
    check(file_get_contents($root.'/site/extensions/autolink_test/module.php')===$module['module.php'],'module installed');
    refuse(fn()=>module_package_install($package,$root,[]),'existing module');
    $hash=makezip($zip,$module+['../outside.php'=>'unsafe']);
    refuse(fn()=>module_package_read($zip,$hash),'traversal');
    $hash=makezip($zip,$module+['MODULE.php'=>'collision']);
    refuse(fn()=>module_package_read($zip,$hash),'case collision');
    $hash=makezip($zip,$module);$z=new ZipArchive();$z->open($zip);
    $z->setExternalAttributesName('module.php',ZipArchive::OPSYS_UNIX,0120777<<16);$z->close();
    refuse(fn()=>module_package_read($zip,hash_file('sha256',$zip)),'symlink');
    echo "PASS: core installation, rollback, preservation, and module ZIP installation\n";
}finally{cleanup($root);}

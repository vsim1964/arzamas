<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require __DIR__.'/../modules/site/update-package.php';
if(!class_exists('ZipArchive')){fwrite(STDERR,"SKIP: PHP zip is not enabled\n");exit(77);}
function expect(bool $ok,string $message): void{if(!$ok){throw new RuntimeException($message);}}
function fixture(string $file,array $patch=[],array $extras=[],?string $corrupt=null): string
{
    $payload=['core/bootstrap.php'=>'bootstrap','core/migrations.php'=>'migrations','admin/index.php'=>'admin','index.php'=>'index'];
    $m=['format'=>'arzamas-update-v1','from'=>'3.3.0','to'=>'3.3.1','from_schema'=>22,'to_schema'=>22,
        'files'=>array_map(static fn($data)=>hash('sha256',$data),$payload),'delete'=>[]];
    $m=array_replace($m,$patch);
    $zip=new ZipArchive();
    if($zip->open($file,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){throw new RuntimeException('fixture ZIP');}
    $zip->addFromString('manifest.json',json_encode($m,JSON_THROW_ON_ERROR));
    foreach($payload as $p=>$data){$zip->addFromString('core/'.$p,$p===$corrupt?'corrupted':$data);}
    foreach($extras as $p=>$data){$zip->addFromString($p,$data);}
    $zip->close();
    return hash_file('sha256',$file);
}
function reject(string $file,string $hash,string $label): void
{
    try{update_package_inspect($file,$hash,'3.3.0',22);}
    catch(InvalidArgumentException|JsonException $e){return;}
    throw new RuntimeException('Unexpected acceptance: '.$label);
}
$file=tempnam(sys_get_temp_dir(),'arz-update-');
try{
    $hash=fixture($file);
    $result=update_package_inspect($file,$hash,'3.3.0',22);
    expect($result['to']==='3.3.1'&&$result['files']===4,'valid package');
    reject($file,str_repeat('0',64),'wrong trusted hash');
    reject($file,fixture($file,['from'=>'3.2.8']),'wrong source version');
    reject($file,fixture($file,['from_schema'=>20]),'wrong source schema');
    reject($file,fixture($file,['to'=>'3.2.8']),'downgrade');
    reject($file,fixture($file,[],['core/../config/local.php'=>'secret']),'traversal');
    reject($file,fixture($file,[],['core/site/config/local.php'=>'secret']),'site file');
    reject($file,fixture($file,[],['core/ADMIN/index.php'=>'duplicate']),'case alias');
    reject($file,fixture($file,[],[], 'index.php'),'payload mismatch');
    reject($file,fixture($file,['delete'=>['site/config/local.php']]),'site deletion');
    reject($file,fixture($file,['delete'=>['index.php']]),'delete/write collision');
    reject($file,fixture($file,[],['core/admin/extra.php'=>'unlisted']),'unlisted payload');
    $hash=fixture($file,[],['core/admin/link.php'=>'../../site/config/local.php']);
    $zip=new ZipArchive();
    $zip->open($file);
    $zip->setExternalAttributesName('core/admin/link.php',ZipArchive::OPSYS_UNIX,0120777<<16);
    $zip->close();
    reject($file,hash_file('sha256',$file),'symlink');
    echo "PASS: ZIP package inspection and rejection cases\n";
}finally{unlink($file);}

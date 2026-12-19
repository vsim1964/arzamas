<?php
declare(strict_types=1);
// CLI builder for Windows/XAMPP; consumes immutable Git snapshots, never site files.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
if($argc!==4||!class_exists('ZipArchive')){
    fwrite(STDERR,"Usage: php build-update.php OLD_COMMIT NEW_COMMIT OUTPUT.zip (PHP zip required)\n");exit(2);
}
function builder_path(string $p): bool
{
    if(strlen($p)>240||!preg_match('~\A[A-Za-z0-9._/-]+\z~D',$p)){return false;}
    if(preg_match('~(?:^|/)(?:local\.php(?:\..*)?|cms-backup-.*\.json|[^/]+\.(?:pem|key|log|bak|zip|sha256))$~iD',$p)){return false;}
    $parts=explode('/',$p);
    foreach($parts as $part){
        if($part===''||$part==='.'||$part==='..'||str_ends_with($part,'.')||
           preg_match('~\A(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|\z)~i',$part)||
           (str_starts_with($part,'.')&&$part!=='.htaccess')){return false;}
    }
    return count($parts)===1?
        in_array($p,explode(' ','.htaccess CHANGELOG.md README.md block-image.php catalog.php extension-asset.php image.php index.php logo.php material.php route.php search.php taxonomy.php term.php theme-css.php view.php views.php vocabulary.php'),true):
        in_array($parts[0],explode(' ','admin assets core database docs install modules packages tests themes tools'),true);
}
function builder_snapshot(string $ref): array
{
    if(!preg_match('/\A[a-f0-9]{40}\z/D',$ref)){throw new InvalidArgumentException('Use the full Git commit SHA.');}
    $tmp=tempnam(sys_get_temp_dir(),'arz-git-');
    if($tmp===false){throw new RuntimeException('Temporary file unavailable.');}
    try{
        $proc=proc_open(['git','-c','core.autocrlf=false','-c','core.eol=lf','archive','--format=zip','--output='.$tmp,$ref],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        if(!is_resource($proc)){throw new RuntimeException('Git unavailable.');}
        fclose($pipes[0]);$out=stream_get_contents($pipes[1]);fclose($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[2]);
        if(proc_close($proc)!==0){throw new RuntimeException('Git archive failed: '.$err);}
        $z=new ZipArchive();
        if($z->open($tmp,ZipArchive::RDONLY)!==true){throw new RuntimeException('Cannot read Git snapshot.');}
        try{
            $files=[];$seen=[];$total=0;
            for($i=0;$i<$z->numFiles;$i++){
                $s=$z->statIndex($i);
                if(!$s){throw new RuntimeException('Invalid Git archive entry.');}
                $p=$s['name'];
                if(str_ends_with($p,'/')||!builder_path($p)){continue;}
                $ops=0;$attrs=0;
                if(isset($seen[strtolower($p)])||$s['size']<0||$s['size']>16777216||
                   ($total+=$s['size'])>268435456||count($files)>=3999||
                   !$z->getExternalAttributesIndex($i,$ops,$attrs)||
                   ($ops===ZipArchive::OPSYS_UNIX&&!in_array(($attrs>>16)&0170000,[0,0100000],true))){
                    throw new RuntimeException('Invalid core file: '.$p);
                }
                $data=$z->getFromIndex($i,$s['size']+1);
                if($data===false||strlen($data)!==$s['size']){throw new RuntimeException('Unreadable core file: '.$p);}
                $files[$p]=$data;$seen[strtolower($p)]=true;
            }
        }finally{$z->close();}
        foreach(['core/bootstrap.php','core/migrations.php','admin/index.php','index.php'] as $p){
            if(!isset($files[$p])){throw new RuntimeException('Incomplete core snapshot: '.$p);}
        }
        $code=$files['core/bootstrap.php'];
        if(!preg_match("/^const CMS_VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';/m",$code,$v)||
           !preg_match('/^const CMS_SCHEMA_VERSION = ([0-9]+);/m',$code,$s)){throw new RuntimeException('Unknown version/schema.');}
        ksort($files);return ['version'=>$v[1],'schema'=>(int)$s[1],'files'=>$files];
    }finally{@unlink($tmp);}
}
$output=$argv[3];$created=false;
try{
    $old=builder_snapshot($argv[1]);$new=builder_snapshot($argv[2]);
    if(!version_compare($new['version'],$old['version'],'>')||$old['schema']>$new['schema']){
        throw new RuntimeException('Expected newer version with compatible schema.');
    }
    require_once __DIR__.'/../modules/site/core-migrations.php';
    $ops=[];
    if($new['schema']-$old['schema']>20){throw new RuntimeException('Too many migrations.');}
    for($v=$old['schema']+1;$v<=$new['schema'];$v++){
        $p=sprintf('database/upgrade/%03d.json',$v);
        if(!isset($new['files'][$p])||strlen($new['files'][$p])>65536){throw new RuntimeException('Missing migration: '.$p);}
        $ops=array_merge($ops,core_migration_plan(json_decode($new['files'][$p],true,16,JSON_THROW_ON_ERROR)));
    }
    if($ops){core_migration_plan($ops);}
    $delete=array_values(array_diff(array_keys($old['files']),array_keys($new['files'])));
    $folded=array_map('strtolower',array_keys($new['files']));
    foreach($delete as $p){if(in_array(strtolower($p),$folded,true)){throw new RuntimeException('Case-only rename: '.$p);}}
    $manifest=['format'=>'arzamas-update-v1','from'=>$old['version'],'to'=>$new['version'],
        'from_schema'=>$old['schema'],'to_schema'=>$new['schema'],'source_commit'=>$argv[1],'target_commit'=>$argv[2],
        'source_files'=>array_map(fn($data)=>hash('sha256',$data),$old['files']),
        'files'=>array_map(fn($data)=>hash('sha256',$data),$new['files']),'delete'=>$delete];
    $raw=json_encode($manifest,JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES);
    if(strlen($raw)>1048576||strlen($raw)+array_sum(array_map('strlen',$new['files']))>268435456){
        throw new RuntimeException('Package exceeds limits.');
    }
    $h=fopen($output,'xb');
    if(!$h){throw new RuntimeException('Output already exists or is not writable.');}
    $created=true;fclose($h);
    $z=new ZipArchive();
    if($z->open($output,ZipArchive::CREATE|ZipArchive::OVERWRITE)!==true){throw new RuntimeException('Cannot create output ZIP.');}
    $payload=['manifest.json'=>$raw];
    foreach($new['files'] as $p=>$data){$payload['core/'.$p]=$data;}
    foreach($payload as $p=>$data){
        if(!$z->addFromString($p,$data)||!$z->setExternalAttributesName($p,ZipArchive::OPSYS_UNIX,0100644<<16)||
           !$z->setMtimeName($p,315532800)){throw new RuntimeException('Cannot write ZIP entry: '.$p);}
    }
    if(!$z->close()||filesize($output)>67108864){throw new RuntimeException('Cannot finish ZIP or archive exceeds limit.');}
    echo "PACKAGE: ".$output."\nSHA-256: ".hash_file('sha256',$output)."\n";
}catch(Throwable $e){if($created){@unlink($output);}fwrite(STDERR,$e->getMessage()."\n");exit(1);}

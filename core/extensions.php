<?php
declare(strict_types=1);

const CMS_EXTENSION_API = 1;

function extension_valid_id(string $id): bool
{
    return preg_match('/\A[a-z][a-z0-9_]{0,39}\z/D',$id)===1;
}

// Only trusted local code, never executable uploads from a web request.
function extension_registry(): array
{
    static $registry=null;
    if($registry!==null){return $registry;}
    $registry=[];
    foreach(array_merge(glob(CMS_ROOT.'/site/extensions/*',GLOB_ONLYDIR)?:[],glob(CMS_ROOT.'/extensions/*',GLOB_ONLYDIR)?:[]) as $dir){
        $id=basename($dir);$manifest=$dir.'/module.json';$entry=$dir.'/module.php';
        if(!extension_valid_id($id)||isset($registry[$id])||is_link($dir)||is_link($manifest)||is_link($entry)||!is_file($manifest)||!is_file($entry)){continue;}
        try{
            if(filesize($manifest)>16384){continue;}
            $m=json_decode((string)file_get_contents($manifest),true,32,JSON_THROW_ON_ERROR);
            if(!is_array($m)||($m['id']??null)!==$id||($m['api']??null)!==CMS_EXTENSION_API){continue;}
            if(!is_string($m['name']??null)||$m['name']===''||!is_string($m['version']??null)||!preg_match('/\A[0-9]+\.[0-9]+\.[0-9]+\z/D',$m['version'])){continue;}
            $registry[$id]=['id'=>$id,'name'=>$m['name'],'version'=>$m['version'],'description'=>is_string($m['description']??null)?$m['description']:'','entry'=>$entry,'assets'=>extension_asset_names($m['assets']??[])];
        }catch(Throwable $error){error_log('CMS extension manifest: '.$id);}
    }
    ksort($registry);return $registry;
}

function extension_load(string $id): array
{
    static $loaded=[];
    if(isset($loaded[$id])){return $loaded[$id];}
    $module=extension_registry()[$id]??null;
    if(!$module){throw new InvalidArgumentException('Модуль не установлен.');}
    $callbacks=require $module['entry'];
    if(!is_array($callbacks)){throw new RuntimeException('Неверный интерфейс модуля.');}
    foreach($callbacks as $key=>$callback){
        if(!in_array($key,['article_filter','settings_form','settings_save','block_types','block_render'],true)||!is_callable($callback)){throw new RuntimeException('Неверный интерфейс модуля.');}
    }
    return $loaded[$id]=$callbacks;
}

function extension_state(string $id,array $settings): array
{
    if(!extension_valid_id($id)){throw new InvalidArgumentException('Неверный идентификатор модуля.');}
    try{
        $raw=json_decode($settings['extension.'.$id]??'{}',true,32,JSON_THROW_ON_ERROR);
        return ['enabled'=>($raw['enabled']??false)===true,'config'=>is_array($raw['config']??null)?$raw['config']:[]];
    }catch(Throwable $error){return ['enabled'=>false,'config'=>[]];}
}

function extension_save(string $id,bool $enabled,array $config): void
{
    if(!isset(extension_registry()[$id])){throw new InvalidArgumentException('Модуль не установлен.');}
    $json=json_encode(['enabled'=>$enabled,'config'=>$config],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    if(strlen($json)>60000){throw new InvalidArgumentException('Настройки модуля слишком велики.');}
    database()->prepare('INSERT INTO cms_settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)')->execute(['extension.'.$id,$json]);
}

// Input and result are already safe HTML. $rich indicates whether markup is present.
// A module failure must not make the underlying article unavailable.
function extension_filter_article(string $html,array $row,bool $rich): string
{
    if(($row['status']??'')!=='published'||empty($GLOBALS['cms_render_theme'])){return $html;}
    try{
        $registry=extension_registry();if(!$registry){return $html;}
        static $settings=null;
        $settings??=site_settings();
        foreach($registry as $id=>$module){
            $state=extension_state($id,$settings);
            if(!$state['enabled']){continue;}
            try{
                $callbacks=extension_load($id);
                if(isset($callbacks['article_filter'])){
                    $next=$callbacks['article_filter']($html,$row,$rich,$state['config']);
                    if(!is_string($next)){throw new RuntimeException('Фильтр должен возвращать строку.');}
                    $html=$next;
                    // Subsequent filters must treat the output as HTML if markup was introduced.
                    $rich=true;
                }
            }catch(Throwable $error){error_log('CMS extension '.$id.': '.get_class($error));}
        }
    }catch(Throwable $error){error_log('CMS extensions: '.get_class($error));}
    return $html;
}


// Only explicitly declared, flat CSS/JS files may leave the protected extension directory.
function extension_asset_names(mixed $raw): array
{
    if(!is_array($raw)){return [];}
    $out=[];
    foreach($raw as $name){
        if(is_string($name)&&preg_match('/\A[a-zA-Z0-9_-]{1,80}\.(?:css|js)\z/D',$name)){$out[$name]=true;}
    }
    return array_keys($out);
}

function extension_asset_path(array $module,string $name): ?string
{
    if(!in_array($name,$module['assets']??[],true)){return null;}
    $path=dirname($module['entry']).'/'.$name;
    return !is_link($path)&&is_file($path)&&is_readable($path)?$path:null;
}

function render_extension_assets(): void
{
    try{
        $registry=extension_registry();if(!$registry){return;}
        $settings=site_settings();
        foreach($registry as $id=>$module){
            if(!$module['assets']||!extension_state($id,$settings)['enabled']){continue;}
            foreach($module['assets'] as $name){
                if(extension_asset_path($module,$name)===null){continue;}
                $src=e(url('extension-asset.php?module='.rawurlencode($id).'&file='.rawurlencode($name).'&v='.rawurlencode($module['version'])));
                if(str_ends_with($name,'.css')){echo '<link rel="stylesheet" href="'.$src.'">'."\n";}
                else{echo '<script defer src="'.$src.'"></script>'."\n";}
            }
        }
    }catch(Throwable $error){error_log('CMS extension assets: '.get_class($error));}
}


// Module block codes are namespaced, bounded by the existing block-kind column.
// The callbacks are trusted local PHP, never supplied through a web form.
function extension_normalize_block_types(string $id,array $types): array
{
    $out=[];
    foreach($types as $kind=>$def){
        if(!is_string($kind)||strlen($kind)>24||!str_starts_with($kind,$id.'_')||!preg_match('/\A[a-z][a-z0-9_]*\z/D',$kind)||!is_array($def)||!is_string($def['label']??null)||!valid_label($def['label'])){throw new InvalidArgumentException('Некорректный тип блока расширения.');}
        $context=$def['context']??null;
        if($context!==null&&!in_array($context,['material','vocabulary','term'],true)){throw new InvalidArgumentException('Неизвестный контекст блока расширения.');}
        $out[$kind]=['label'=>$def['label'],'category'=>'Расширения','extension'=>$id];
        if($context!==null){$out[$kind]['context']=$context;}
    }
    return $out;
}
function extension_block_registry(): array
{
    static $out=null;
    if($out!==null){return $out;}
    $out=[];
    if(!function_exists('installed')||!installed()){return $out;}
    try{
        $modules=extension_registry();if(!$modules){return $out;}
        $settings=site_settings();
        foreach($modules as $id=>$module){
            $state=extension_state($id,$settings);if(!$state['enabled']){continue;}
            try{
                $callbacks=extension_load($id);
                if(!isset($callbacks['block_types'],$callbacks['block_render'])){continue;}
                $defs=$callbacks['block_types']($state['config']);
                if(!is_array($defs)){throw new InvalidArgumentException('Неверный реестр блоков.');}
                $out+=extension_normalize_block_types($id,$defs);
            }catch(Throwable $e){error_log('CMS extension blocks '.$id.': '.get_class($e));}
        }
    }catch(Throwable $e){error_log('CMS extension blocks: '.get_class($e));}
    return $out;
}
function extension_render_block(array $block,array $context): void
{
    $kind=$block['kind'];$def=extension_block_registry()[$kind]??null;if(!$def){return;}
    $id=$def['extension'];$state=extension_state($id,site_settings());if(!$state['enabled']){return;}
    $callbacks=extension_load($id);$callbacks['block_render']($block,$context,$state['config']);
}

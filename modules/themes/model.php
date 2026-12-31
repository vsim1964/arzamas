<?php
declare(strict_types=1);

function theme_fonts(): array
{
    return ['system'=>'system-ui,-apple-system,"Segoe UI",sans-serif','serif'=>'Georgia,"Times New Roman",serif','sans'=>'Arial,Helvetica,sans-serif','mono'=>'Consolas,"Courier New",monospace'];
}

function theme_defaults(): array
{
    return ['background'=>'#f4f6f8','surface'=>'#ffffff','text'=>'#233044','accent'=>'#175fa8','header'=>'#17283b','header_text'=>'#ffffff','font'=>'system','heading_font'=>'system','font_size'=>16,'site_width'=>1080,'sidebar_width'=>220,'radius'=>12,'custom_css'=>''];
}

function theme_normalize(array $raw): array
{
    $data=theme_defaults();
    foreach(['background','surface','text','accent','header','header_text'] as $key){
        $value=$raw[$key]??null;
        if(!is_string($value)||!preg_match('/\A#[0-9a-fA-F]{6}\z/D',$value)){throw new InvalidArgumentException('Цвет должен иметь формат #RRGGBB.');}
        $data[$key]=strtolower($value);
    }
    foreach(['font','heading_font'] as $key){
        if(!is_string($raw[$key]??null)||!isset(theme_fonts()[$raw[$key]])){throw new InvalidArgumentException('Выберите допустимый шрифт.');}
        $data[$key]=$raw[$key];
    }
    foreach(['font_size'=>[14,24],'site_width'=>[800,1800],'sidebar_width'=>[160,360],'radius'=>[0,24]] as $key=>$range){
        $value=filter_var($raw[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$range[0],'max_range'=>$range[1]]]);
        if($value===false){throw new InvalidArgumentException('Проверьте размер шрифта, ширину сайта и колонок, скругление.');}
        $data[$key]=$value;
    }
    $css=$raw['custom_css']??'';
    if(!is_string($css)||strlen($css)>40000||preg_match('//u',$css)!==1||str_contains($css,"\0")){throw new InvalidArgumentException('Пользовательский CSS должен быть корректным текстом до 40 КБ.');}
    $data['custom_css']=$css;
    return $data;
}

// Themes are trusted local code, never uploaded from an HTTP request.
function theme_registry(): array
{
    static $themes=null;
    if($themes!==null){return $themes;}
    $themes=[];
    foreach(array_merge(glob(CMS_ROOT.'/themes/*',GLOB_ONLYDIR)?:[],glob(CMS_ROOT.'/site/themes/*',GLOB_ONLYDIR)?:[]) as $dir){
        $key=basename($dir);
        if(!valid_machine_name($key)||$key==='base'||isset($themes[$key])||is_link($dir)||is_link($dir.'/theme.json')||is_link($dir.'/style.css')||!is_file($dir.'/theme.json')){continue;}
        try{
            $manifest=json_decode((string)file_get_contents($dir.'/theme.json'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($manifest)||!is_string($manifest['label']??null)||!valid_label($manifest['label'])||!is_file($dir.'/style.css')){continue;}
            $defaults=theme_normalize(array_replace(theme_defaults(),is_array($manifest['defaults']??null)?$manifest['defaults']:[]));
            $themes[$key]=['key'=>$key,'label'=>$manifest['label'],'description'=>is_string($manifest['description']??null)?$manifest['description']:'','defaults'=>$defaults,'render_options'=>is_array($manifest['render_options']??null)?$manifest['render_options']:[],'compatibility'=>is_array($manifest['compatibility']??null)?$manifest['compatibility']:[],'legacy_image_slots'=>is_array($manifest['legacy_image_slots']??null)?$manifest['legacy_image_slots']:[],'directory'=>$dir,'asset_path'=>(str_starts_with($dir,CMS_ROOT.'/site/themes/')?'site/themes/':'themes/').$key];
        }catch(Throwable $error){error_log('CMS theme manifest: '.$key);}
    }
    return $themes;
}

// Optional declarative compatibility rules belong to the installed theme.
// Only known appearance settings are affected; explicit custom values survive.
function theme_apply_compatibility(array $saved,array $defaults,array $policy): array
{
    $key=$policy['revision_key']??'';
    if(!is_string($key)||!preg_match('/\A_[a-z0-9_]{1,63}\z/D',$key)){return $saved;}
    $revision=$saved[$key]??null;
    foreach(is_array($policy['rules']??null)?$policy['rules']:[] as $rule){
        if(!is_array($rule)){continue;}
        if(isset($rule['only'])&&(!is_array($rule['only'])||!in_array($revision,$rule['only'],true))){continue;}
        if(isset($rule['except'])&&is_array($rule['except'])&&in_array($revision,$rule['except'],true)){continue;}
        foreach(is_array($rule['previous']??null)?$rule['previous']:[] as $field=>$value){
            if(array_key_exists($field,$defaults)&&array_key_exists($field,$saved)&&$field!=='custom_css'&&$saved[$field]===$value){$saved[$field]=$defaults[$field];}
        }
    }
    return $saved;
}

function theme_render_option(string $name,bool $default=false): bool
{
    $key=$GLOBALS['cms_render_theme']??'';
    $value=theme_registry()[$key]['render_options'][$name]??null;
    return is_bool($value)?$value:$default;
}

// Explicit local manifest mappings retain old public image URLs. No arbitrary
// setting name can be requested through the URL.
function theme_image_slot(string $slot,array $state,array $settings): ?string
{
    if($slot==='logo'){return $state['logo'];}
    $setting=theme_registry()[$state['key']]['legacy_image_slots'][$slot]??null;
    return is_string($setting)&&is_string($settings[$setting]??null)?$settings[$setting]:null;
}

function theme_config(string $key): array
{
    $registry=theme_registry();
    $defaults=$registry[$key]['defaults']??theme_defaults();
    $stmt=database()->prepare('SELECT config_json FROM cms_theme_settings WHERE theme_key=?');
    $stmt->execute([$key]);
    $raw=$stmt->fetchColumn();
    if($raw===false){return $defaults;}
    try{
        $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
        $data=is_array($data)?$data:[];
        $data=theme_apply_compatibility($data,$defaults,$registry[$key]['compatibility']??[]);
        return theme_normalize(array_replace($defaults,$data));
    }
    catch(Throwable $error){error_log('CMS theme settings: '.$key);return $defaults;}
}

function theme_public_state(): array
{
    static $state=null;
    if($state!==null){return $state;}
    $state=['key'=>'modern','site_name'=>CMS_NAME,'logo'=>'','config'=>theme_defaults()];
    try{
        if(!installed()){return $state;}
        $settings=site_settings();
        $state['site_name']=$settings['site_name']??CMS_NAME;
        if(!materials_ready()){return $state;}
        $registry=theme_registry();
        $key=$settings['active_theme']??'modern';
        if(!isset($registry[$key])){$key=isset($registry['modern'])?'modern':(array_key_first($registry)??'modern');}
        $state['key']=$key;$state['logo']=$settings['site_logo']??'';
        $state['config']=theme_config($key);
    }catch(Throwable $error){error_log('CMS theme: '.get_class($error));}
    return $state;
}

// A new uploaded logo has a new filename; its fingerprint invalidates cached tab icons.
function theme_favicon_path(string $logo): string
{
    if($logo===''||!image_path($logo)){return '';}
    return 'logo.php?v='.substr(hash('sha256',$logo),0,16);
}

function render_site_favicon(string $logo): void
{
    $path=theme_favicon_path($logo);
    if($path!==''){
        echo '<link rel="icon" href="'.e(url($path)).'">'."\n";
    }
}

function theme_setting_set(PDO $pdo,string $key,string $value): void
{
    $pdo->prepare('INSERT INTO cms_settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)')->execute([$key,$value]);
}

function theme_save(string $key,array $data,string $siteName,string $logo,bool $activate): void
{
    if(!isset(theme_registry()[$key])||!valid_label($siteName)){throw new InvalidArgumentException('Проверьте тему и название сайта (до 160 символов).');}
    $data=theme_normalize($data);
    $policy=theme_registry()[$key]['compatibility'];$revisionKey=$policy['revision_key']??'';
    if(is_string($revisionKey)&&preg_match('/\A_[a-z0-9_]{1,63}\z/D',$revisionKey)&&is_int($policy['revision']??null)){$data[$revisionKey]=$policy['revision'];}
    $pdo=database();$pdo->beginTransaction();
    try{
        $pdo->prepare('INSERT INTO cms_theme_settings(theme_key,config_json) VALUES(?,?) ON DUPLICATE KEY UPDATE config_json=VALUES(config_json)')->execute([$key,json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
        theme_setting_set($pdo,'site_name',$siteName);
        theme_setting_set($pdo,'site_logo',$logo);
        if($activate){theme_setting_set($pdo,'active_theme',$key);}
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
}

function theme_css(array $config): string
{
    $c=theme_normalize($config);$fonts=theme_fonts();
    $css=":root {\n";
    foreach(['background','surface','text','accent','header','header_text'] as $key){$css.='  --cms-'.str_replace('_','-',$key).': '.$c[$key].";\n";}
    $css.='  --cms-font: '.$fonts[$c['font']].";\n".'  --cms-heading-font: '.$fonts[$c['heading_font']].";\n";
    $css.='  --cms-sidebar-font: '.(in_array($c['font'],['system','sans'],true)?'var(--cms-font)':(in_array($c['heading_font'],['system','sans'],true)?'var(--cms-heading-font)':$fonts['system'])).";\n";
    foreach(['font_size','site_width','sidebar_width','radius'] as $key){$css.='  --cms-'.str_replace('_','-',$key).': '.$c[$key]."px;\n";}
    return $css."}\n".$c['custom_css']."\n";
}

// Only named template slots are allowed; local PHP templates are trusted.
function theme_stylesheet_path(string $key): string
{
    $theme=theme_registry()[$key]??null;
    return $theme?$theme['asset_path'].'/style.css':'themes/modern/style.css';
}

// Cache the stylesheet by its actual content, independently of the engine release.
function theme_stylesheet_versioned_path(string $key): string
{
    $path=theme_stylesheet_path($key);
    $hash=@hash_file('sha256',CMS_ROOT.'/'.$path);
    return $path.'?v='.($hash===false?CMS_VERSION:substr($hash,0,16));
}

function theme_template(string $slot): string
{
    if(!in_array($slot,['page-start','page-end','layout-body-start','layout-body-end','taxonomy-map','index-list','material','block','view-results','home','catalog','search','taxonomy','views','term','vocabulary'],true)){throw new InvalidArgumentException('Неизвестный шаблон.');}
    $key=$GLOBALS['cms_render_theme']??'';
    if(isset(theme_registry()[$key])){
        $file=theme_registry()[$key]['directory'].'/templates/'.$slot.'.php';
        if(is_file($file)){return $file;}
    }
    return CMS_ROOT.'/themes/base/templates/'.$slot.'.php';
}

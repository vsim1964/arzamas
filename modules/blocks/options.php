<?php
declare(strict_types=1);

// Empty settings retain the pre-3.3.2 rendering and ordering.
function block_options(mixed $raw): array
{
    if($raw===''||$raw===null){return [];}
    $error=new InvalidArgumentException('Проверьте параметры полей и оформления блока.');
    if(is_string($raw)){
        if(strlen($raw)>60000){throw $error;}
        $raw=json_decode($raw,true,10);
    }
    if(!is_array($raw)){throw $error;}
    $out=[];
    if(array_key_exists('inherit_style',$raw)){
        if(!is_bool($raw['inherit_style'])){throw $error;}
        if(!$raw['inherit_style']){$out['inherit_style']=false;}
    }
    if(isset($raw['group'])){
        $g=$raw['group'];
        if(!is_array($g)||!in_array($g['mode']??'', ['all','include','exclude'],true)
            ||!is_array($g['fields']??null)){throw $error;}
        $fields=[];
        foreach($g['fields'] as $id=>$row){
            if(!is_int($id)||$id<1||!is_array($row)||!is_bool($row['checked']??null)
                ||!is_bool($row['label']??null)){throw $error;}
            $weight=$row['weight']??null;
            if($weight!==null&&(!is_int($weight)||abs($weight)>10000)){throw $error;}
            $fields[$id]=['checked'=>$row['checked'],'label'=>$row['label'],'weight'=>$weight];
        }
        $out['group']=['mode'=>$g['mode'],'fields'=>$fields];
    }
    $class=$raw['class']??'';
    if(!is_string($class)||($class!==''&&!preg_match('/^[a-zA-Z_][a-zA-Z0-9_-]{0,63}$/D',$class))){throw $error;}
    if($class!==''){$out['class']=$class;}
    $style=$raw['style']??[];
    if(!is_array($style)){throw $error;}
    $length='(?:0|[0-9]{1,4}(?:[.][0-9]{1,3})?(?:px|em|rem|%))';
    $color='#[a-fA-F0-9]{6}';
    $rules=[
        'width'=>"$length|auto",'max-width'=>"$length|none",
        'text-align'=>'left|center|right|justify','font-family'=>'Georgia|Arial|Verdana|Tahoma|serif|sans-serif',
        'font-size'=>$length,'font-style'=>'normal|italic','font-weight'=>'normal|bold',
        'line-height'=>'[1-3](?:[.][0-9]{1,2})?', 'color'=>$color,'background-color'=>"$color|transparent",
        'padding'=>"$length(?: $length){0,3}",'margin'=>"(?:auto|$length)(?: (?:auto|$length)){0,3}",
        'border'=>"none|$length (?:solid|dotted|dashed) $color",'border-radius'=>$length,
    ];
    foreach($style as $key=>$value){
        if(!isset($rules[$key])||!is_string($value)||!preg_match('~^(?:'.$rules[$key].')$~D',$value)){
            throw new InvalidArgumentException('Недопустимое значение CSS для свойства '.substr((string)$key,0,50));
        }
        $out['style'][$key]=$value;
    }
    if(strlen(json_encode($out,JSON_THROW_ON_ERROR))>60000){throw $error;}
    return $out;
}

// Library styling is separate from the library's group composition and content.
// Only class and validated CSS properties are stored as block-wide defaults.
function block_library_style_normalize(mixed $raw): array
{
    return array_intersect_key(block_options($raw),['class'=>true,'style'=>true]);
}
function block_library_style(array $settings,int $id): array
{
    if($id<1){return [];}
    try{return block_library_style_normalize($settings['block_library_style_'.$id]??'');}
    catch(InvalidArgumentException $e){error_log('CMS library block style '.$id.': invalid settings');return [];}
}
function block_library_style_save(PDO $pdo,int $id,array $options): void
{
    if($id<1){throw new InvalidArgumentException('Сначала сохраните блок.');}
    $options=block_library_style_normalize($options);
    if($options){theme_setting_set($pdo,'block_library_style_'.$id,json_encode($options,JSON_THROW_ON_ERROR));}
    else{$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['block_library_style_'.$id]);}
}
// A placement overrides only its chosen properties. The group remains independent.
function block_effective_options(array $local,array $library): array
{
    $local=block_options($local);
    $inherit=$local['inherit_style']??true;
    unset($local['inherit_style']);
    if(!$inherit){return $local;}
    $library=block_library_style_normalize($library);
    $style=array_replace($library['style']??[],$local['style']??[]);
    $effective=$local+$library;
    if($style){$effective['style']=$style;}
    return $effective;
}

function block_group_fields(array $fields,?array $group): array
{
    if(!$group){return $fields;}
    $result=[];
    foreach($fields as $field){
        $row=$group['fields'][$field['id']]??[];
        $checked=$row['checked']??false;
        if(($group['mode']==='include'&&!$checked)||($group['mode']==='exclude'&&$checked)){continue;}
        $field['hide_label']=!($row['label']??true);
        $field['weight']=$row['weight']??$field['weight']??0;
        $result[]=$field;
    }
    usort($result,static fn($a,$b)=>[$a['weight'],$a['id']]<=>[$b['weight'],$b['id']]);
    return $result;
}

// One nonce per HTTP response. Only validated declarations enter the stylesheet.
function block_style_nonce(): string
{
    static $nonce;
    return $nonce??=base64_encode(random_bytes(24));
}

function block_style_attributes(array $options): string
{
    $style=block_options($options)['style']??[];
    if(!$style){return '';}
    $declarations='box-sizing:border-box;';
    foreach($style as $key=>$value){$declarations.=$key.':'.$value.'!important;';}
    $token=hash('sha256',$declarations);
    $GLOBALS['cms_block_styles'][$token]=$declarations;
    return ' data-block-style="'.$token.'" data-style-props="'.e(implode(' ',array_keys($style))).'"';
}

function render_block_styles(): void
{
    if(empty($GLOBALS['cms_block_styles'])){return;}
    echo '<style nonce="'.e(block_style_nonce()).'">';
    foreach($GLOBALS['cms_block_styles'] as $token=>$declarations){
        echo '.site-block[data-block-style="'.$token.'"]{'.$declarations.'}';
    }
    echo '</style>';
}

function block_options_editor(string $name,array $options,bool $group,bool $library=false,array $defaults=[],bool $showStyle=true): void
{
    $json=static fn($v)=>e(json_encode($v,JSON_THROW_ON_ERROR));
    ?>
    <div class="block-options">
    <input type="hidden" name="<?= e($name) ?>" value="<?= $json($options) ?>">
    <?php if($group): ?><button type="button" class="secondary" data-option="group" data-defaults="<?= $json($defaults) ?>" data-library="<?= (int)$library ?>">Состав полей</button><?php endif; ?>
    <?php if($showStyle): ?><button type="button" class="secondary" data-option="style" data-library="<?= (int)$library ?>" data-defaults="<?= $json(block_library_style_normalize($defaults)) ?>"><?= $library?'Оформление блока':'Оформление' ?></button><?php endif; ?>
    <small></small></div>
    <?php
}

function block_options_assets(): void
{
    $fields=database()->query('SELECT f.id,f.label,f.weight,t.label AS type_label FROM cms_content_fields f JOIN cms_content_types t ON t.id=f.type_id WHERE f.public_flag=1 AND '.field_enabled_sql().' ORDER BY t.label,f.weight,f.id')->fetchAll();
    ?>
    <dialog id="block-options-dialog" data-fields="<?= e(json_encode($fields,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) ?>"></dialog>
    <script src="<?= e(url('assets/js/block-options.js?v='.CMS_VERSION)) ?>" defer></script>
    <?php
}

function placement_options_delete(PDO $pdo,int $id,bool $wholeBlock=false): void
{
    $column=$wholeBlock?'block_id':'id';
    $pdo->prepare("DELETE FROM cms_settings WHERE name IN (SELECT CONCAT('placement_options_',id) FROM cms_block_placements WHERE $column=?)")->execute([$id]);
    if($wholeBlock){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['block_library_style_'.$id]);}
}

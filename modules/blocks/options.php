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
// Native form controls carry library style directly in the block's POST.
// Unlike placement dialogs they do not depend on a second Apply/hidden JSON step.
function block_library_style_fields(): array
{
    return [
        'width'=>['Ширина','100%'], 'max-width'=>['Максимальная ширина','none'],
        'text-align'=>['Выравнивание',['left'=>'Слева','center'=>'По центру','right'=>'Справа','justify'=>'По ширине']],
        'font-family'=>['Шрифт',['Georgia'=>'Georgia','Arial'=>'Arial','Verdana'=>'Verdana','Tahoma'=>'Tahoma','serif'=>'С засечками','sans-serif'=>'Без засечек']],
        'font-size'=>['Размер шрифта','24px'], 'line-height'=>['Межстрочный интервал','1.4'],
        'font-style'=>['Начертание',['normal'=>'Прямое','italic'=>'Курсив']],
        'font-weight'=>['Насыщенность',['normal'=>'Обычная','bold'=>'Жирная']],
        'color'=>['Цвет текста','#202020'], 'background-color'=>['Фон','#ffffff или transparent'],
        'margin'=>['Внешние отступы','0 auto 16px'], 'padding'=>['Внутренние отступы','10px 12px'],
        'border'=>['Рамка','1px solid #cccccc или none'], 'border-radius'=>['Скругление','4px'],
        'class'=>['CSS-класс без точки','definition'],
    ];
}
function block_library_style_from_form(mixed $raw): array
{
    $fields=block_library_style_fields();
    if(!is_array($raw)||array_diff_key($fields,$raw)||array_diff_key($raw,$fields)){
        throw new InvalidArgumentException('Форма оформления блока передана не полностью. Повторите сохранение.');
    }
    $options=[];
    foreach($fields as $key=>$def){
        $value=$raw[$key];
        if(!is_string($value)){throw new InvalidArgumentException('Некорректное свойство оформления блока.');}
        $value=trim($value);
        if($value===''){continue;}
        if($key==='class'){$options['class']=$value;}else{$options['style'][$key]=$value;}
    }
    return block_library_style_normalize($options);
}
function block_library_style_form(array $options): void
{
    $options=block_library_style_normalize($options);
    $fields=block_library_style_fields();
    $font=$options['style']['font-family']??'';
    $fontLabel=$fields['font-family'][1][$font]??'По теме';
    ?>
    <details class="library-style-form" open>
    <summary>Оформление блока</summary>
    <p class="muted" data-library-style-saved>Текущий шрифт: <strong><?= e($fontLabel) ?></strong>. Пустые поля используют оформление темы.</p>
    <input type="hidden" name="library_style_form" value="1">
    <div class="block-style-grid">
    <?php foreach($fields as $key=>[$label,$hint]): $value=$key==='class'?($options['class']??''):($options['style'][$key]??''); $name='library_style_fields['.$key.']'; ?>
        <label><?= e($label) ?>
        <?php if(is_array($hint)): ?><select name="<?= e($name) ?>"><option value=""<?= $value===''?' selected':'' ?>>По теме</option><?php foreach($hint as $v=>$title): ?><option value="<?= e($v) ?>"<?= $value===$v?' selected':'' ?>><?= e($title) ?></option><?php endforeach; ?></select>
        <?php else: ?><input name="<?= e($name) ?>" value="<?= e($value) ?>" placeholder="<?= e($hint) ?>" maxlength="100"><?php endif; ?>
        </label>
    <?php endforeach; ?>
    </div>
    <p class="muted">Измените нужные свойства и нажмите «Сохранить блок». Отдельно применять настройки не требуется.</p>
    <button type="button" data-library-style-reset class="secondary">Вернуть оформление темы</button>
    </details>
    <?php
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
    if($wholeBlock){$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['block_library_style_'.$id]);$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['menu_block_mode_'.$id]);}
}

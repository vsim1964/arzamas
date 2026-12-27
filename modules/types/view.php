<?php
declare(strict_types=1);

function render_custom_field(array $field, mixed $value,int $sourceId=0): void
{
    if($field['field_type']==='entity_reference'){render_reference_field($field,is_array($value)?$value:[],$sourceId);return;}
    $value=is_string($value)?$value:'';
    $id=(int)$field['id'];
    $name='custom['.$id.']';
    $required=(bool)$field['required_flag'];
    $kind=$field['field_type'];
    ?>
    <label for="custom_<?= $id ?>"><?= e($field['label']) ?><?= $required?' *':'' ?></label>
    <?php if ($kind==='textarea'): ?>
    <textarea id="custom_<?= $id ?>" name="<?= e($name) ?>" rows="5" <?= $required?'required':'' ?>><?= e($value) ?></textarea>
    <?php elseif ($kind==='select' || $kind==='boolean' || $kind==='term_reference'): ?>
    <select id="custom_<?= $id ?>" name="<?= e($name) ?>" <?= $required?'required':'' ?>>
    <option value="">— Не выбрано —</option>
    <?php $choices=$kind==='term_reference'?field_term_choices($field):($kind==='boolean'?['0'=>'Нет','1'=>'Да']:array_map(fn($v)=>$v,field_options($field)));
    foreach ($choices as $key=>$label): $option=in_array($kind,['boolean','term_reference'],true)?(string)$key:(string)$label; ?>
    <option value="<?= e($option) ?>" <?= $value===$option?'selected':'' ?>><?= e($label) ?></option>
    <?php endforeach; ?></select>
    <?php else: ?>
    <?php $inputType=match($kind){'date'=>'date','url'=>'url','integer','decimal'=>'number',default=>'text'}; ?>
    <input id="custom_<?= $id ?>" name="<?= e($name) ?>" type="<?= e($inputType) ?>" value="<?= e($value) ?>" <?= $required?'required':'' ?> <?= $kind==='integer'?'step="1"':($kind==='decimal'?'step="any"':($kind==='text'?'maxlength="255"':'')) ?>>
    <?php endif; ?>
    <?php if ($field['help_text']!==''): ?><small><?= e($field['help_text']) ?></small><?php endif; ?>
    <?php
}

// Existing text fields keep their data; only the public presentation changes.
function external_source_anchor(string $url,string $label): string
{
    return '<a href="'.e($url).'" rel="nofollow noreferrer">'.e($label).'</a>';
}

function external_source_url_parts(string $candidate): array
{
    $url=rtrim($candidate,'.;,!?');$suffix=substr($candidate,strlen($url));
    foreach([')'=>'(',']'=>'[','}'=>'{'] as $end=>$open){
        while(str_ends_with($url,$end)&&substr_count($url,$end)>substr_count($url,$open)){
            $url=substr($url,0,-1);$suffix=$end.$suffix;
        }
    }
    return [$url,$suffix];
}

function external_source_line(string $line): string
{
    // One source per line: "Name — https://..." or a bare URL.
    $pattern='~https?://[^\s<>"\x00-\x1f]+~iu';
    $n=preg_match_all($pattern,$line,$matches,PREG_OFFSET_CAPTURE);
    if(!$n){return e($line);}
    if($n===1){
        [$candidate,$offset]=$matches[0][0];
        [$url,$suffix]=external_source_url_parts($candidate);
        $before=trim(substr($line,0,$offset));
        $after=substr($line,$offset+strlen($candidate));
        $label=trim(preg_replace('/(?:\s+[—–\-|]\s*|:\s*)$/u','',$before)??$before);
        if($label!==''&&trim($after)===''&&valid_field_value(['field_type'=>'url','required_flag'=>0],$url)){
            return external_source_anchor($url,$label).e($suffix);
        }
    }
    // Multiple addresses or surrounding prose: retain the prose and link each valid URL.
    $html='';$last=0;
    foreach($matches[0] as [$candidate,$offset]){
        $html.=e(substr($line,$last,$offset-$last));
        [$url,$suffix]=external_source_url_parts($candidate);
        $html.=valid_field_value(['field_type'=>'url','required_flag'=>0],$url)
            ?external_source_anchor($url,$url).e($suffix):e($candidate);
        $last=$offset+strlen($candidate);
    }
    return $html.e(substr($line,$last));
}

function render_external_sources(string $value): void
{
    $lines=preg_split('/\R/u',$value)?:[];
    $lines=array_values(array_filter(array_map('trim',$lines),static fn($line)=>$line!==''));
    echo '<ul class="external-source-list">';
    foreach($lines as $line){echo '<li>'.external_source_line($line).'</li>';}
    echo '</ul>';
}

// Display each stored line as its own paragraph, without changing the saved text.
function render_field_paragraphs(string $value): void
{
    foreach(preg_split('/\R/u',$value)?:[] as $line){
        $line=trim($line);
        if($line!==''){echo '<p>'.e($line).'</p>';}
    }
}

function render_positioned_fields(array $fields,string $position,bool $paragraphs=false): void
{
    foreach($fields as $field){
        if($position==='header'&&in_array($field['field_type'],['text','term_reference'],true)&&($field['machine_name']??'')!=='external_links'){
            echo '<p class="muted material-positioned-field"><strong>'.e(rtrim($field['label'],": ")).':</strong> ';if($field['field_type']==='term_reference'){render_term_reference($field,$field['field_value']);}else{echo e($field['field_value']);}echo '</p>';
        }else{render_public_fields([$field],$paragraphs);}
    }
}

function render_public_fields(array $fields,bool $paragraphs=false,bool $labels=true): void
{
    if (!$fields) { return; }
    ?><dl class="custom-values"><?php foreach($fields as $field):
    $external=($field['machine_name']??'')==='external_links'&&in_array($field['field_type'],['text','textarea'],true);
    $asParagraphs=$paragraphs&&!$external&&$field['field_type']==='textarea'&&preg_match('/\R/u',$field['field_value'])===1;
    ?>
    <dt<?= $labels&&empty($field['hide_label'])?'':' hidden' ?>><?= e($field['label']) ?></dt><dd class="article-body<?= $external?' external-sources':($asParagraphs?' field-paragraphs':'') ?>">
    <?php if ($field['field_type']==='entity_reference'): ?><?php render_reference_links($field['links']); ?>
    <?php elseif ($field['field_type']==='term_reference'): ?><?php render_term_reference($field,$field['field_value']); ?>
    <?php elseif ($external): ?><?php render_external_sources($field['field_value']); ?>
    <?php elseif ($asParagraphs): ?><?php render_field_paragraphs($field['field_value']); ?>
    <?php elseif ($field['field_type']==='url' && valid_field_value(['field_type'=>'url','required_flag'=>0],$field['field_value'])): ?>
    <a href="<?= e($field['field_value']) ?>" rel="nofollow noreferrer"><?= e($field['field_value']) ?></a>
    <?php elseif($field['field_type']==='boolean'): ?><?= $field['field_value']==='1'?'Да':'Нет' ?>
    <?php else: ?><?= e($field['field_value']) ?><?php endif; ?></dd>
    <?php endforeach; ?></dl><?php
}

function render_term_reference(array $field,string $value): void
{
    if($term=field_term_value($field,$value)){
        echo '<a href="'.e(url('term.php?id='.$term['id'])).'">'.e($term['label']).'</a>';
    }
}
function render_type_navigation(int $id,string $active): void
{
    $links=['settings'=>['Основные настройки','admin/type-edit.php?id='],'fields'=>['Поля','admin/type-fields.php?id='],'taxonomy'=>['Словари','admin/type-taxonomy.php?id=']];
    echo '<nav class="form-actions" aria-label="Настройки типа материала">';
    foreach($links as $key=>[$label,$path]){
        echo '<a class="button'.($active===$key?'':' secondary').'"'.($active===$key?' aria-current="page"':'').' href="'.e(url($path.$id)).'">'.e($label).'</a> ';
    }
    if(is_superadmin(current_user())){echo '<a class="button secondary" href="'.e(url(page_presentation_url('material','type',$id))).'">Расширенная компоновка</a>';}
    echo '</nav>';
}

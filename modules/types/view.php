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
    <?php if ($kind==='image'): ?>
    <?php render_field_image_editor($field,$value,$name); ?>
    <?php elseif ($kind==='textarea'): ?>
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
    <?php if (is_external_sources_field($field)): ?>
    <small>Каждый источник пишите с новой строки. Пример: [Название](https://example.org) — аннотация.</small>
    <?php endif; ?>
    <?php if ($field['help_text']!==''): ?><small><?= e($field['help_text']) ?></small><?php endif; ?>
    <?php
}

function is_external_sources_field(array $field): bool
{
    return in_array($field['field_type'],['text','textarea'],true)
        && (($field['machine_name']??'')==='external_links'
            || preg_match('/^Внешние\s+ссылки:?$/iu',trim($field['label']??''))===1);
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
    // Parse only a leading named link. Never interpret the annotation as HTML.
    if(preg_match('~^(?:[-*•]\s+)?\[([^\]]+)\]\((https?://[^\s<>"]+)\)(.*)$~iu',$line,$parts)){
        $title=trim($parts[1]);
        if($title!=='' && valid_field_value(['field_type'=>'url','required_flag'=>0],$parts[2])){
            return external_source_anchor($parts[2],$title).e($parts[3]);
        }
    }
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
        if($label!=='' && $suffix==='' && preg_match('/\s+[—–|\-]$/u',$before)
            && preg_match('/^\s+[—–|\-]\s+(.+)$/u',$after,$note)
            && valid_field_value(['field_type'=>'url','required_flag'=>0],$url)){
            return external_source_anchor($url,$label).' — '.e($note[1]);
        }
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
        if($position==='header'&&in_array($field['field_type'],['text','term_reference'],true)&&!is_external_sources_field($field)){
            echo '<p class="muted material-positioned-field"><strong>'.e(rtrim($field['label'],": ")).':</strong> ';if($field['field_type']==='term_reference'){render_term_reference($field,$field['field_value']);}else{echo e($field['field_value']);}echo '</p>';
        }else{render_public_fields([$field],$paragraphs);}
    }
}

// An automatic field and an individually styled field in the same native
// sidebar/header must obey the same weight. Only change the rendering order
// when a direct field element is present; keep previous group markup otherwise.
function render_positioned_region(array $fields,string $position,bool $paragraphs,string $html,array $parts): void
{
    $prefix=implode('',array_column($parts,'html'));
    $matched=$parts&&str_starts_with($html,$prefix);
    $sort=$matched&&array_filter($parts,static fn($part)=>!empty($part['field_element']));
    if($position==='sidebar'){
        // Every actual rendered row has a neutral wrapper. Separators sit outside
        // individual block styling and never follow the final visible item.
        $auto=[];
        foreach($fields as $field){
            ob_start();render_positioned_fields([$field],$position,$paragraphs);
            $auto[]=['weight'=>(int)$field['weight'],'html'=>(string)ob_get_clean()];
        }
        $items=array_merge($auto,$matched?$parts:[]);
        if($sort){usort($items,static fn($a,$b)=>(int)($a['weight']??10)<=>(int)($b['weight']??10));}
        $items[]=['html'=>$matched?substr($html,strlen($prefix)):$html];
        foreach($items as $item){if(trim($item['html'])!==''){echo '<div class="material-sidebar-item">'.$item['html'].'</div>';}}
        return;
    }
    if(!$sort){
        render_positioned_fields($fields,$position,$paragraphs);echo $html;return;
    }
    foreach($fields as $field){
        ob_start();render_positioned_fields([$field],$position,$paragraphs);
        $parts[]=['weight'=>(int)$field['weight'],'html'=>(string)ob_get_clean()];
    }
    usort($parts,static fn($a,$b)=>(int)($a['weight']??10)<=>(int)($b['weight']??10));
    echo implode('',array_column($parts,'html')).substr($html,strlen($prefix));
}

function render_public_fields(array $fields,bool $paragraphs=false,bool $labels=true): void
{
    if (!$fields) { return; }
    ?><dl class="custom-values"><?php foreach($fields as $field):
    $external=is_external_sources_field($field);
    $asParagraphs=$paragraphs&&!$external&&$field['field_type']==='textarea'&&preg_match('/\R/u',$field['field_value'])===1;
    ?>
    <dt<?= $labels&&empty($field['hide_label'])?'':' hidden' ?>><?= e($field['label']) ?></dt><dd class="article-body<?= $external?' external-sources':($asParagraphs?' field-paragraphs':'') ?>">
    <?php if ($field['field_type']==='entity_reference'): ?><?php render_reference_links($field['links']); ?>
    <?php elseif ($field['field_type']==='term_reference'): ?><?php render_term_reference($field,$field['field_value']); ?>
    <?php elseif ($field['field_type']==='image'): ?><?php render_field_image($field['field_value']); ?>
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
function type_navigation_links(int $id,?array $user): array
{
    $links=[];
    if(has_permission($user,'manage_types')){
        $links['fields']=['Поля','admin/type-fields.php?id='.$id];
        $links['presentation']=['Настройка группового вывода полей','admin/type-presentation.php?id='.$id];
    }
    if(has_permission($user,'manage_blocks')){
        $links['blocks']=['Библиотека блоков','admin/block-library.php?type='.$id];
    }
    if(is_superadmin($user)){
        $links['layout']=['Компоновка страницы',layout_target_url('material','type',$id)];
    }
    if(has_permission($user,'manage_types')){
        $links['taxonomy']=['Словари','admin/type-taxonomy.php?id='.$id];
        $links['settings']=['Изменить','admin/type-edit.php?id='.$id];
    }
    return $links;
}

function render_type_navigation(int $id,string $active): void
{
    echo '<nav class="form-actions" aria-label="Настройки типа материала">';
    foreach(type_navigation_links($id,current_user()) as $key=>[$label,$path]){
        echo '<a class="button'.($active===$key?'':' secondary').'"'.($active===$key?' aria-current="page"':'').' href="'.e(url($path)).'">'.e($label).'</a> ';
    }
    echo '</nav>';
}

// Contextual inventory is a read-only projection of existing block and layout data.
function type_block_compatible(array $block,array $fields): bool
{
    if($block['kind']==='material_common_field'){
        $settings=site_settings();foreach($fields as $f){if(field_shared_key($settings,(int)$f['id'])===($block['body']??'')){return true;}}return false;
    }
    return block_context_scope_compatible($block['kind'],'material')
        &&($block['kind']!=='material_field'||isset($fields[(int)$block['body']]));
}
function type_block_library_rows(array $library,array $fields,array $usage): array
{
    return array_filter($library,static fn($b)=>isset($usage[(int)$b['id']])||type_block_compatible($b,$fields));
}
function type_block_placement_matches(array $placement,int $typeId): bool
{
    return in_array($placement['page_scope'],['all','material'],true)
        &&($placement['material_type_id']===null||(int)$placement['material_type_id']===$typeId)
        &&block_context_scope_compatible($placement['kind'],'material')
        &&$placement['page_key']==='';
}
function type_block_usage(int $typeId,array $settings,array $library,array $placements): array
{
    $usage=[];
    foreach(['active'=>'Компоновка типа материала'] as $stage=>$label){
        $json=$settings[layout_key('material',$stage,'type',$typeId)]??'';
        if($json===''){continue;}
        try{$layout=layout_decode($json);}catch(Throwable $e){continue;}
        foreach($layout['items'] as $item){$usage[$item['block_id']][]=$label;}
    }
    $inherited=layout_candidates('material',[['level'=>'scope','id'=>0]],$settings,$library)[0]??null;
    foreach($inherited['layout']['items']??[] as $item){$usage[$item['block_id']][]='Общая компоновка материалов (если нет собственной)';}
    foreach($placements as $p){
        if(type_block_placement_matches($p,$typeId)){$usage[(int)$p['id']][]=$p['material_type_id']===null?'Встроенная компоновка: все материалы':'Встроенная компоновка: этот тип';}
    }
    return array_map(static fn($labels)=>array_values(array_unique($labels)),$usage);
}

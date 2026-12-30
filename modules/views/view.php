<?php
declare(strict_types=1);

function render_view_input(array $field,string $name,string $value): void
{
    $kind=$field['kind'];
    if(in_array($kind,['select','term','boolean','entity_reference','term_reference'],true)){
        $options=$kind==='boolean'?[['value'=>'0','label'=>'Нет'],['value'=>'1','label'=>'Да']]:$field['options'];
        ?><select name="<?= e($name) ?>"><option value="">— Все —</option><?php foreach($options as $option): ?><option value="<?= e($option['value']) ?>" <?= $value===$option['value']?'selected':'' ?>><?= e($option['label']) ?></option><?php endforeach; ?></select><?php
    }else{
        $type=match($kind){'date'=>'date','integer','decimal'=>'number',default=>'text'};
        ?><input name="<?= e($name) ?>" type="<?= e($type) ?>" value="<?= e($value) ?>" <?= $kind==='integer'?'step="1"':($kind==='decimal'?'step="any"':'') ?>><?php
    }
}

function render_view_cell(string $key,array $field,array $row): void
{
    switch($key){
        case 'title': ?><a href="<?= e(url('material.php?id='.$row['id'])) ?>"><?= e($row['title']) ?></a><?php return;
        case 'author': echo e($row['author_name']??'');return;
        case 'status': echo e(material_statuses()[$row['status']]??'');return;
        case 'date': echo e($row['material_date']);return;
        case 'created_at': case 'updated_at': echo e($row[$key]??'');return;
        case 'views': echo e((string)($row['view_count']??0));return;
        case 'type': echo e($row['type_label']);return;
        case 'summary': case 'body': echo e($row['excerpt']);return;
        case 'image': if($row['image_name']): ?><a href="<?= e(url('material.php?id='.$row['id'])) ?>"><img class="view-image" loading="lazy" src="<?= e(url('image.php?id='.$row['id'])) ?>" alt=""></a><?php endif;return;
    }
    if($field['kind']==='term'){
        foreach($row['terms'][$key]??[] as $term){?><a class="term-chip" href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a> <?php }
        return;
    }
    if($field['kind']==='entity_reference'){render_reference_links($row['references'][$key]??[]);return;}
    $value=$row['values'][$key]??'';
    if($field['kind']==='image'&&isset($row['values'][$key])&&preg_match('/\Af_([1-9][0-9]*)\z/D',$key,$m)){
        echo '<img class="view-image" loading="lazy" src="'.e(url('image.php?id='.$row['id'].'&slot=field&field='.$m[1])).'" alt="'.e($value).'">';return;
    }
    if($value===''){return;}
    if($field['kind']==='term_reference'){foreach($field['options'] as $option){if($option['value']===$value){$term=taxonomy_term((int)$value);if($term){echo '<a href="'.e(url('term.php?id='.$term['id'])).'">'.e($term['label']).'</a>';}break;}}}
    elseif($field['kind']==='boolean'){echo $value==='1'?'Да':'Нет';}
    elseif($field['kind']==='url'&&valid_field_value(['field_type'=>'url','required_flag'=>0],$value)){?><a href="<?= e($value) ?>" rel="nofollow noreferrer"><?= e($value) ?></a><?php }
    else{echo e($value);}
}

function render_view_results(array $config,array $catalog,array $rows): void
{
    require theme_template('view-results');
}

function render_view_page(array $row,array $config,array $catalog,array $active,array $rows,bool $more,int $page,bool $preview=false): void
{
    $path=$preview?'admin/view-preview.php':'view.php';
    $identity=$preview?['id'=>(string)$row['id']]:['name'=>$row['machine_name']];
    if(!$preview&&!empty($GLOBALS['cms_home_dispatch'])){$path='';$identity=[];}
    elseif(!$preview){
        $resolved=public_path($path.'?'.http_build_query($identity));
        if(!str_starts_with($resolved,'view.php?')&&!str_starts_with($resolved,'route.php?')){$path=$resolved;$identity=[];}
    }
    $base=$identity+['filter'=>$active];
    ?><h1><?= e($row['label']) ?></h1><p class="article-body"><?= e($row['description']) ?></p>
    <?php if($preview): ?><p><a href="<?= e(url('admin/view-edit.php?id='.$row['id'])) ?>">Вернуться к настройкам</a> · Предпросмотр (только опубликованные материалы)</p><?php endif; ?>
    <?php if($config['filters']): ?><form class="panel" method="get" action="<?= e(url($path)) ?>">
    <?php foreach($identity as $k=>$v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    <div class="view-filters"><?php foreach($config['filters'] as $key): ?><label><?= e($catalog[$key]['label']) ?><?php render_view_input($catalog[$key],'filter['.$key.']',$active[$key]??''); ?></label><?php endforeach; ?></div>
    <div class="form-actions"><button>Применить фильтры</button><a href="<?= e(url($path.'?'.http_build_query($identity))) ?>">Сбросить</a></div></form><?php endif; ?>
    <?php render_view_results($config,$catalog,$rows); ?>
    <?php if($config['page_size']!=='all'): ?><div class="pagination"><?php if($page>1): ?><a href="<?= e(url($path.'?'.http_build_query($base+['page'=>$page-1]))) ?>">Назад</a><?php endif; ?><span>Страница <?= e($page) ?></span><?php if($more&&$page<100000): ?><a href="<?= e(url($path.'?'.http_build_query($base+['page'=>$page+1]))) ?>">Далее</a><?php endif; ?></div><?php endif;
}

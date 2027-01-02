<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';$warning='';
try{
    require_permission('manage_views');if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$row=$id?view_find($id):null;if(isset($_GET['id'])&&!$row){not_found();}
    $types=content_types();$catalog=view_catalog();
    $data=$row??['machine_name'=>'','label'=>'','description'=>'','enabled'=>1];
    $config=$row?view_decode($row):view_default_config();
    try{view_normalize_config($config,$catalog,$types);}catch(InvalidArgumentException $error){$warning='Некоторые настройки устарели после изменения структуры. Проверьте поля, условия и сортировку перед сохранением.';}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        $data=['machine_name'=>$row['machine_name']??trim(post_string('machine_name')),'label'=>trim(post_string('label')),'description'=>trim(post_string('description')),'enabled'=>post_string('enabled')==='1'?1:0];
        $raw=$_POST['config']??[];
        if(!is_array($raw)){$raw=[];}
        $columns=$raw['columns']??[];
        $positions=$raw['positions']??[];
        if(is_array($columns)&&is_array($positions)){
            usort($columns,fn($a,$b)=>(int)($positions[is_string($a)?$a:'']??0)<=>(int)($positions[is_string($b)?$b:'']??0));
            $raw['columns']=$columns;
        }
        try{
            if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью. Проверьте лимит max_input_vars в PHP.');}
            if(!valid_machine_name($data['machine_name'])||!valid_label($data['label'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){throw new InvalidArgumentException('Проверьте название, системное имя и описание.');}
            $config=view_normalize_config($raw,$catalog,$types);
            $json=json_encode($config,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if($id){database()->prepare('UPDATE cms_views SET label=?,description=?,enabled=?,config_json=? WHERE id=?')->execute([$data['label'],$data['description'],$data['enabled'],$json,$id]);}
            else{database()->prepare('INSERT INTO cms_views(machine_name,label,description,enabled,config_json) VALUES(?,?,?,?,?)')->execute([$data['machine_name'],$data['label'],$data['description'],$data['enabled'],$json]);}
            redirect('admin/views.php?saved=1');
        }catch(InvalidArgumentException $error){
            $errorMessage=$error->getMessage();
            // Keep submitted selections on validation failure; render only known controls.
            $config=array_replace(view_default_config(),$raw);
        }catch(PDOException $error){
            if((int)($error->errorInfo[1]??0)===1062){$errorMessage='Такое системное имя уже существует.';}else{throw $error;}
        }
    }
    $cols=is_array($config['columns']??null)?$config['columns']:[];
    $selectedTypes=is_array($config['types']??null)?array_map(fn($v)=>is_scalar($v)?(string)$v:'',$config['types']):[];
    $filters=is_array($config['filters']??null)?$config['filters']:[];
    $conditions=is_array($config['conditions']??null)?array_values($config['conditions']):[];
    $metadata=[];
    foreach($catalog as $key=>$field){
        $ops=view_operators($field['kind']);
        if(!$ops){continue;}
        $metadata[$key]=['kind'=>$field['kind'],'operators'=>$ops,'options'=>$field['kind']==='boolean'?[['value'=>'0','label'=>'Нет'],['value'=>'1','label'=>'Да']]:($field['options']??[])];
    }
}catch(Throwable $error){unavailable($error);}
page_start($id?'Редактирование массива':'Новый массив',true);
?>
<p><a href="<?= e(url('admin/views.php')) ?>">Массивы данных</a></p><h1><?= $id?'Редактирование массива':'Новый массив' ?></h1>
<?php if($warning): ?><p class="notice"><?= e($warning) ?></p><?php endif; ?>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post" id="view-builder" data-catalog="<?= e(json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)) ?>">
<?= csrf_field() ?>
<section class="panel"><h2>1. Основные настройки</h2>
<p>Массив отбирает опубликованные материалы по условиям. Его можно открыть как страницу или вывести через блок; название используется и для страницы.</p><label for="label">Название массива (страницы)</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя (адрес)</label><input id="machine_name" name="machine_name" required maxlength="64" pattern="[a-z][a-z0-9_]{0,63}" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>><small>Например, books → view.php?name=books. После создания не меняется.</small>
<label for="description">Описание</label><textarea id="description" name="description" rows="3"><?= e($data['description']) ?></textarea>
<label class="checkbox-label"><input type="checkbox" name="enabled" value="1" <?= $data['enabled']?'checked':'' ?>> Доступно посетителям</label></section>
<section class="panel"><h2>2. Источник материалов</h2><p>Только опубликованные материалы. Если ни один тип не выбран, выводятся все типы.</p>
<?php foreach($types as $type): ?><label class="checkbox-label"><input type="checkbox" name="config[types][]" value="<?= e($type['id']) ?>" <?= in_array((string)$type['id'],$selectedTypes,true)?'checked':'' ?>> <?= e($type['label']) ?></label><?php endforeach; ?></section>
<section class="panel"><h2>3. Поля и порядок вывода</h2><p>Отметьте поля. Меньшее число в столбце «Порядок» — раньше. Скрытые поля недоступны.</p>
<div class="table-wrap"><table><thead><tr><th><input type="checkbox" data-check-table aria-label="Выбрать все поля"> Выводить</th><th>Поле</th><th>Порядок</th></tr></thead><tbody>
<?php $next=count($cols)*10+10;foreach($catalog as $key=>$field): $pos=array_search($key,$cols,true);$order=$pos!==false?($pos+1)*10:$next;$next=$pos!==false?$next:$next+10; ?>
<tr><td><input type="checkbox" aria-label="<?= e('Выводить '.$field['label']) ?>" name="config[columns][]" value="<?= e($key) ?>" <?= $pos!==false?'checked':'' ?>></td><td><?= e($field['label']) ?></td><td><input class="view-weight" aria-label="<?= e('Порядок '.$field['label']) ?>" type="number" min="-10000" max="10000" name="config[positions][<?= e($key) ?>]" value="<?= e($order) ?>"></td></tr>
<?php endforeach; ?></tbody></table></div></section>
<section class="panel"><h2>4. Постоянные условия отбора</h2><p>Все заданные условия выполняются одновременно (И). Пустые строки игнорируются. Например, год издания больше или равен 1900.</p>
<?php for($i=0;$i<8;$i++): $c=is_array($conditions[$i]??null)?$conditions[$i]:[];$fieldKey=view_string($c['field']??'');$op=view_string($c['op']??'');$value=view_string($c['value']??''); ?>
<div class="view-condition" data-condition>
<label>Поле <select data-field name="config[conditions][<?= $i ?>][field]"><option value="">— Без условия —</option><?php foreach($metadata as $key=>$meta): ?><option value="<?= e($key) ?>" <?= $fieldKey===$key?'selected':'' ?>><?= e($catalog[$key]['label']) ?></option><?php endforeach; ?><?php if($fieldKey!==''&&!isset($metadata[$fieldKey])): ?><option selected value="<?= e($fieldKey) ?>">Недоступное поле — выберите другое</option><?php endif; ?></select></label>
<label>Оператор <select data-operator name="config[conditions][<?= $i ?>][op]"><?php foreach(['contains'=>'Содержит','eq'=>'Равно','neq'=>'Не равно','gte'=>'Не меньше','lte'=>'Не больше','gt'=>'Больше','lt'=>'Меньше'] as $k=>$label): ?><option value="<?= e($k) ?>" <?= $op===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Значение <span data-value-holder><input data-value name="config[conditions][<?= $i ?>][value]" value="<?= e($value) ?>"></span></label>
</div><?php endfor; ?></section>
<section class="panel"><h2>5. Фильтры для посетителей</h2><p>Посетитель может уточнить выборку. Текст ищется по вхождению, числа, даты, варианты и термины — по точному совпадению.</p>
<div class="view-filter-options"><?php foreach($metadata as $key=>$meta): ?><label class="checkbox-label"><input type="checkbox" name="config[filters][]" value="<?= e($key) ?>" <?= in_array($key,$filters,true)?'checked':'' ?>> <?= e($catalog[$key]['label']) ?></label><?php endforeach; ?></div></section>
<section class="panel"><h2>6. Сортировка и формат</h2><div class="view-settings-grid">
<label>Сортировать по <select name="config[sort]"><?php foreach($catalog as $key=>$field): if(!view_sortable($field)){continue;} ?><option value="<?= e($key) ?>" <?= ($config['sort']??'')===$key?'selected':'' ?>><?= e($field['label']) ?></option><?php endforeach; ?></select></label>
<label>Направление <select name="config[direction]"><option value="asc" <?= ($config['direction']??'')==='asc'?'selected':'' ?>>По возрастанию</option><option value="desc" <?= ($config['direction']??'')==='desc'?'selected':'' ?>>По убыванию</option></select></label>
<label>Формат <select name="config[format]"><?php foreach(['list'=>'Список','table'=>'Таблица','cards'=>'Карточки'] as $k=>$label): ?><option value="<?= e($k) ?>" <?= ($config['format']??'')===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Материалов на странице <?php $pageSize=$config['page_size']??'all';$sizes=['all'=>'Все материалы','100'=>'100'];if((is_int($pageSize)||is_string($pageSize))&&ctype_digit((string)$pageSize)&&(int)$pageSize>=1&&(int)$pageSize<100){$sizes[(int)$pageSize]=(string)(int)$pageSize.' (прежняя настройка)';} ?><select name="config[page_size]"><?php foreach($sizes as $key=>$label): ?><option value="<?= e($key) ?>" <?= (string)$pageSize===(string)$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Максимальная длина анонса (символов; 0 — полностью)<input type="number" name="config[excerpt_length]" min="0" max="10000" value="<?= e((string)($config['excerpt_length']??360)) ?>" required></label>
<label>Сокращать анонс<select name="config[excerpt_mode]"><option value="words" <?= ($config['excerpt_mode']??'words')==='words'?'selected':'' ?>>По целым словам</option><option value="sentences" <?= ($config['excerpt_mode']??'words')==='sentences'?'selected':'' ?>>По предложениям, иначе по словам</option></select></label>
<input type="hidden" name="config[excerpt_ellipsis]" value="0"><label class="checkbox-label"><input type="checkbox" name="config[excerpt_ellipsis]" value="1" <?= !empty($config['excerpt_ellipsis']??true)?'checked':'' ?>> Добавлять многоточие к сокращённому анонсу</label>
</div><small>Действует для полей «Анонс» и «Текст (анонс)» в массиве и его блоках. Допустимы 0 или 20–10000 символов.</small></section>
<input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button>Сохранить массив</button><?php if($id): ?><a href="<?= e(url('admin/view-preview.php?id='.$id)) ?>">Предпросмотр сохранённых настроек</a><?php endif; ?><a href="<?= e(url('admin/views.php')) ?>">Отмена</a></div>
</form><script src="<?= e(url('assets/js/views.js')) ?>" defer></script><script src="<?= e(url('assets/js/bulk.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

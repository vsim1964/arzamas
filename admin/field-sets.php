<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_permission('manage_types');
if(!materials_ready()){redirect('admin/');}
$settings=site_settings();
$sets=field_sets($settings);
$catalog=common_field_catalog();
$types=array_column(content_types(),null,'id');
$target=material_id($_GET['type']??0);
$revision=field_set_revision();
$key=is_string($_GET['key']??null)?$_GET['key']:'';
if($key!==''&&!isset($sets[$key])){not_found();}
$editing=isset($_GET['new'])||$key!=='';
$set=$sets[$key]??['label'=>'','region'=>'material_sidebar','weight'=>10,'show_title'=>true,'fields'=>[],'types'=>[],'options'=>[]];
if(isset($_GET['export'])&&$key!==''){
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="field-set-'.$key.'.json"');
    echo field_set_export($set,$catalog,$types);exit;
}
if(isset($_GET['copy'])&&$key!==''){
    $key='';$set['label'].=' — копия';$set['types']=[];
}
if(isset($types[$target])){$set['types'][$target]??=['order'=>[],'omit'=>[]];}
$error='';
$promote=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $action=post_string('action');
        if($action==='import'){
            $file=$_FILES['bundle']??[];
            if(($file['error']??1)!==UPLOAD_ERR_OK||$file['size']>250000||!is_uploaded_file($file['tmp_name'])){
                throw new InvalidArgumentException('Выберите JSON до 250 КБ.');
            }
            $preview=field_set_import(file_get_contents($file['tmp_name']),$catalog,$types);
            $set=$preview;$editing=true;$key='';
        }else{
            if(post_string('complete')!=='1'||!hash_equals($revision,post_string('revision'))){
                throw new InvalidArgumentException('Форма передана не полностью или устарела. Откройте её заново.');
            }
            if($action==='delete'&&$key!==''&&post_string('confirm')==='1'){
                field_set_commit(database(),$key,null,[],$revision);
            }elseif(in_array($action,['save','preview'],true)){
                $set=['label'=>trim(post_string('label')),'region'=>post_string('region'),'weight'=>field_set_number(post_string('weight')),
                    'show_title'=>post_string('show_title')==='1','fields'=>[],'types'=>[],
                    'options'=>block_library_style_from_form($_POST['library_style_fields']??[])];
                foreach($catalog as $shared=>$entry){
                    if(isset($_POST['member'][$shared])){$set['fields'][$shared]=field_set_number($_POST['rank'][$shared]??null);}
                }
                foreach($types as $id=>$type){
                    if(!isset($_POST['attach'][$id])){continue;}
                    $change=['order'=>[],'omit'=>[]];
                    if(!isset($_POST['reset'][$id])){
                        foreach($set['fields'] as $shared=>$_){
                            if(isset($_POST['omit'][$id][$shared])){$change['omit'][$shared]=true;}
                            $rank=$_POST['order'][$id][$shared]??'';
                            if($rank!==''){$change['order'][$shared]=field_set_number($rank);}
                        }
                    }
                    $set['types'][$id]=$change;
                }
                foreach(field_registry_rows() as $f){
                    $id=(int)$f['id'];
                    if($id&&!field_shared_key($settings,$id)&&isset($_POST['promote'][$id])){$promote[$id]=(int)$f['weight'];}
                }
                if($action==='save'){
                    field_set_commit(database(),$key?:bin2hex(random_bytes(16)),$set,$promote,$revision);
                }else{
                    asort($set['fields'],SORT_NUMERIC);
                }
            }else{throw new InvalidArgumentException('Подтвердите удаление набора.');}
            if($action!=='preview'){redirect('admin/field-sets.php?saved=1');}
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    catch(Throwable $e){unavailable($e);}
}
page_start('Наборы полей',true);
?>
<p><a href="<?= e(url('admin/fields.php')) ?>">Поля</a> / <a href="<?= e(url('admin/field-sets.php')) ?>">Наборы полей</a></p>
<?php if($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if(!$editing): ?>
<div class="admin-header"><h1>Наборы полей</h1><a class="button" href="?new=1&amp;type=<?= $target ?>">Создать набор из выбранных полей</a></div>
<?php if(isset($_GET['saved'])): ?><p role="status">Изменения сохранены.</p><?php endif; ?>
<?php if(!$sets): ?><p>Создайте первый набор. Его можно подключить сразу к нескольким типам материалов.</p><?php endif; ?>
<?php foreach($sets as $k=>$item): ?>
<section class="panel"><h2><?= e($item['label']) ?></h2>
<p>Полей — <?= count($item['fields']) ?>. По умолчанию — <?= e(region_registry()[$item['region']]['label']) ?>.</p>
<p>Использование — <?php if(!$item['types']): ?>не подключён<?php endif; ?>
<?php foreach($item['types'] as $tid=>$change): if(isset($types[$tid])): ?>
<a href="<?= e(url(layout_target_url('material','type',$tid))) ?>"><?= e($types[$tid]['label']) ?> (<?= count($item['fields'])-count($change['omit']) ?>)</a>
<?php endif; endforeach; ?></p>
<div class="actions"><a class="button" href="?key=<?= $k ?>&amp;type=<?= $target ?>"><?= isset($types[$target])?'Настроить для типа «'.e($types[$target]['label']).'»':'Состав и подключения' ?></a>
<a href="?key=<?= $k ?>&amp;copy=1">Создать копию</a> <a href="?key=<?= $k ?>&amp;export=1">Экспорт JSON</a></div></section>
<?php endforeach; ?>
<form method="post" enctype="multipart/form-data" class="panel"><?= csrf_field() ?>
<h2>Импорт набора</h2><p>Сначала перенесите общие поля и типы. Перед сохранением можно изменить настройки.</p>
<input type="file" name="bundle" accept=".json" required><button name="action" value="import">Проверить JSON</button></form>
<?php else: ?>
<h1><?= $key?'Изменить набор':'Новый набор полей' ?></h1>
<form method="post" action="?<?= $key?'key='.$key:'new=1' ?>"><?= csrf_field() ?>
<input type="hidden" name="revision" value="<?= e($revision) ?>">
<section class="panel"><label>Название набора<input name="label" maxlength="150" required value="<?= e($set['label']) ?>"></label>
<label class="checkbox-label"><input type="checkbox" name="show_title" value="1" <?= $set['show_title']?'checked':'' ?>> Показывать название читателю</label>
<label>Место по умолчанию<select name="region"><?php foreach(region_registry() as $code=>$r): ?><option value="<?= e($code) ?>" <?= $code===$set['region']?'selected':'' ?>><?= e($r['label']) ?></option><?php endforeach; ?></select></label>
<label>Порядок набора в регионе<input name="weight" type="number" min="-10000" max="10000" required value="<?= (int)$set['weight'] ?>"></label>
<details><summary>Оформление набора</summary><?php block_library_style_form($set['options']); ?></details></section>
<section class="panel"><h2>Состав набора</h2>
<p>Отметьте общие поля и задайте порядок. Меньшие числа идут первыми. <a href="<?= e(url('admin/common-field.php')) ?>">Создать общее поле</a></p>
<table><thead><tr><th>Включить</th><th>Системное имя</th><th>Порядок</th></tr></thead><tbody>
<?php foreach($set['fields']+$catalog as $shared=>$_): if(!isset($catalog[$shared])){continue;} $d=$catalog[$shared]['definition']; ?>
<tr><td><label><input type="checkbox" name="member[<?= $shared ?>]" <?= isset($set['fields'][$shared])?'checked':'' ?>> <?= e($d['label']) ?></label></td><td><?= e($d['machine_name']) ?></td>
<td><input type="number" min="-10000" max="10000" aria-label="Порядок поля <?= e($d['label']) ?>" name="rank[<?= $shared ?>]" value="<?= (int)($set['fields'][$shared]??$d['weight']) ?>"></td></tr>
<?php endforeach; ?></tbody></table>
<details><summary>Включить существующие поля отдельных типов</summary>
<p>При сохранении отмеченные поля станут общими. Их значения и идентификаторы сохранятся. Порядок можно изменить после сохранения.</p>
<?php foreach(field_registry_rows() as $f): $id=(int)$f['id'];if(!$id||field_shared_key($settings,$id)){continue;} ?>
<label class="checkbox-label"><input type="checkbox" name="promote[<?= $id ?>]" <?= isset($promote[$id])?'checked':'' ?>> <?= e($f['type_label'].' — '.$f['label'].' ('.$f['machine_name'].')') ?></label>
<?php endforeach; ?></details></section>
<section class="panel"><h2>Подключение к типам материалов</h2>
<button name="action" value="preview" formnovalidate>Обновить список для настройки исключений</button>
<p>Кнопка применяет выбор общих полей к форме без сохранения.</p>
<p>Для отключения снимите отметку у типа. Заранее подключённые поля останутся самостоятельными. Пустой порядок означает наследование.</p>
<?php foreach($types as $tid=>$type): $change=$set['types'][$tid]??null; ?>
<label class="checkbox-label"><input type="checkbox" name="attach[<?= $tid ?>]" <?= $change?'checked':'' ?>> <?= e($type['label']) ?></label>
<?php if($set['fields']): ?><details><summary>Исключения и порядок для типа «<?= e($type['label']) ?>»</summary>
<label class="checkbox-label"><input type="checkbox" name="reset[<?= $tid ?>]"> Вернуть наследование состава и порядка</label>
<table><tr><th>Поле</th><th>Исключить из набора</th><th>Особый порядок</th></tr>
<?php foreach($set['fields'] as $shared=>$weight): if(!isset($catalog[$shared])){continue;} $label=$catalog[$shared]['definition']['label']; ?>
<tr><td><?= e($label) ?></td><td><input aria-label="Исключить <?= e($label) ?>" type="checkbox" name="omit[<?= $tid ?>][<?= $shared ?>]" <?= isset($change['omit'][$shared])?'checked':'' ?>></td>
<td><input type="number" min="-10000" max="10000" aria-label="Порядок <?= e($label) ?>" name="order[<?= $tid ?>][<?= $shared ?>]" placeholder="<?= (int)$weight ?>" value="<?= e((string)($change['order'][$shared]??'')) ?>"></td></tr>
<?php endforeach; ?></table></details><?php endif; ?>
<?php endforeach; ?><p>Для полей, преобразованных из полей типа, исключения доступны после сохранения. Место и оформление меняются в компоновке типа или статьи.</p></section>
<input type="hidden" name="complete" value="1">
<button name="action" value="save">Сохранить набор</button>
<?php if($key): ?><details><summary>Удалить набор</summary><label class="checkbox-label"><input type="checkbox" name="confirm" value="1"> Удалить набор и отключить созданные им подключения, сохранив поля и значения</label>
<button name="action" value="delete" formnovalidate>Удалить набор</button></details><?php endif; ?>
</form>
<?php endif; page_end(); ?>

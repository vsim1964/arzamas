<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_types');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['type']??'');$type=content_type($id);if(!$type){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{field_shared_attach(database(),material_id(post_string('source')),$id);redirect('admin/type-fields.php?id='.$id.'&saved=1');}
  catch(InvalidArgumentException $e){$errorMessage=$e->getMessage();}
 }
 $existing=array_column(content_fields($id),'machine_name');$settings=site_settings();$seen=[];$fields=[];
 foreach(field_registry_rows() as $f){
  if(!$f['id']||in_array($f['machine_name'],$existing,true)){continue;}
  $key=field_shared_key($settings,(int)$f['id']);
  if($key!==''&&isset($seen[$key])){continue;}
  if($key!==''){$seen[$key]=true;}$fields[]=$f;
 }
}catch(Throwable $error){unavailable($error);}
page_start('Подключение поля',true);
?>
<p><a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Поля: <?= e($type['label']) ?></a></p>
<section class="panel narrow"><h1>Подключить существующее поле</h1>
<p>Выберите поле другого типа. Оно появится в редакторе «<?= e($type['label']) ?>». Название и подсказка будут общими. Значения, обязательность, видимость и порядок останутся отдельными.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if(!$fields): ?><p>Нет подходящих полей.</p><?php else: ?>
<form method="post"><?= csrf_field() ?>
<label for="source">Поле</label><select id="source" name="source" required><option value="">— Выберите поле —</option>
<?php foreach($fields as $f): ?><option value="<?= e($f['id']) ?>"><?= e($f['label'].' — '.$f['type_label'].' ('.$f['machine_name'].')') ?></option><?php endforeach; ?>
</select><div class="form-actions"><button>Подключить</button><a href="<?= e(url('admin/type-fields.php?id='.$id)) ?>">Отмена</a></div></form><?php endif; ?>
</section><?php page_end(); ?>

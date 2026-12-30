<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=$id?menu_find($id):null;if(isset($_GET['id'])&&!$row){not_found();}
 $mode=$id?menu_mode(site_settings(),$id):'auto';
 $data=$row??['label'=>'','machine_name'=>'','region'=>'navigation','weight'=>10,'enabled'=>1,'show_title'=>0];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $action=post_string('action');
   if($action==='delete'){
    if(!$id){not_found();}$pdo=database();$pdo->beginTransaction();try{$pdo->prepare('DELETE FROM cms_menus WHERE id=?')->execute([$id]);$pdo->prepare('DELETE FROM cms_settings WHERE name=?')->execute(['menu_mode_'.$id]);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}redirect('admin/menus.php?saved=1');
   }
   $data=['label'=>trim(post_string('label')),'machine_name'=>$row['machine_name']??trim(post_string('machine_name')),'region'=>post_string('region'),'weight'=>post_string('weight'),'enabled'=>(int)(post_string('enabled')==='1'),'show_title'=>(int)(post_string('show_title')==='1')];
   if(!valid_label($data['label'])||!valid_machine_name($data['machine_name'])||!isset((block_regions()+['manual'=>'Только через блок'])[$data['region']])){throw new InvalidArgumentException('Проверьте название, системное имя и регион.');}
   $mode=isset($_POST['mode'])?post_string('mode'):$mode;if(!isset(menu_modes()[$mode])){throw new InvalidArgumentException('Выберите способ отображения.');}
   $data['weight']=site_weight($data['weight']);$pdo=database();$pdo->beginTransaction();try{
   if($id){$pdo->prepare('UPDATE cms_menus SET label=?,region=?,weight=?,enabled=?,show_title=? WHERE id=?')->execute([$data['label'],$data['region'],$data['weight'],$data['enabled'],$data['show_title'],$id]);}
   else{$pdo->prepare('INSERT INTO cms_menus(label,machine_name,region,weight,enabled,show_title) VALUES(?,?,?,?,?,?)')->execute(array_values($data));}
   $saved=$id?: (int)$pdo->lastInsertId();menu_mode_save($pdo,'menu_mode_'.$saved,$mode);$pdo->commit();}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
   redirect('admin/menus.php?saved=1');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(PDOException $e){$code=(int)($e->errorInfo[1]??0);if($code===1062){$error='Системное имя уже занято.';}elseif($code===1451){$error='Сначала удалите пункты меню.';}else{throw $e;}}
 }
}catch(Throwable $e){unavailable($e);}
page_start('Настройки меню',true);
?>
<p><a href="<?= e(url('admin/menus.php')) ?>">Меню</a></p><section class="panel"><h1><?= $id?'Настройки меню':'Новое меню' ?></h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?><label>Название<input name="label" required maxlength="160" value="<?= e($data['label']) ?>"></label><label>Системное имя<input name="machine_name" required value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>></label>
<label>Регион<select name="region"><?php foreach(block_regions()+['manual'=>'Только через блок'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $data['region']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>Способ отображения<select name="mode"><?php foreach(menu_modes() as $k=>$label): ?><option value="<?= e($k) ?>" <?= $mode===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label><p class="muted">Автоматически: в навигации — выпадающее, в боковых колонках — раскрывающееся, в других регионах — дерево. Способ вывода можно переопределить в блоке.</p>
<label>Порядок среди меню<input type="number" name="weight" required min="-10000" max="10000" value="<?= e($data['weight']) ?>"></label>
<label class="checkbox-label"><input type="checkbox" name="enabled" value="1" <?= $data['enabled']?'checked':'' ?>> Включено</label><label class="checkbox-label"><input type="checkbox" name="show_title" value="1" <?= $data['show_title']?'checked':'' ?>> Показывать название</label><button name="action" value="save">Сохранить</button></form>
<?php if($id): ?><form method="post" class="form-actions"><?= csrf_field() ?><button class="danger" name="action" value="delete">Удалить пустое меню</button></form><?php endif; ?></section><?php page_end(); ?>

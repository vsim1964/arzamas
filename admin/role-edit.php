<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['id']??'');$row=$id?role_find($id):null;if(isset($_GET['id'])&&!$row){not_found();}
 $types=content_types();$data=$row??['machine_name'=>'','label'=>'','description'=>''];$grants=$id?role_grants($id):['global'=>[],'types'=>[]];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();$data=['machine_name'=>$row['machine_name']??trim(post_string('machine_name')),'label'=>trim(post_string('label')),'description'=>post_string('description')];
  try{
   if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью. Проверьте max_input_vars.');}
   $grants=normalize_grants($_POST['global']??[],$_POST['types']??[],array_map('intval',array_column($types,'id')));
   role_save($id,$data['machine_name'],$data['label'],$data['description'],$grants);redirect('admin/roles.php?saved=1');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}
  catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1062){$error='Системное имя роли уже занято.';}else{throw $e;}}
 }
}catch(Throwable $e){unavailable($e);}
page_start('Настройка роли',true);
?>
<p><a href="<?= e(url('admin/roles.php')) ?>">Роли</a></p><h1><?= $id?'Настройка роли':'Новая роль' ?></h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<section class="panel"><h2>Основные параметры</h2>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required pattern="[a-z][a-z0-9_]{0,63}" maxlength="64" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>>
<label for="description">Описание</label><textarea id="description" name="description" rows="3"><?= e($data['description']) ?></textarea></section>
<section class="panel"><h2>Управление структурой сайта</h2><?php foreach(system_permissions() as $key=>$label): ?><label class="checkbox-label"><input type="checkbox" name="global[]" value="<?= e($key) ?>" <?= in_array($key,$grants['global'],true)?'checked':'' ?>> <?= e($label) ?></label><?php endforeach; ?><p class="muted">Предоставляйте эти полномочия только доверенным пользователям. Управление пользователями, ролями и обновлением базы доступно исключительно защищённому администратору.</p></section>
<section class="panel"><h2>Разрешения на материалы</h2><p>Глобальное разрешение действует для всех типов. Чтобы ограничить действие конкретным типом, снимите глобальное разрешение и отметьте нужные столбцы. Права всех назначенных ролей объединяются; запреты не переопределяют разрешения.</p>
<div class="table-wrap"><table><thead><tr><th>Действие <input type="checkbox" data-check-table aria-label="Выбрать все разрешения в таблице"></th><th>Все типы</th><?php foreach($types as $type): ?><th><?= e($type['label']) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach(content_permissions() as $perm=>$label): ?><tr><th><?= e($label) ?></th><td><input aria-label="<?= e($label.' — все типы') ?>" type="checkbox" name="global[]" value="<?= e($perm) ?>" <?= in_array($perm,$grants['global'],true)?'checked':'' ?>></td><?php foreach($types as $type): ?><td><input type="checkbox" aria-label="<?= e($label.' — '.$type['label']) ?>" name="types[<?= e($type['id']) ?>][]" value="<?= e($perm) ?>" <?= in_array($perm,$grants['types'][(int)$type['id']]??[],true)?'checked':'' ?>></td><?php endforeach; ?></tr><?php endforeach; ?>
</tbody></table></div><small>Разрешение на публикацию не заменяет разрешение на создание или редактирование. Для изменения уже опубликованного материала нужны оба полномочия. Право на просмотр черновика не даёт право изменять его.</small></section>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button>Сохранить роль</button><a href="<?= e(url('admin/roles.php')) ?>">Отмена</a></div></form><script src="<?= e(url('assets/js/bulk.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

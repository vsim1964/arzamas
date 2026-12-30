<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
 require_admin();if(!materials_ready()){redirect('admin/');}
 $mid=material_id($_GET['menu']??'');$menu=menu_find($mid);if(!$menu){not_found();}
 $items=menu_items($mid);$id=material_id($_GET['item']??'');$row=null;foreach($items as $item){if((int)$item['id']===$id){$row=$item;break;}}
 if($id&&!$row){not_found();}
 $initialParent=material_id($_GET['parent']??'');if(!menu_valid_parent($items,0,$initialParent)){$initialParent=0;}
 $data=$row??['label'=>'','target_kind'=>'home','target_id'=>0,'external_url'=>'','parent_id'=>$initialParent?:null,'weight'=>10,'enabled'=>1];
 $options=site_target_options();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $pdo=database();$pdo->beginTransaction();
   try{
    $lock=$pdo->prepare('SELECT id FROM cms_menus WHERE id=? FOR UPDATE');$lock->execute([$mid]);if(!$lock->fetchColumn()){throw new InvalidArgumentException('Меню удалено.');}
    $action=post_string('action');
    if($action==='move'){
     $current=menu_items($mid);if(!hash_equals(menu_revision($current),post_string('revision'))){throw new InvalidArgumentException('Меню изменилось. Обновите страницу.');}
     $plan=menu_move_plan($current,material_id(post_string('move_id')),material_id(post_string('drop_id')),post_string('position'));
     $q=$pdo->prepare('UPDATE cms_menu_items SET parent_id=?,weight=? WHERE id=? AND menu_id=?');foreach($plan as $itemId=>$change){$q->execute([$change['parent_id'],$change['weight'],$itemId,$mid]);}
    }elseif($action==='delete'){
     if(!$id){throw new InvalidArgumentException('Пункт не найден.');}
     $pdo->prepare('DELETE FROM cms_menu_items WHERE id=? AND menu_id=?')->execute([$id,$mid]);
    }else{
     $data=['label'=>trim(post_string('label')),'target_kind'=>post_string('kind'),'target_id'=>material_id(post_string('target_id')),'external_url'=>trim(post_string('external_url')),'parent_id'=>material_id(post_string('parent_id'))?:null,'weight'=>post_string('weight'),'enabled'=>(int)(post_string('enabled')==='1')];
     $kind=$data['target_kind'];
     if(!isset(menu_item_kinds()[$kind])||!valid_label($data['label'])){throw new InvalidArgumentException('Проверьте название и цель ссылки.');}
     if(!isset($options[$kind])){$data['target_id']=0;}
     if($kind!=='external'){$data['external_url']='';}
     if($kind!=='heading'&&site_target_path($kind,$data['target_id'],$data['external_url'])===null){throw new InvalidArgumentException('Выберите доступную страницу или корректный HTTP(S)-адрес.');}
     menu_validate_reparent(menu_items($mid),$id,(int)$data['parent_id']);
     $data['weight']=site_weight($data['weight']);$values=array_values($data);
     if($id){$pdo->prepare('UPDATE cms_menu_items SET label=?,target_kind=?,target_id=?,external_url=?,parent_id=?,weight=?,enabled=? WHERE id=? AND menu_id=?')->execute(array_merge($values,[$id,$mid]));}
     else{$pdo->prepare('INSERT INTO cms_menu_items(label,target_kind,target_id,external_url,parent_id,weight,enabled,menu_id) VALUES(?,?,?,?,?,?,?,?)')->execute(array_merge($values,[$mid]));}
    }
    $pdo->commit();
   }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
   redirect('admin/menu-items.php?menu='.$mid.'&saved=1');
  }catch(InvalidArgumentException $e){$error=$e->getMessage();}catch(PDOException $e){if((int)($e->errorInfo[1]??0)===1451){$error='Сначала удалите дочерние пункты.';}else{throw $e;}}
 }
}catch(Throwable $e){unavailable($e);}
page_start('Пункты меню',true);
?>
<p><a href="<?= e(url('admin/menus.php')) ?>">Меню</a></p><h1><?= e($menu['label']) ?> — пункты</h1><?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?><?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<section class="panel" id="menu-item-form"><h2><?= $id?'Редактировать пункт':'Добавить пункт' ?></h2><form method="post" data-target-form><?= csrf_field() ?>
<label>Название<input name="label" required maxlength="160" value="<?= e($data['label']) ?>"></label><label>Цель ссылки<select name="kind" data-target-kind><?php foreach(menu_item_kinds() as $k=>$label): ?><option value="<?= e($k) ?>" <?= $data['target_kind']===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<?php render_target_select($options,(int)$data['target_id'],$data['target_kind']); ?>
<label data-external>Внешний адрес<input name="external_url" value="<?= e($data['external_url']) ?>" placeholder="https://example.org"></label>
<label>Родительский пункт<select name="parent_id"><option value="0">Верхний уровень</option><?php foreach(menu_flatten($items) as $item): if(!menu_valid_parent($items,$id,(int)$item['id'])){continue;} ?><option value="<?= e($item['id']) ?>" <?= (int)$data['parent_id']===(int)$item['id']?'selected':'' ?>><?= e(str_repeat('— ',max(0,$item['depth']-1)).$item['label'].' (№'.$item['id'].')') ?></option><?php endforeach; ?></select></label>
<label>Порядок<input type="number" name="weight" min="-10000" max="10000" required value="<?= e($data['weight']) ?>"></label><label class="checkbox-label"><input type="checkbox" name="enabled" value="1" <?= $data['enabled']?'checked':'' ?>> Включён</label><button>Сохранить</button> <?php if($id): ?><a href="<?= e(url('admin/menu-items.php?menu='.$mid)) ?>">Отмена</a><?php endif; ?></form>
<?php if($id): ?><form method="post" class="form-actions"><?= csrf_field() ?><button class="danger" name="action" value="delete">Удалить пункт</button></form><?php endif; ?></section>
<section class="panel"><h2>Дерево меню</h2>
<p>Перетащите ветку за маркер ⠿: верхняя часть строки — перед пунктом, середина — внутрь, нижняя — после. Для управления без перетаскивания используйте форму перемещения или настройку родителя и порядка.</p>
<?php $bulkForm=bulk_toolbar('menu_items',$mid); ?>
<label class="checkbox-label"><input type="checkbox" aria-label="Выбрать все пункты" data-bulk-all="<?= e($bulkForm) ?>"> Выбрать все пункты</label>
<div class="menu-admin-tree" data-menu-tree>
<div class="menu-root-drop" data-menu-root-drop>Перетащить сюда — в конец верхнего уровня</div>
<?php menu_render_admin_tree(menu_child_index($items),$mid,$bulkForm); ?>
</div>
<?php if(count(menu_flatten($items))!==count($items)): ?><p class="notice error">Некоторые пункты имеют повреждённые родительские связи. Исправьте структуру перед перемещением.</p><?php endif; ?>
<form method="post" id="menu-move-form"><?= csrf_field() ?>
<input type="hidden" name="action" value="move"><input type="hidden" name="revision" value="<?= e(menu_revision($items)) ?>">
<details><summary>Переместить пункт без перетаскивания</summary>
<label>Перемещаемый пункт<select name="move_id" required><option value="">— Выберите —</option><?php foreach(menu_flatten($items) as $item): ?><option value="<?= e($item['id']) ?>"><?= e(str_repeat('— ',max(0,$item['depth']-1)).$item['label']) ?></option><?php endforeach; ?></select></label>
<label>Положение<select name="position"><option value="before">Перед выбранным пунктом</option><option value="after">После выбранного пункта</option><option value="inside">Внутрь выбранного пункта</option><option value="root">В конец верхнего уровня</option></select></label>
<label>Относительно пункта<select name="drop_id"><option value="0">— Не требуется для верхнего уровня —</option><?php foreach(menu_flatten($items) as $item): ?><option value="<?= e($item['id']) ?>"><?= e(str_repeat('— ',max(0,$item['depth']-1)).$item['label']) ?></option><?php endforeach; ?></select></label>
<button type="submit">Переместить ветку</button></details></form></section>
<script src="<?= e(url('assets/js/site.js?v='.CMS_VERSION)) ?>" defer></script><script src="<?= e(url('assets/js/menu-admin.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

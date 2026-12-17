<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $vocabId=material_id($_GET['vocab']??'');$vocab=vocabulary($vocabId);if(!$vocab){not_found();}
 $id=material_id($_GET['id']??'');$row=$id?taxonomy_term($id):null;
 if(isset($_GET['id'])&&(!$row||(int)$row['vocabulary_id']!==$vocabId)){not_found();}
 $terms=vocabulary_terms($vocabId);
 $maxWeight=0;foreach($terms as $term){$maxWeight=max($maxWeight,(int)$term['weight']);}
 $data=['label'=>$row['label']??'','description'=>$row['description']??'','parent'=>(int)($row['parent_id']??0),'weight'=>$row['weight']??min(10000,$maxWeight+10)];
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $parentRaw=post_string('parent','0');
  $data=['label'=>trim(post_string('label')),'description'=>trim(post_string('description')),'parent'=>material_id($parentRaw),'weight'=>post_string('weight')];
  try{
   if($parentRaw!=='0'&&!$data['parent']){throw new InvalidArgumentException('Некорректный родительский термин.');}
   taxonomy_save_term($vocabId,$id,$data);redirect('admin/terms.php?vocab='.$vocabId.'&saved=1');
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Настройка термина',true);
?>
<p><a href="<?= e(url('admin/terms.php?vocab='.$vocabId)) ?>"><?= e($vocab['label']) ?></a></p><section class="panel narrow"><h1><?= $id?'Редактирование термина':'Новый термин' ?></h1>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="parent">Родительский термин</label><select id="parent" name="parent"><option value="0">Нет — верхний уровень</option>
<?php foreach(taxonomy_tree($terms) as $term): if(!valid_term_parent($terms,$id,(int)$term['id'])){continue;} ?><option value="<?= e($term['id']) ?>" <?= $data['parent']===(int)$term['id']?'selected':'' ?>><?= e(str_repeat('— ',min(20,$term['depth'])).$term['label']) ?></option><?php endforeach; ?></select>
<label for="description">Описание</label><textarea id="description" name="description" rows="4"><?= e($data['description']) ?></textarea>
<label for="weight">Порядок</label><input id="weight" name="weight" type="number" min="-10000" max="10000" required value="<?= e($data['weight']) ?>"><small>Меньшее число — выше среди терминов одного уровня. Предлагается следующий номер с шагом 10, можно изменить.</small>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/terms.php?vocab='.$vocabId)) ?>">Отмена</a></div></form></section><?php page_end(); ?>

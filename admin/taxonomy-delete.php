<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $vocabId=material_id($_GET['vocab']??'');$vocab=vocabulary($vocabId);if(!$vocab){not_found();}
 $termId=material_id($_GET['term']??'');$term=$termId?taxonomy_term($termId):null;
 if(isset($_GET['term'])&&(!$term||(int)$term['vocabulary_id']!==$vocabId)){not_found();}
 $back=$term?'admin/terms.php?vocab='.$vocabId:'admin/taxonomy.php';
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  try{
   $pdo=database();$pdo->beginTransaction();
   try{field_structure_lock($pdo);field_term_require_deletable($pdo,$vocabId,$termId);
   if($term){database()->prepare('DELETE FROM cms_terms WHERE id=? AND vocabulary_id=?')->execute([$termId,$vocabId]);}
   else{taxonomy_binding_delete_vocabulary_settings($pdo,$vocabId);database()->prepare('DELETE FROM cms_vocabularies WHERE id=?')->execute([$vocabId]);}
   $pdo->commit();}catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
   redirect($back.($term?'&':'?').'saved=1');
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}catch(PDOException $error){if((int)($error->errorInfo[1]??0)===1451){$errorMessage=$term?'Термин используется материалами или имеет дочерние термины.':'Словарь содержит термины, подключён к типам материалов или используется блоками.';}else{throw $error;}}
 }
}catch(Throwable $error){unavailable($error);}
page_start('Удаление',true);
?>
<section class="panel narrow"><h1>Удалить «<?= e($term['label']??$vocab['label']) ?>»?</h1><p>Удаление допускается только при отсутствии связанных данных.</p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?><div class="form-actions"><button class="danger">Удалить</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form></section><?php page_end(); ?>

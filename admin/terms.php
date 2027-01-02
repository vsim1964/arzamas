<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';$report='';
try{
 require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
 $id=material_id($_GET['vocab']??'');$vocab=vocabulary($id);if(!$vocab){not_found();}
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();try{
   $action=post_string('free_action');
   if(in_array($action,['approve','reject'],true)){$count=free_tag_decide($id,post_string('label'),$action==='approve');$report='Обработано заявок: '.$count;}
   elseif($action==='merge'){
    if(post_string('confirmed')!=='1'){throw new InvalidArgumentException('Подтвердите объединение терминов.');}
    // Changing array filters is an administrative operation, not an author privilege.
    if(!is_superadmin(current_user())){access_denied();}
    $count=free_tag_merge($id,material_id($_POST['source']??''),material_id($_POST['target']??''));$report='Объединено связей с материалами: '.$count;
   }else{throw new InvalidArgumentException('Неизвестное действие.');}
  }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
 }
 $terms=taxonomy_tree(vocabulary_terms($id));$requests=free_tag_requests($id);
 $mergeAllowed=is_superadmin(current_user())&&free_tag_eligible($id,$terms,taxonomy_dependency_rules(database()));
}catch(Throwable $error){unavailable($error);}
page_start('Термины словаря',true);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/taxonomy.php')) ?>">Таксономия</a></p><h1><?= e($vocab['label']) ?></h1><p><?= e($vocab['description']) ?></p></div><a class="button" href="<?= e(url('admin/term-edit.php?vocab='.$id)) ?>">Добавить термин</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Изменения сохранены.</p><?php endif; ?>
<p><a href="<?= e(url('vocabulary.php?id='.$id)) ?>">Публичная страница словаря</a></p>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($report): ?><p class="notice"><?= e($report) ?></p><?php endif; ?>
<?php if($requests): ?><section class="panel"><h2>Теги на утверждении</h2>
<?php foreach($requests as $request): ?><form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="label" value="<?= e($request['label']) ?>"><strong><?= e($request['label']) ?></strong> (<?= e($request['count']) ?>)
<button name="free_action" value="approve">Утвердить</button><button class="secondary" name="free_action" value="reject">Отклонить</button></form><?php endforeach; ?>
</section><?php endif; ?>
<?php if($mergeAllowed&&count($terms)>1): ?><section class="panel"><details><summary>Объединить термины</summary>
<p>Исходный термин удаляется; его связи с материалами, полями и условиями массивов переходят к выбранному термину.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="free_action" value="merge">
<label for="merge-source">Удаляемый термин</label><select id="merge-source" name="source" required><option value="">Выберите</option><?php foreach($terms as $term): ?><option value="<?= e($term['id']) ?>"><?= e($term['label']) ?> (№<?= e($term['id']) ?>)</option><?php endforeach; ?></select>
<label for="merge-target">Сохраняемый термин</label><select id="merge-target" name="target" required><option value="">Выберите</option><?php foreach($terms as $term): ?><option value="<?= e($term['id']) ?>"><?= e($term['label']) ?> (№<?= e($term['id']) ?>)</option><?php endforeach; ?></select>
<label class="checkbox-label"><input type="checkbox" name="confirmed" value="1" required> Подтверждаю перенос связей и удаление исходного термина</label>
<button>Объединить</button></form></details></section><?php endif; ?>
<section class="panel"><?php if(!$terms): ?><p>Терминов пока нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('terms',$id); ?><div class="table-wrap"><table><thead><tr><?php bulk_header($bulkForm); ?><th>Термин (иерархия)</th><th>Порядок</th><th>Действия</th></tr></thead><tbody>
<?php foreach($terms as $term): ?><tr><?php bulk_checkbox($bulkForm,(int)$term['id'],$term['label'],true); ?><td><?= e(str_repeat('— ',min(20,$term['depth'])).$term['label']) ?></td><td><?= e($term['weight']) ?></td><td class="actions"><a href="<?= e(url('admin/term-edit.php?vocab='.$id.'&id='.$term['id'])) ?>">Изменить</a><a href="<?= e(url('term.php?id='.$term['id'])) ?>">Открыть</a><?php if(is_superadmin(current_user())): ?><a href="<?= e(url('admin/materials-export.php?term='.$term['id'])) ?>">Экспорт материалов</a><?php endif; ?><a class="danger-link" href="<?= e(url('admin/taxonomy-delete.php?vocab='.$id.'&term='.$term['id'])) ?>">Удалить</a></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section><?php page_end(); ?>

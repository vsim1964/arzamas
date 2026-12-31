<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
try{
    $user=require_material_access();
    if(!materials_ready()){redirect('admin/');}
    $selectedTypes=managed_filter_ids($_GET['type']??[]);
    $selectedTerms=managed_filter_ids($_GET['term']??[]);
    $selectedStatuses=managed_filter_statuses($_GET['status']??[]);
    $size=is_string($_GET['size']??null)&&in_array($_GET['size'],['100','250','all'],true)?$_GET['size']:'100';
    $sort=managed_catalog_sort($_GET['sort']??null);
    $types=content_types();$vocabularies=vocabularies();$termGroups=[];
    foreach($vocabularies as $v){$termGroups[]=['id'=>$v['id'],'label'=>$v['label'],'terms'=>taxonomy_tree(vocabulary_terms((int)$v['id']))];}
    $catalog=managed_catalog($user,$selectedTypes,$selectedTerms,$selectedStatuses,max(1,material_id($_GET['page']??'1')),$size,$sort);
    $rows=$catalog['rows'];$page=$catalog['page'];
    $params=['type'=>$selectedTypes,'term'=>$selectedTerms,'status'=>$selectedStatuses,'size'=>$size,'sort'=>$sort];
    $returnQuery=http_build_query($params+['page'=>$page]);
    start_session();$statusNotice=$_SESSION['material_catalog_notice']??null;unset($_SESSION['material_catalog_notice']);
}catch(Throwable $error){unavailable($error);}
page_start('Управление материалами',true,['scope'=>'material_catalog']);
?>
<div class="admin-header"><div><p><a href="<?= e(url('admin/')) ?>">Управление</a> / Материалы</p><h1>Управление материалами</h1></div>
<div class="actions"><?php if(any_content_permission($user,'create')): ?><a href="<?= e(url('admin/material-create.php')) ?>">Создать материал</a><?php endif; ?><?php if(is_superadmin($user)): ?> <a href="<?= e(url('admin/materials-import.php')) ?>">Импорт JSON</a> <a href="<?= e(url('admin/materials-export.php')) ?>">Экспорт JSON</a><?php endif; ?></div></div>
<?php if(has_permission($user,'manage_types')): ?><p><a href="<?= e(url('admin/types.php')) ?>">Настроить типы и поля</a></p><?php endif; ?>
<?php if(is_array($statusNotice)): ?><p class="notice<?= !empty($statusNotice['error'])?' error':'' ?>" role="status"><?= e($statusNotice['message']) ?></p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="notice">Материал сохранён.</p><?php endif; ?>
<?php if(isset($_GET['deleted'])): ?><p class="notice">Материал удалён.</p><?php endif; ?>
<section class="panel managed-catalog">
<form method="get" class="managed-catalog-filters">
<details class="catalog-filter"<?= $selectedTypes?' open':'' ?>><summary>Типы материалов <span><?= e(count($selectedTypes)) ?></span></summary>
<div class="catalog-filter-options">
<?php foreach($types as $type): ?><label class="checkbox-label"><input type="checkbox" name="type[]" value="<?= e($type['id']) ?>"<?= in_array((int)$type['id'],$selectedTypes,true)?' checked':'' ?>> <?= e($type['label']) ?></label><?php endforeach; ?>
</div></details>
<details class="catalog-filter"<?= $selectedTerms?' open':'' ?>><summary>Термины <span><?= e(count($selectedTerms)) ?></span></summary>
<div class="catalog-filter-options"><input type="search" placeholder="Найти термин…" aria-label="Найти термин в фильтре" data-term-filter>
<?php foreach($termGroups as $group): ?><div class="catalog-term-group"><strong><?= e($group['label']) ?></strong>
<?php foreach($group['terms'] as $term): ?><label class="checkbox-label catalog-term-option" style="padding-left:<?= e(min(10,(int)$term['depth'])*12) ?>px"><input type="checkbox" name="term[]" value="<?= e($term['id']) ?>"<?= in_array((int)$term['id'],$selectedTerms,true)?' checked':'' ?>> <?= e($term['label']) ?></label><?php endforeach; ?>
</div><?php endforeach; ?>
</div></details>
<details class="catalog-filter"<?= $selectedStatuses?' open':'' ?>><summary>Статусы <span><?= e(count($selectedStatuses)) ?></span></summary>
<div class="catalog-filter-options">
<?php foreach(material_statuses() as $status=>$label): ?><label class="checkbox-label"><input type="checkbox" name="status[]" value="<?= e($status) ?>"<?= in_array($status,$selectedStatuses,true)?' checked':'' ?>> <?= e($label) ?></label><?php endforeach; ?>
</div></details>
<div class="catalog-size"><label for="size">На странице</label><select id="size" name="size"><?php foreach(['100'=>'100','250'=>'250','all'=>'Все'] as $key=>$label): ?><option value="<?= e($key) ?>"<?= $size===(string)$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="catalog-size"><label for="sort">Сортировка</label><select id="sort" name="sort"><?php foreach(managed_catalog_sorts() as $key=>$label): ?><option value="<?= e($key) ?>"<?= $sort===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="catalog-filter-actions"><button type="submit">Показать</button><a href="<?= e(url('admin/materials.php')) ?>">Сбросить</a></div>
</form>
<p class="muted catalog-count">Найдено: <?= e($catalog['total']) ?><?php if($rows): ?> · Показано <?= e($catalog['offset']+1) ?>–<?= e($catalog['offset']+count($rows)) ?><?php endif; ?></p>
<?php if(is_superadmin($user)&&$selectedTerms&&count($selectedTypes)<=1): ?>
<p><a href="<?= e(url('admin/materials-export.php?'.http_build_query(['term'=>$selectedTerms]+($selectedTypes?['type'=>$selectedTypes[0]]:[])))) ?>">Экспорт по выбранным терминам<?= $selectedTypes?' и типу':'' ?></a> <small>Все страницы и статусы; дочерние термины можно включить в форме экспорта.</small></p>
<?php elseif(is_superadmin($user)&&!$selectedTerms&&count($selectedTypes)===1): ?>
<p><a href="<?= e(url('admin/materials-export.php?type='.$selectedTypes[0])) ?>">Экспорт всех материалов выбранного типа</a></p>
<?php endif; ?>
<?php if(!$rows): ?><p>Материалов нет.</p><?php else: ?>
<?php $bulkForm=bulk_toolbar('materials',0); ?>
<?php if(is_superadmin($user)): ?>
<form class="bulk-toolbar" method="post" action="<?= e(url('admin/materials-export.php')) ?>" data-selected-export="<?= e($bulkForm) ?>">
<?= csrf_field() ?><input type="hidden" name="scope" value="selected"><input type="hidden" name="stage" value="preview"><input type="hidden" name="ids" value="[]">
<button type="submit" disabled>Экспорт выбранных (JSON / ZIP)</button><span data-export-count aria-live="polite">Выбрано: 0</span><small>Отметьте один или несколько материалов.</small>
</form>
<details class="panel"><summary>Изменить тип выделенных материалов</summary>
<form method="post" action="<?= e(url('admin/materials-type-change.php')) ?>" data-selected-export="<?= e($bulkForm) ?>" data-selection-limit="250">
<?= csrf_field() ?><input type="hidden" name="ids" value="[]">
<label for="conversion-target">Новый тип</label>
<select id="conversion-target" name="target" required><option value="">— Выберите тип —</option>
<?php foreach($types as $type): ?><option value="<?= (int)$type['id'] ?>"><?= e($type['label']) ?></option><?php endforeach; ?>
</select>
<p data-export-count aria-live="polite">Выбрано: 0</p><p>До 250 материалов за одну операцию.</p>
<button type="submit" disabled>Проверить преобразование</button>
</form></details>
<?php endif; ?>
<div class="table-wrap"><table class="managed-catalog-table"><thead><tr><?php bulk_header($bulkForm); ?><th>№</th><th>Заголовок материала</th><th>Тип материала</th><th>Термины материала</th><th>Статус</th><th>Создан</th><th>Действия</th></tr></thead><tbody>
<?php foreach($rows as $index=>$row): $id=(int)$row['id'];$canRead=material_can_read($user,$row,(int)$row['type_id']); ?>
<tr id="material-<?= e($id) ?>"><?php bulk_checkbox($bulkForm,$id,$row['title'],is_superadmin($user)||material_permission($user,'edit',$row,(int)$row['type_id'])||material_permission($user,'delete',$row,(int)$row['type_id'])||material_has_status_action($user,$row,(int)$row['type_id'])); ?>
<td class="catalog-number"><?= e($catalog['offset']+$index+1) ?></td>
<td><?php if($canRead): ?><a class="catalog-title" href="<?= e(url(material_display_path($id,$row['status']))) ?>"><?= e($row['title']) ?></a><?php else: ?><?= e($row['title']) ?><?php endif; ?></td>
<td><?= e($row['type_label']) ?></td>
<td class="catalog-terms"><?php $groups=[];foreach($catalog['terms'][$id]??[] as $term){$vid=(int)$term['vocabulary_id'];$groups[$vid]['label']=$term['vocabulary_label'];$groups[$vid]['terms'][]=$term;}
if(!$groups): ?><span class="muted">—</span><?php else: foreach($groups as $group): ?><div><strong><?= e($group['label']) ?>:</strong> <?php foreach($group['terms'] as $j=>$term): ?><?= $j?', ':'' ?><a href="<?= e(url('admin/materials.php?'.http_build_query(array_replace($params,['term'=>[(int)$term['id']]])))) ?>"><?= e($term['label']) ?></a><?php endforeach; ?></div><?php endforeach; endif; ?></td>
<td><span class="status <?= e($row['status']) ?>"><?= e(material_statuses()[$row['status']]??$row['status']) ?></span></td>
<td><time datetime="<?= e(str_replace(" ","T",$row['created_at'])) ?>"><?= e(date("d.m.Y H:i",strtotime($row['created_at']))) ?></time></td>
<td class="actions"><?php render_material_actions($user,$row,(int)$row['type_id'],false,$returnQuery); ?><?php if(is_superadmin($user)): ?><a href="<?= e(url('admin/material-key.php?id='.$id)) ?>">Системное имя</a> <a href="<?= e(url('admin/materials-export.php?id='.$id)) ?>">Экспорт JSON</a><?php endif; ?><?php if(material_permission($user,'delete',$row,(int)$row['type_id'])): ?><a class="danger-link" href="<?= e(url('admin/material-delete.php?id='.$id)) ?>">Удалить</a><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if(count($rows)>5000): ?><p class="muted">За одну массовую операцию можно обработать до 5000 материалов. Уточните фильтры или выберите часть строк.</p><?php endif; ?>
<?php endif; ?>
<?php if($catalog['pages']>1): ?><div class="pagination"><?php if($page>1): ?><a href="<?= e(url('admin/materials.php?'.http_build_query($params+['page'=>$page-1]))) ?>">Назад</a><?php endif; ?><span>Страница <?= e($page) ?> из <?= e($catalog['pages']) ?></span><?php if($page<$catalog['pages']): ?><a href="<?= e(url('admin/materials.php?'.http_build_query($params+['page'=>$page+1]))) ?>">Далее</a><?php endif; ?></div><?php endif; ?>
</section>
<script src="<?= e(url('assets/js/material-catalog.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

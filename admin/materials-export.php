<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
$error='';$scope='all';$selected=[];$terms=[];$children=false;$type=0;$mode='none';$base='';$search='';$preview=null;
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $pdo=database();$base=seo_configured_base(site_settings());
    $scopes=['all'=>'Все материалы сайта','type'=>'Все материалы выбранного типа','term'=>'По терминам словаря','one'=>'Один материал','selected'=>'Выбранные материалы'];
    try{
        if($_SERVER['REQUEST_METHOD']==='POST'){
            verify_csrf();
            $scope=post_string('scope');$mode=post_string('mode','none');$base=post_string('base',$base);
            $rawType=$_POST['type']??'';$type=material_id($rawType);
            if(in_array($scope,['type','term'],true)&&!$type&&!in_array($rawType,['',0,'0'],true)){throw new InvalidArgumentException('Некорректный тип материала.');}
            $children=post_string('children')==='1';$search=post_string('q');
            $ui=post_string('selection_ui');$stage=post_string('stage',$ui===''?'download':'');
            if(!isset($scopes[$scope])||!in_array($stage,['search','preview','download'],true)){throw new InvalidArgumentException('Выберите область экспорта.');}
            if($ui!==''){
                if(!in_array($ui,['form','json'],true)||post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью. Повторите выбор; проверьте лимит max_input_vars PHP.');}
                $selected=$ui==='json'?material_export_json_ids(post_string('ids','[]')):material_export_id_list($_POST['material_ids']??[]);
                $terms=$ui==='json'?material_export_json_ids(post_string('term_ids','[]')):material_export_id_list($_POST['term']??[]);
            }else{
                // Compatibility with catalogue selection and former single-material POST.
                if($scope==='one'){$id=material_id($_POST['id']??'');$selected=$id?[$id]:[];}
                elseif($scope==='selected'){$selected=material_export_json_ids(post_string('ids','[]'));}
                elseif($scope==='term'){$terms=material_export_id_list($_POST['term']??[]);}
            }
            if($stage!=='search'){
                if($scope==='one'&&count($selected)!==1){throw new InvalidArgumentException('Выберите ровно один материал.');}
                if($scope==='type'&&!$type){throw new InvalidArgumentException('Выберите тип материала.');}
                $ids=in_array($scope,['one','selected'],true)?$selected:null;
                $filterType=in_array($scope,['type','term'],true)&&$type?$type:null;
                $filterTerms=$scope==='term'?$terms:null;
                if($stage==='preview'){
                    $preview=material_export_preview($pdo,$ids,$filterType,$filterTerms,$children);
                }else{
                    $base=seo_base($base);
                    $result=material_export($pdo,$ids,$filterType,$mode,$base,$filterTerms,$children);
                    $suffix=match($scope){'one'=>'-'.$selected[0],'type'=>'-type-'.$type,'term'=>'-terms','selected'=>'-selected',default=>''};
                    header('Cache-Control: no-store');
                    if($result['zip']!==null){
                        $path=$result['zip'];try{
                            header('Content-Type: application/zip');header('Content-Disposition: attachment; filename="arzamas-materials'.$suffix.'.zip"');
                            header('Content-Length: '.filesize($path));readfile($path);
                        }finally{@unlink($path);}
                    }else{
                        header('Content-Type: application/json; charset=UTF-8');header('Content-Disposition: attachment; filename="arzamas-materials'.$suffix.'.json"');
                        echo $result['json'];
                    }
                    exit;
                }
            }
        }else{
            if(isset($_GET['id'])){
                $id=material_id($_GET['id']);if(!$id||!material_find($id)){not_found();}
                $scope='one';$selected=[$id];$preview=material_export_preview($pdo,$selected,null);
            }elseif(isset($_GET['term'])){
                $scope='term';$raw=$_GET['term'];$terms=material_export_id_list(is_array($raw)?$raw:[$raw]);
                $rawType=$_GET['type']??'';$type=material_id($rawType);
                if(!$type&&!in_array($rawType,['',0,'0'],true)){throw new InvalidArgumentException('Некорректный тип материала.');}
                $preview=material_export_preview($pdo,null,$type?:null,$terms,false);
            }elseif(isset($_GET['type'])){
                $scope='type';$type=material_id($_GET['type']);
                if(!$type){throw new InvalidArgumentException('Выбранный тип материала не найден.');}
                $preview=material_export_preview($pdo,null,$type);
            }
        }
    }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    if(!isset($scopes[$scope])){$scope='all';}
    if(!in_array($mode,['none','links','zip'],true)){$mode='none';}
    $types=content_types();$vocabularies=vocabularies();$termGroups=[];
    foreach($vocabularies as $v){$termGroups[]=['id'=>(int)$v['id'],'label'=>$v['label'],'terms'=>taxonomy_tree(vocabulary_terms((int)$v['id']))];}
    try{$searchResult=material_export_search($pdo,$search,$selected);}
    catch(InvalidArgumentException $e){$error=$e->getMessage();$search='';$searchResult=material_export_search($pdo,'',$selected);}
    $selectedLookup=array_fill_keys($selected,true);$termLookup=array_fill_keys($terms,true);
    $shownMaterialIds=array_map('intval',array_column($searchResult['rows'],'id'));
    // Deleted selections must be visibly rejected, never silently converted to a broad export.
    if(array_diff($selected,$shownMaterialIds)){$error='Некоторые ранее выбранные материалы удалены. Отметьте нужные материалы заново.';$preview=null;}
    $shownTermIds=[];foreach($termGroups as $group){foreach($group['terms'] as $term){$shownTermIds[]=(int)$term['id'];}}
    if(array_diff($terms,$shownTermIds)){$error='Некоторые ранее выбранные термины удалены или отсутствуют в иерархии. Отметьте нужные термины заново.';$preview=null;}
}catch(Throwable $e){unavailable($e);}
page_start('Экспорт материалов',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a></p>
<section class="panel"><h1>Экспорт материалов</h1>
<?php if($error!==''): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" data-material-export>
<?= csrf_field() ?>
<input type="hidden" name="selection_ui" value="form"><input type="hidden" name="ids" value="[]"><input type="hidden" name="term_ids" value="[]">
<label for="scope">Какие материалы экспортировать</label>
<select id="scope" name="scope"><?php foreach($scopes as $value=>$label): ?><option value="<?= e($value) ?>"<?= $scope===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>

<section class="export-scope" data-export-scope="type term">
<label for="type">Тип материала</label><select id="type" name="type"><option value="">Все типы (для экспорта по терминам)</option>
<?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>"<?= $type===(int)$t['id']?' selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select>
</section>

<section class="export-scope" data-export-scope="term">
<h2>Термины словаря</h2>
<p class="muted">Материал включается, если ему назначен хотя бы один из выбранных терминов. При выборе типа включаются только материалы этого типа. Учитываются сохранённые назначения, в том числе скрытые или отключённые словари.</p>
<label for="export-vocab">Показать словарь</label><select id="export-vocab" data-export-vocab><option value="">Все словари</option>
<?php foreach($termGroups as $group): ?><option value="<?= e($group['id']) ?>"><?= e($group['label']) ?></option><?php endforeach; ?></select>
<label for="term-search">Найти термин</label><input id="term-search" type="search" data-export-term-search placeholder="Название термина…">
<p data-term-count aria-live="polite">Выбрано терминов: <?= e(count($terms)) ?></p>
<div class="catalog-filter-options export-choice-list">
<?php foreach($termGroups as $group): ?><div data-export-term-group="<?= e($group['id']) ?>"><strong><?= e($group['label']) ?></strong>
<?php foreach($group['terms'] as $term): $tid=(int)$term['id']; ?><label class="checkbox-label" data-export-term-row style="padding-left:<?= e(min(10,(int)$term['depth'])*12) ?>px"><input type="checkbox" name="term[]" value="<?= e($tid) ?>" data-export-term<?= isset($termLookup[$tid])?' checked':'' ?>> <?= e($term['label']) ?></label><?php endforeach; ?>
</div><?php endforeach; ?>
<?php if(!$termGroups): ?><p>Нет словарей.</p><?php endif; ?>
</div>
<label class="checkbox-label"><input type="checkbox" name="children" value="1"<?= $children?' checked':'' ?>> Включать дочерние термины всех уровней</label>
</section>

<section class="export-scope" data-export-scope="one selected">
<h2>Материалы</h2>
<label for="export-search">Поиск по заголовку или ID</label>
<div class="filterbar"><input id="export-search" name="q" type="search" maxlength="255" value="<?= e($search) ?>" placeholder="Название материала или ID"><button type="submit" name="stage" value="search" formnovalidate>Найти</button></div>
<p class="muted">Отметьте нужные материалы. При новом поиске ранее отмеченные материалы остаются в списке. В режиме одного материала отметьте только одну строку.</p>
<p data-material-count aria-live="polite">Выбрано материалов: <?= e(count($selected)) ?></p>
<div class="catalog-filter-options export-choice-list">
<?php foreach($searchResult['rows'] as $row): $mid=(int)$row['id']; ?><label class="checkbox-label"><input type="checkbox" name="material_ids[]" data-export-material value="<?= e($mid) ?>"<?= isset($selectedLookup[$mid])?' checked':'' ?>> <?= e($row['title']) ?> <span class="muted"> — <?= e($row['type_label']) ?>, <?= e(material_statuses()[$row['status']]??$row['status']) ?> · №<?= e($mid) ?></span></label><?php endforeach; ?>
<?php if(!$searchResult['rows']): ?><p>Материалов не найдено.</p><?php endif; ?>
</div>
<?php if($searchResult['more']): ?><p class="muted">Первые 100 результатов поиска и ранее выбранные материалы. Уточните заголовок или ID для остальных.</p><?php endif; ?>
</section>
<?php if($preview!==null): ?><section class="panel" data-export-preview>
<h2>Предварительная выборка</h2><p role="status"><strong>Найдено материалов: <?= e($preview['count']) ?></strong></p>
<?php if($preview['count']>MATERIAL_JSON_COUNT): ?><p class="notice error">За одну операцию можно экспортировать до <?= e(MATERIAL_JSON_COUNT) ?> материалов. Уточните выборку.</p><?php endif; ?>
<?php if($preview['rows']): ?><ul><?php foreach($preview['rows'] as $row): ?><li><?= e($row['title']) ?> <span class="muted">— <?= e($row['type_label']) ?>, №<?= e($row['id']) ?></span></li><?php endforeach; ?></ul><?php if($preview['count']>count($preview['rows'])): ?><p class="muted">Первые <?= e(count($preview['rows'])) ?> материалов; при скачивании будет экспортирована вся выборка.</p><?php endif; ?><?php endif; ?>
<p class="muted">При скачивании выборка проверяется заново.</p></section><?php endif; ?>
<h2>Формат файла</h2>
<p class="muted">Дополнительные поля-изображения переносятся целиком в полном ZIP. В JSON без изображений они пропускаются; в JSON со ссылками для публичных необязательных полей добавляются ссылки. Для обязательного изображения нужен полный ZIP.</p>
<?php require __DIR__.'/../modules/materials/export-options.php'; ?>
<div class="form-actions"><button type="submit" name="stage" value="preview" class="secondary" formnovalidate>Проверить выборку</button><button type="submit" name="stage" value="download">Скачать</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div>
<input type="hidden" name="form_complete" value="1">
</form></section>
<script src="<?= e(url('assets/js/material-export.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

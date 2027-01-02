<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
$errors = [];
try {
    $user = require_material_access();
    if (!materials_ready()) {
        redirect('admin/');
    }
    $id = material_id($_GET['id'] ?? '0');
    $row = $id ? material_find($id) : null;
    if (isset($_GET['id']) && !$row) {
        not_found();
    }
    $returnToPage=$id>0&&($_GET['return']??'')==='material';
    $returnPath=$returnToPage?material_display_path($id,$row['status']):'admin/materials.php';
    $data = $row ?: ['title'=>'','body'=>'','material_date'=>date('Y-m-d'),'status'=>'draft'];
    $alias=$id?material_alias($id):null;
    $oldImage = $row['image_name'] ?? null;
    $oldSidebar = material_sidebar_image($id);
    $record=$id?rich_record($id):null;
    $richHtml=$record['html']??null;
    $longread=$record['longread']??null;
    $longreadDraft=is_superadmin($user)?$longread:null;
    $longreadVersion=longread_version($longread);
    $longreadRemove=false;
    if($longread!==null&&class_exists('DOMDocument')){$data['body']=rich_plain($richHtml);}
    if (!$id && !isset($_GET['type'])) { redirect('admin/material-create.php'); }
    $type = $id ? content_type_for_material($id) : content_type(material_id($_GET['type'] ?? ''));
    if (!$type) { not_found(); }
    $typeId = (int)$type['id'];
    if($id?!material_permission($user,'edit',$row,$typeId):!has_permission($user,'create',$typeId)){access_denied();}
    $canPublish=has_permission($user,'publish',$typeId);
    $currentStatus=$row['status']??'draft';
    $statusOptions=[$currentStatus=>material_statuses()[$currentStatus]];
    if($id){foreach(material_status_targets($currentStatus) as $target=>$label){if(material_can_change_status($user,$row,$typeId,$target)){$statusOptions[$target]=material_statuses()[$target];}}}
    else{$statusOptions=material_creation_statuses($user,$typeId);$data['status']=array_key_first($statusOptions);}
    $allDefinitions = content_fields($typeId);
    $editorSettings=site_settings();
    $hiddenStandard=type_editor_hidden_standard($editorSettings,$typeId);
    $showSummary=!in_array('summary',$hiddenStandard,true);
    $showBody=!in_array('body',$hiddenStandard,true);
    $showImage=!in_array('image_name',$hiddenStandard,true);
    $showSidebar=!in_array('sidebar_image',$hiddenStandard,true);
    $definitions=editor_visible_fields($allDefinitions,$editorSettings);
    $fieldRevision=editor_form_revision($allDefinitions,$editorSettings,$typeId);
    $values = $id ? field_values($id) : [];
    $taxonomyVisible = type_taxonomy_editor_visible(site_settings(),$typeId);
    $groups = $taxonomyVisible ? taxonomy_editor_groups(taxonomy_groups($typeId),taxonomy_binding_settings(database()),$typeId,$editorSettings,taxonomy_dependency_rules(database())) : [];
    $taxonomyRevision=taxonomy_editor_revision($groups);
    $freePending=$id?free_tag_pending($editorSettings,$id):[];
    $freeInput=[];foreach($freePending as $vid=>$names){$freeInput[$vid]=implode("\n",$names);}
    $selectedTerms = $taxonomyVisible && $id ? material_term_ids($id) : [];
    $freeRevision=($freePending||array_filter($groups,static fn($g)=>isset($g['free_tags'])))?free_tag_revision($freePending,$id?material_term_ids($id):[]):'';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            $errors[] = 'Запрос слишком велик. Проверьте размер изображения и лимит post_max_size в PHP.';
        } else {
            verify_csrf();
            $data = [
                'title'=>trim(post_string('title')),
                'body'=>$showBody?post_string('body'):($row['body']??''),
                'summary'=>$showSummary?post_string('summary'):($row['summary']??''),
                'material_date'=>post_string('material_date'),
                'status'=>post_string('status'),
            ];
            if(!$canPublish&&$data['status']==='published'){access_denied();}
            if(!isset($statusOptions[$data['status']])){$errors[]='Недопустимый переход между статусами.';}
            if($showBody&&post_string('rich_mode')==='1'){
                try{
                    if(!is_string($_POST['rich_html']??null)){throw new InvalidArgumentException('Текст редактора не передан.');}
                    $richHtml=rich_clean($_POST['rich_html']);
                    $data['body']=rich_plain($richHtml);
                    $data['rich_html']=$richHtml;
                }catch(InvalidArgumentException $error){$errors[]=$error->getMessage();}
            }elseif($showBody&&$richHtml!==null){
                $errors[]='Для изменения форматированного материала нужен работающий визуальный редактор. Включите JavaScript и PHP DOM.';
            }
            if($showBody&&is_superadmin($user)&&post_string('longread_form')==='1'){
                $longreadRemove=post_string('longread_remove')==='1';
                // Preserve entered code on validation failure, but bound its size.
                $longreadDraft=['mode'=>post_string('longread_mode'),'source'=>strlen(post_string('longread_source'))<=LONGREAD_LIMIT?post_string('longread_source'):''];
                if($longreadDraft['source']===''&&$longread===null&&!$longreadRemove){$longreadDraft=null;}
                try{
                    $data['longread']=longread_submission($_POST,$longread);
                    $data['longread_version']=post_string('longread_version');
                    $longreadVersion=$data['longread_version'];
                }catch(InvalidArgumentException $error){$errors[]=$error->getMessage();}
            }
            $errors = array_merge($errors,validate_material($data));
            $data['taxonomy_editor']=post_string('taxonomy_editor');
            $data['free_tags']=$_POST['free_tags']??[];
            $data['free_revision']=post_string('free_revision');
            if(!hash_equals($freeRevision,$data['free_revision'])){$errors[]='Теги или заявки изменились в другом сеансе. Скопируйте правки и откройте редактор заново.';$freeRevision=$data['free_revision'];}
            try{free_tag_submission($groups,$data['free_tags'],$user);foreach($data['free_tags'] as $vid=>$value){$freeInput[$vid]=$value;}}catch(InvalidArgumentException $e){$errors[]=$e->getMessage();}
            $data['taxonomy_revision']=post_string('taxonomy_revision');
            if(!hash_equals($taxonomyRevision,$data['taxonomy_revision'])){$errors[]='Состав словарей изменился. Скопируйте правки и откройте редактор заново.';}
            try{type_taxonomy_editor_check($taxonomyVisible,$data['taxonomy_editor']);}
            catch(InvalidArgumentException $error){$errors[]=$error->getMessage();}
            if($definitions&&(field_sets($editorSettings,$typeId)||field_set_hidden($editorSettings,$id))){
                if(post_string('sets_complete')!=='1'||!is_array($_POST['set_visible']??[])){$errors[]='Форма набора полей неполна. Обновите страницу.';}
                else{$data['set_visible']=$_POST['set_visible']??[];}
            }
            $data['field_revision']=post_string('field_revision');
            if(!hash_equals($fieldRevision,$data['field_revision'])){$errors[]='Состав полей изменился. Скопируйте правки и откройте редактор заново.';$fieldRevision=$data['field_revision'];}
            [$values,$fieldErrors] = submitted_fields($definitions,$_POST['custom'] ?? [],$id);
            $errors = array_merge($errors,$fieldErrors);
            if(post_string('form_complete')!=='1'){
                $errors[]='Форма передана не полностью. Проверьте лимит max_input_vars в PHP.';
            }elseif($taxonomyVisible && $data['taxonomy_editor']==='1' && hash_equals($taxonomyRevision,$data['taxonomy_revision'])){
                try{$selectedTerms=validated_term_ids($groups,$_POST['terms']??[],false);taxonomy_editor_selection(taxonomy_groups($typeId),$groups,$id?material_term_ids($id):[],$selectedTerms);}
                catch(InvalidArgumentException $error){$errors[]=$error->getMessage();}
            }
            if (!$errors) {
                $newImage = null; $newSidebar = null; $mainReport=null; $sidebarReport=null;
                try {
                    $image=$oldImage;$optMain=false;
                    if($showImage){
                        $file = $_FILES['image'] ?? [];
                        $newImage = save_image(is_array($file) ? $file : [],post_string('image_original')==='1',$mainReport);
                        $optMain=$oldImage&&$newImage===null&&post_string('optimize_image')==='1'&&post_string('remove_image')!=='1';
                        if($optMain){$newImage=reoptimize_existing_image($oldImage,$mainReport);}
                        $image = $newImage ?? (post_string('remove_image') === '1' ? null : $oldImage);
                    }
                    // Only maintain previously saved legacy images. New materials use custom image fields.
                    if($showSidebar&&$oldSidebar){
                        $sidebarFile=$_FILES['sidebar_image']??[];
                        $newSidebar=save_image(is_array($sidebarFile)?$sidebarFile:[],post_string('sidebar_image_original')==='1',$sidebarReport);
                        $optSidebar=$newSidebar===null&&post_string('optimize_sidebar_image')==='1'&&post_string('remove_sidebar_image')!=='1';
                        if($optSidebar){$newSidebar=reoptimize_existing_image($oldSidebar,$sidebarReport);$data['keep_old_sidebar']=true;}
                        if($newSidebar!==null||post_string('remove_sidebar_image')==='1'){$data['sidebar_image']=$newSidebar;}
                    }
                    save_typed_material($id, $data, $image, (int) $user['id'], $typeId, $values, $selectedTerms);
                    if ($showImage && $oldImage !== $image && !$optMain) {
                        remove_image($oldImage);
                    }
                    image_report_flash(['Основное изображение'=>$mainReport,'Дополнительное изображение'=>$sidebarReport]);
                    redirect($returnToPage?material_display_path($id,$data['status']):'admin/materials.php?saved=1');
                } catch (InvalidArgumentException $error) {
                    remove_image($newImage); remove_image($newSidebar);
                    $errors[] = $error->getMessage();
                } catch (Throwable $error) {
                    remove_image($newImage); remove_image($newSidebar);
                    throw $error;
                }
            }
        }
    }
} catch (Throwable $error) {
    unavailable($error);
}
page_start($id ? 'Редактирование материала' : 'Новый материал', true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a> / <?= $id ? 'Редактирование' : 'Создание' ?></p>
<section class="panel">
<h1><?= $id ? 'Редактирование материала' : 'Новый материал' ?></h1><?php if($id&&is_superadmin($user)): ?><p><a href="<?= e(url(page_presentation_url('material','page',$id))) ?>">Индивидуальная компоновка</a> · <a class="button secondary" href="<?= e(url('admin/materials-export.php?id='.$id)) ?>" target="_blank" rel="noopener" title="Экспорт последней сохранённой версии материала">Экспорт JSON</a></p><?php endif; ?><p class="muted">Тип: <?= e($type['label']) ?><?php if($definitions): ?> · <a href="#additional-fields">Дополнительные поля (<?= count($definitions) ?>)</a><?php endif; ?><?php if(has_permission($user,'manage_types')): ?> · <a href="<?= e(url('admin/type-fields.php?id='.$typeId)) ?>">Настроить поля типа</a><?php endif; ?><?php if(!$id): ?> · <a href="<?= e(url('admin/material-create.php')) ?>">Выбрать другой</a><?php elseif(is_superadmin($user)): ?> · <a class="button secondary" href="<?= e(url('admin/material-type-change.php?id='.$id.($returnToPage?'&return=material':''))) ?>">Изменить тип материала</a><?php endif; ?></p>
<?php if(($_GET['type_changed']??'')==='1'): ?>
<p class="notice">Тип материала изменён. Прежние значения сохранены в архиве.</p>
<?php $conversionReport=$_SESSION['type_conversion_report']??null;
if(is_superadmin($user)&&is_array($conversionReport)&&$conversionReport['id']===$id):
    unset($_SESSION['type_conversion_report']);$report=$conversionReport['report']; ?>
<p>Входящих связей сохранено: <?= count($report['kept']) ?>. Удалено: <?= count($report['removed']) ?>.</p>
<?php render_type_conversion_incoming(array_merge($report['kept'],$report['removed']),true); endif; ?>
<?php endif; ?>
<?php foreach ($errors as $error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endforeach; ?>
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<label for="title">Заголовок</label><input id="title" name="title" required maxlength="255" value="<?= e($data['title']) ?>">
<?php if($alias!==null): ?><p class="muted">Адрес материала: <?= e(url($alias)) ?><?php if(is_superadmin($user)): ?> · <a href="<?= e(url('admin/site.php')) ?>">Изменить адрес</a><?php endif; ?></p><?php else: ?><small>Короткий адрес будет создан автоматически при сохранении.</small><?php endif; ?>
<?php if($showSummary): ?><label for="summary">Анонс</label><textarea id="summary" name="summary" rows="4" maxlength="5000"><?= e($data['summary']??'') ?></textarea><small>Краткое описание для списков материалов и поисковых систем. Если пусто, оно строится из текста.</small><?php endif; ?>
<?php if($showBody){render_rich_editor($data['body'],$richHtml,is_superadmin($user)); if(is_superadmin($user)){render_longread_editor($longreadDraft,$longreadVersion,$longreadRemove);}elseif($longread!==null){ ?><p class="muted">К материалу прикреплён интерактивный лонгрид. Изменить его может администратор.</p><?php }} ?>
<div class="fields"><div><label for="material_date">Дата публикации (задаётся редактором)</label><input id="material_date" name="material_date" type="date" required value="<?= e($data['material_date']) ?>"></div>
<div><label for="status">Статус</label><select id="status" name="status"><?php foreach($statusOptions as $status=>$label): ?><option value="<?= e($status) ?>" <?= $data['status']===$status?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div></div>
<?php if($showImage): ?><label for="image">Основное изображение</label><?php if($oldImage&&is_file(image_path($oldImage)??'')): ?><small>Текущий файл: <?= e((string)ceil(filesize(image_path($oldImage))/1024)) ?> КБ</small><?php endif; ?>
<?php if ($oldImage): ?><img class="image-preview" src="<?= e(url('image.php?id='.$id)) ?>" alt=""><label class="checkbox-label"><input type="checkbox" name="remove_image" value="1"> Удалить текущее изображение</label><label class="checkbox-label"><input type="checkbox" name="optimize_image" value="1"> Оптимизировать текущее изображение (прежний файл сохранить)</label><?php endif; ?>
<input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
<label class="checkbox-label"><input type="checkbox" name="image_original" value="1"> Загрузить обложку без оптимизации</label>
<small>JPEG, PNG, WebP, GIF; до 5 МБ, с учётом настроек PHP. Новое изображение заменяет прежнее. Автоматическая оптимизация применяется при загрузке нового файла.</small><?php endif; ?>
<?php if($showSidebar&&$oldSidebar): ?><details><summary>Прежнее дополнительное изображение</summary>
<?php if($oldSidebar): ?><img class="image-preview" src="<?= e(url('image.php?id='.$id.'&slot=sidebar')) ?>" alt=""><label class="checkbox-label"><input type="checkbox" name="remove_sidebar_image" value="1"> Удалить дополнительное изображение</label><label class="checkbox-label"><input type="checkbox" name="optimize_sidebar_image" value="1"> Оптимизировать текущее изображение (прежний файл сохранить)</label><?php endif; ?>
<label for="sidebar_image">Фото, портрет или обложка</label><input type="file" id="sidebar_image" name="sidebar_image" accept="image/jpeg,image/png,image/webp,image/gif">
<label class="checkbox-label"><input type="checkbox" name="sidebar_image_original" value="1"> Загрузить без оптимизации</label>
<small>Сохранено для совместимости. Для новых изображений добавьте поле типа «Изображение». Основное изображение не изменяется.</small></details><?php endif; ?>
<?php if($definitions): ?><h2 id="additional-fields" class="field-heading">Дополнительные поля</h2><?php field_set_editor($definitions,$values,$id,$typeId,$editorSettings); ?><?php endif; ?>
<?php if($taxonomyVisible){render_taxonomy_fields($groups,$selectedTerms,$user,$freeInput);} ?>
<input type="hidden" name="free_revision" value="<?= e($freeRevision) ?>">
<input type="hidden" name="taxonomy_revision" value="<?= e($taxonomyRevision) ?>">
<input type="hidden" name="taxonomy_editor" value="<?= $taxonomyVisible?'1':'0' ?>">
<input type="hidden" name="field_revision" value="<?= e($fieldRevision) ?>">
<input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url($returnPath)) ?>">Отмена</a></div>
</form>
</section>
<script src="<?= e(url('assets/js/references.js')) ?>" defer></script>
<script src="<?= e(url('assets/vendor/marked.js?v='.CMS_VERSION)) ?>" defer></script><script src="<?= e(url('assets/js/rich-editor.js?v='.CMS_VERSION)) ?>" defer></script><?php ?><script src="<?= e(url('assets/js/field-image.js?v='.CMS_VERSION)) ?>" defer></script><?php page_end(); ?>

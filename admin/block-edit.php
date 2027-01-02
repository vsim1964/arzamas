<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$errorMessage='';$newImage=null;
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $typeId=material_id($_GET['type']??'');$contextType=$typeId?content_type($typeId):null;
    if(isset($_GET['type'])&&!$contextType){not_found();}
    $back=$contextType?'admin/block-library.php?type='.$typeId:'admin/block-library.php';
    $id=material_id($_GET['id']??'');$row=$id?block_find($id):null;if(isset($_GET['id'])&&!$row){not_found();}
    $registry=block_registry();$views=views_list();$vocabs=vocabularies();$menus=menu_list();$publicFields=database()->query('SELECT f.id,f.label,t.label AS type_label FROM cms_content_fields f JOIN cms_content_types t ON t.id=f.type_id WHERE f.public_flag=1 AND '.field_enabled_sql().' ORDER BY t.label,f.weight,f.id')->fetchAll();
    $commonFields=common_field_catalog();
    $contextFields=$contextType?array_column(content_fields($typeId),null,'id'):[];
    $data=$row??block_definition_defaults();$libraryStyle=block_library_style(site_settings(),$id);$menuBlockMode=site_settings()['menu_block_mode_'.$id]??'inherit';
    if(!$row){$kind=$_GET['kind']??'';if(is_string($kind)&&isset($registry[$kind])){$data['kind']=$kind;$data['label']=$registry[$kind]['label'];$data['show_title']=(in_array($registry[$kind]['category'],['Системные','Источники страниц','Расширения'],true)||block_context_kind($kind)!==null?0:1);}}
    if(!$row&&$data['kind']==='material_field'){
        $fieldId=material_id($_GET['field_id']??'');
        foreach($publicFields as $f){if((int)$f['id']===$fieldId&&(!$contextType||isset($contextFields[$fieldId]))){$data['body']=(string)$fieldId;$data['label']=$f['label'];$data['show_title']=1;break;}}
    }
    if(!$row&&$data['kind']==='material_common_field'){
        $key=$_GET['common_key']??'';if(common_field_key($key)&&isset($commonFields[$key])){$data['body']=$key;$data['label']=$commonFields[$key]['definition']['label'];$data['show_title']=1;}
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        $raw=[];foreach(array_keys(block_definition_defaults()) as $key){$raw[$key]=post_string($key);}
        if(in_array($raw['kind'],['menu','menu_map'],true)){$raw['body']=post_string('menu_id');}
        elseif($raw['kind']==='material_fields'){$raw['body']=post_string('group_options');}
        elseif($raw['kind']==='material_common_field'){$raw['body']=post_string('common_key');}
        elseif($raw['kind']==='material_field'){$raw['body']=post_string('field_id');}
        elseif($raw['kind']==='taxonomy'){$raw['body']=post_string('taxonomy_format');}
        elseif($raw['kind']==='html'){$raw['body']=post_string('html_body');}
        elseif($raw['kind']==='site_footer'){$raw['body']=post_string('footer_body');}
        $data=array_replace($data,$raw);
        try{
            if(post_string('form_complete')!=='1'){throw new InvalidArgumentException('Форма передана не полностью.');}
            if($raw['kind']==='image_block'){
                $file=$_FILES['block_image']??[];$report=null;$newImage=save_image(is_array($file)?$file:[],post_string('block_image_original')==='1',$report);
                if($newImage===null&&($row['kind']??'')==='image_block'&&post_string('optimize_block_image')==='1'){$newImage=reoptimize_existing_image($row['body'],$report);}
                $raw['body']=$newImage??(($row['kind']??'')==='image_block'?$row['body']:'');
            }
            if(post_string('library_style_form')==='1'){$libraryStyle=block_library_style_from_form($_POST['library_style_fields']??null);}
            elseif(isset($_POST['library_style'])){$libraryStyle=block_library_style_normalize(post_string('library_style'));}
            $normalized=block_definition_normalize($raw,$views,$vocabs);
            $menuBlockMode=$normalized['kind']==='menu'?(isset($_POST['menu_block_mode'])?post_string('menu_block_mode'):$menuBlockMode):'inherit';
            if(!isset((['inherit'=>true]+menu_modes())[$menuBlockMode])){throw new InvalidArgumentException('Выберите способ отображения меню.');}
            if($contextType&&!$id&&!type_block_compatible($normalized,$contextFields)){throw new InvalidArgumentException('Выберите блок, совместимый с этим типом материала.');}
            if($id&&$row['kind']!==$normalized['kind']){
                foreach(blocks_list() as $placement){
                    if((int)$placement['id']===$id&&!block_context_scope_compatible($normalized['kind'],$placement['page_scope'])){
                        throw new InvalidArgumentException('Новый тип блока несовместим с существующим размещением. Сначала измените область видимости размещения.');
                    }
                }
            }
            $pdo=database();$pdo->beginTransaction();
            try{$saved=block_save($id,$normalized);block_library_style_save($pdo,$saved,$libraryStyle);menu_mode_save($pdo,'menu_block_mode_'.$saved,$menuBlockMode,true);$pdo->commit();}
            catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            image_report_flash(['Изображение блока'=>$report??null]);
            redirect($contextType
                ?(post_string('action')==='place'&&is_superadmin(current_user())?layout_target_url('material','type',$typeId).'&block='.$saved:$back.'&saved=1')
                :(post_string('action')==='place'?'admin/block-placement.php?block='.$saved:'admin/block-library.php?saved=1'));
        }catch(InvalidArgumentException $e){if($newImage){remove_image($newImage);}$errorMessage=$e->getMessage();}catch(Throwable $e){if($newImage){remove_image($newImage);}throw $e;}
    }
    $placements=$id?array_filter(blocks_list(),static fn($p)=>(int)$p['id']===$id):[];
}catch(Throwable $e){unavailable($e);}
page_start($id?'Настройка блока':'Новый блок',true);
?>
<p><a href="<?= e(url($back)) ?>"><?= $contextType?'Библиотека блоков: '.e($contextType['label']):'Библиотека блоков' ?></a></p><h1><?= $id?'Настройка блока':'Создание нового блока' ?></h1>
<?php if(!$id): ?><p class="notice">При сохранении будет создан новый блок. Для изменения существующего блока вернитесь в список и нажмите «Настроить».</p><?php endif; ?>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<?php if($contextType): ?><p class="notice">Блок хранится в общей библиотеке. Изменение существующего блока затронет все его размещения.</p><?php endif; ?>
<form method="post" enctype="multipart/form-data" id="block-editor"><?= csrf_field() ?>
<section class="panel"><h2>Содержимое блока</h2>
<label for="label">Название блока</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="kind">Тип блока</label><select name="kind" id="kind"><?php foreach(block_categories() as $category): ?><optgroup label="<?= e($category) ?>"><?php foreach($registry as $key=>$def): if($def['category']!==$category||($contextType&&!$id&&!block_context_scope_compatible($key,'material'))){continue;} ?><option value="<?= e($key) ?>"<?= $data['kind']===$key?' selected':'' ?>><?= e($def['label']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?></select>
<div data-block-kind="text"><label for="body">Текст</label><textarea id="body" name="body" rows="6"><?= e($data['kind']==='text'?$data['body']:'') ?></textarea><small>Обычный текст; HTML не исполняется.</small></div>
<div data-block-kind="html"><label for="html_body">HTML</label><textarea id="html_body" name="html_body" rows="10"><?= e($data['kind']==='html'?$data['body']:'') ?></textarea><small>Разрешены безопасные элементы форматирования и ссылки. Скрипты и формы удаляются. До 60 000 байт.</small></div>
<div data-block-kind="site_footer"><label for="footer_body">Содержимое подвала (необязательно)</label><textarea id="footer_body" name="footer_body" rows="7"><?= e($data['kind']==='site_footer'?$data['body']:'') ?></textarea><small>Без текста выводятся год и название сайта. Допустим безопасный HTML, {{year}} заменяется текущим годом.</small></div>
<div data-block-kind="image_block"><label for="block_image">Изображение блока</label><?php if($id&&($row['kind']??'')==='image_block'): ?><img class="image-preview" src="<?= e(url('block-image.php?id='.$id)) ?>" alt="Текущее изображение"><label class="checkbox-label"><input type="checkbox" name="optimize_block_image" value="1"> Оптимизировать текущее изображение (прежний файл сохранить)</label><?php endif; ?><input type="file" id="block_image" name="block_image" accept="image/png,image/jpeg,image/webp,image/gif"><label class="checkbox-label"><input type="checkbox" name="block_image_original" value="1"> Загрузить без оптимизации</label><small>Загруженное изображение доступно посетителям при включении блока. Старые файлы не удаляются автоматически.</small></div>
<div data-block-kind="view"><label for="view_id">Массив данных</label><select id="view_id" name="view_id"><option value="">— Выберите —</option><?php foreach($views as $view): ?><option value="<?= e($view['id']) ?>"<?= (int)$data['view_id']===(int)$view['id']?' selected':'' ?>><?= e($view['label']) ?></option><?php endforeach; ?></select><label for="item_limit">Число материалов (1–20)</label><input id="item_limit" name="item_limit" type="number" min="1" max="20" value="<?= e($data['item_limit']) ?>"></div>
<div data-block-kind="taxonomy"><label for="vocabulary_id">Словарь</label><select id="vocabulary_id" name="vocabulary_id"><option value="">— Выберите —</option><?php foreach($vocabs as $v): ?><option value="<?= e($v['id']) ?>"<?= (int)$data['vocabulary_id']===(int)$v['id']?' selected':'' ?>><?= e($v['label']) ?></option><?php endforeach; ?></select><label for="taxonomy_format">Формат вывода терминов</label><select id="taxonomy_format" name="taxonomy_format"><?php foreach(taxonomy_block_formats() as $key=>$label): ?><option value="<?= e($key) ?>"<?= taxonomy_block_format($data['body'])===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><small>В облаке размер тега зависит от числа опубликованных материалов; заявки на утверждение не выводятся.</small></div>
<div data-block-kind="material_toc"><p>Оглавление автоматически строится из заголовков H1–H6 основного текста текущего материала. Если заголовков нет, блок скрывается. Дочерние разделы раскрываются по нажатию на плюс.</p></div>
<div data-block-kind="material_fields">
<p>Выберите поля, порядок и подписи. Изменения в библиотеке затронут все размещения без собственной настройки.</p>
<?php block_options_editor('group_options',($data['kind']==='material_fields'&&is_array(json_decode($data['body'],true)))?json_decode($data['body'],true):[],true,true,showStyle:false); ?>
</div>
<div data-block-kind="material_common_field"><label for="common_key">Общее поле</label><select id="common_key" name="common_key"><option value="">— Выберите —</option><?php foreach($commonFields as $key=>$entry): ?><option value="<?= e($key) ?>" <?= $data['kind']==='material_common_field'&&$data['body']===$key?'selected':'' ?>><?= e($entry['definition']['label']) ?></option><?php endforeach; ?></select><small>Один блок для всех подключённых типов, в которых поле публично. При самостоятельном размещении поле автоматически исключается из группового и автоматического вывода.</small></div>
<div data-block-kind="material_field"><label for="field_id">Публичное поле</label><select id="field_id" name="field_id"><option value="">— Выберите —</option><?php foreach($publicFields as $f): if($contextType&&!$id&&!isset($contextFields[(int)$f['id']])){continue;} ?><option value="<?= e($f['id']) ?>"<?= $data['kind']==='material_field'&&(int)$data['body']===(int)$f['id']?' selected':'' ?>><?= e($f['type_label'].' — '.$f['label']) ?></option><?php endforeach; ?></select><small>Выводится только на материалах, которым принадлежит поле. Название блока и его показ можно настроить отдельно. Самостоятельное размещение имеет приоритет над группой и автоматическим выводом.</small></div>
<div data-block-kind="menu menu_map"><label for="menu_id">Меню</label><select id="menu_id" name="menu_id"><option value="">— Выберите —</option><?php foreach($menus as $m): ?><option value="<?= e($m['id']) ?>"<?= in_array($data['kind'],['menu','menu_map'],true)&&(int)$data['body']===(int)$m['id']?' selected':'' ?>><?= e($m['label']) ?></option><?php endforeach; ?></select><small>Чтобы выводить меню только через блок, выберите в настройках меню регион «Только через блок».</small></div>
<div data-block-kind="menu"><label for="menu_block_mode">Способ отображения в этом блоке</label><select id="menu_block_mode" name="menu_block_mode"><?php foreach(['inherit'=>'Как задано в меню']+menu_modes() as $k=>$label): ?><option value="<?= e($k) ?>" <?= $menuBlockMode===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<label class="checkbox-label"><input type="checkbox" name="enabled" value="1"<?= $data['enabled']?' checked':'' ?>> Блок включён во всех размещениях</label>
<label class="checkbox-label"><input type="checkbox" name="show_title" value="1"<?= $data['show_title']?' checked':'' ?>> Показывать название по умолчанию в новых размещениях</label>
<p class="muted">Контекстный блок автоматически получает данные текущего объекта. Вне подходящей страницы он не отображается. Заголовок самого блока можно скрыть. Регион, порядок, видимость и показ названия настраиваются в каждом размещении отдельно.</p></section>
<section class="panel"><h2>Общее оформление блока</h2>
<p>Эти параметры действуют во всех размещениях данного блока, включая компоновки разных типов материалов. Неуказанные свойства определяет тема сайта. Индивидуальные настройки размещения имеют приоритет.</p>
<?php block_library_style_form($libraryStyle); ?>
</section>
<input type="hidden" name="form_complete" value="1"><div class="form-actions"><button name="action" value="save"><?= $id?'Сохранить блок':'Создать блок' ?></button><?php if(!$contextType||is_superadmin(current_user())): ?><button name="action" value="place"><?= $contextType?($id?'Сохранить и открыть компоновку':'Создать и открыть компоновку'):($id?'Сохранить и разместить':'Создать и разместить') ?></button><?php endif; ?><a href="<?= e(url($back)) ?>">Отмена</a></div></form>
<?php if($id): ?><section class="panel"><h2>Размещения блока</h2><?php if(!$placements): ?><p>Пока не размещён.</p><?php else: ?><ul><?php foreach($placements as $p): ?><li><a href="<?= e(url('admin/block-placement.php?id='.$p['placement_id'])) ?>"><?= e(block_regions()[$p['region']]??$p['region']) ?> · <?= e(block_scopes()[$p['page_scope']]??$p['page_scope']) ?><?= $p['page_key']!==''?' · '.e($p['page_key']):'' ?></a></li><?php endforeach; ?></ul><?php endif; ?><a href="<?= e(url('admin/block-placement.php?block='.$id)) ?>">Добавить размещение</a></section><?php endif; ?>
<script src="<?= e(url('assets/js/blocks.js?v='.CMS_VERSION)) ?>" defer></script><?php block_options_assets(); page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_permission('manage_blocks');if(!materials_ready()){redirect('admin/');}
    $typeId=material_id($_GET['type']??'');if($typeId&&!content_type($typeId)){not_found();}
    $back=$typeId?'admin/block-library.php?type='.$typeId:'admin/blocks.php';
    $id=material_id($_GET['id']??'');$row=$id?placement_find($id):null;if(isset($_GET['id'])&&!$row){not_found();}
    $blockId=$row?(int)$row['block_id']:material_id($_GET['block']??'');
    $library=block_library_list();$regions=block_regions();$scopes=block_scopes();$types=content_types();
    $data=$row??placement_defaults();
    $settings=site_settings();$options=$id?block_options($settings['placement_options_'.$id]??''):[];
    if(!$row){
        $region=$_GET['region']??'';if(is_string($region)&&isset($regions[$region])){$data['region']=$region;}
        $scope=$_GET['scope']??'all';if(is_string($scope)&&region_scope_compatible($data['region'],$scope)){$data['page_scope']=$scope;}
        $data['weight']=block_next_weight($data['region']);$source=$blockId?block_find($blockId):null;
        if($source){$data['show_title']=$source['show_title'];if(!isset($_GET['scope'])&&block_context_kind($source['kind'])!==null){$data['page_scope']=block_context_kind($source['kind']);}}
    }
    if(!$row&&$typeId&&(!$source||block_context_scope_compatible($source['kind'],'material'))){
        if(region_scope_compatible($data['region'],'material')){$data['page_scope']='material';$data['material_type_id']=$typeId;}
    }
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        if(post_string('action')==='delete'){
            if(!$id){not_found();}$pdo=database();$pdo->beginTransaction();
            try{placement_options_delete($pdo,$id);$pdo->prepare('DELETE FROM cms_block_placements WHERE id=?')->execute([$id]);$pdo->commit();}
            catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            redirect($back.($typeId?'&':'?').'saved=1');
        }
        if(!$row){$blockId=material_id(post_string('block_id'));}
        $raw=[];foreach(array_keys(placement_defaults()) as $k){$raw[$k]=post_string($k);}
        $data=array_replace($data,$raw);
        try{
            if(post_string('form_complete')!=='1'||!$blockId||!block_find($blockId)){throw new InvalidArgumentException('Выберите существующий блок.');}
            $data=placement_normalize($raw,$types);
            $options=block_options(post_string('options'));
            $pdo=database();$pdo->beginTransaction();
            try{
                $saved=placement_save($id,$blockId,$data);
                if($options||$id){theme_setting_set($pdo,'placement_options_'.$saved,json_encode($options,JSON_THROW_ON_ERROR));}
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            redirect($back.($typeId?'&':'?').'saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
}catch(Throwable $e){unavailable($e);}
page_start($id?'Настройка размещения':'Разместить блок',true);
?>
<p><a href="<?= e(url('admin/blocks.php')) ?>">Блоки и регионы</a> / <a href="<?= e(url('admin/block-library.php'.($typeId?'?type='.$typeId:''))) ?>">Библиотека</a></p>
<h1><?= $id?'Настройка размещения':'Разместить блок' ?></h1>
<?php if($error): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<?php if(!$library): ?><section class="panel"><p>Сначала создайте блок в библиотеке.</p><a class="button" href="<?= e(url('admin/block-create.php'.($typeId?'?type='.$typeId:''))) ?>">Создать блок</a></section><?php else: ?>
<form method="post"><?= csrf_field() ?><section class="panel"><h2>Блок и регион</h2>
<label for="block_id">Блок из библиотеки</label><select id="block_id" name="block_id" data-library-placement required<?= $row?' disabled':'' ?>><option value="">— Выберите —</option><?php foreach($library as $b): ?><option value="<?= e($b['id']) ?>" <?php if($b['kind']==='material_fields'): ?>data-group="<?= e($b['body']?:'{}') ?>"<?php endif; ?> data-style="<?= e(json_encode(block_library_style($settings,(int)$b['id']),JSON_THROW_ON_ERROR)) ?>" data-show-title="<?= $b['show_title']?'1':'0' ?>"<?= $blockId===(int)$b['id']?' selected':'' ?>><?= e($b['label'].($b['enabled']?'':' (отключён)')) ?></option><?php endforeach; ?></select>
<label for="region">Регион</label><select id="region" name="region"><?php foreach($regions as $k=>$label): ?><option value="<?= e($k) ?>"<?= $data['region']===$k?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<label for="weight">Порядок в регионе</label><input id="weight" name="weight" type="number" min="-10000" max="10000" required value="<?= e($data['weight']) ?>">
<label class="checkbox-label"><input type="checkbox" id="placement-show-title" name="show_title" value="1"<?= $data['show_title']?' checked':'' ?>> Показывать название блока в этом размещении</label>
<label class="checkbox-label"><input type="checkbox" name="enabled" value="1"<?= $data['enabled']?' checked':'' ?>> Размещение включено</label></section>
<section class="panel"><h2>Область видимости</h2><p class="muted">Контекстные блоки выводятся только при наличии соответствующего объекта; «Все публичные страницы» не отменяет это ограничение. Материал на главной также предоставляет контекст материала.</p>
<label for="page_scope">Тип страницы</label><select id="page_scope" name="page_scope"><?php foreach($scopes as $k=>$label): ?><option value="<?= e($k) ?>"<?= $data['page_scope']===$k?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
<label for="page_key">Конкретная страница (необязательно)</label><input id="page_key" name="page_key" maxlength="64" value="<?= e($data['page_key']) ?>"><small>ID материала, словаря, термина или типа материала для раздела; системное имя представления.</small>
<label for="material_type_id">Ограничение по типу материала</label><select id="material_type_id" name="material_type_id"><option value="">— Без ограничения —</option><?php foreach($types as $type): ?><option value="<?= e($type['id']) ?>"<?= (int)$data['material_type_id']===(int)$type['id']?' selected':'' ?>><?= e($type['label']) ?></option><?php endforeach; ?></select></section>
<?php $selected=$blockId?block_find($blockId):null;$group=($selected['kind']??'')==='material_fields';
block_options_editor('options',$options,true,false,($group?block_options($selected['body']):[])+block_library_style($settings,$blockId)); ?>
<input type="hidden" name="form_complete"  value="1"><div class="form-actions"><button name="action" value="save">Сохранить размещение</button><a href="<?= e(url($back)) ?>">Отмена</a></div></form>
<?php if($id): ?><section class="panel"><h2>Удалить размещение</h2><p>Блок останется в библиотеке и в других регионах.</p><form method="post"><?= csrf_field() ?><button class="danger" name="action" value="delete">Удалить это размещение</button></form></section><?php endif; ?>
<?php endif; ?><script src="<?= e(url('assets/js/blocks.js?v='.CMS_VERSION)) ?>" defer></script><?php block_options_assets(); page_end(); ?>

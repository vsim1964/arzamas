<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_once CMS_ROOT.'/modules/materials/exchange.php';
$error='';$id=null;$selected='[]';$scope='all';$type=0;$mode='none';$base='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $base=seo_configured_base(site_settings());
    if(isset($_GET['id'])){$id=material_id($_GET['id']);if(!$id||!material_find($id)){not_found();}$scope='one';}
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        $scope=post_string('scope');$selected=post_string('ids','[]');$mode=post_string('mode','none');
        $base=post_string('base');$type=material_id($_POST['type']??'');
        $id=material_id($_POST['id']??'');
        try{
            $base=seo_base($base);
            if(!in_array($scope,['one','selected','type','all'],true)){throw new InvalidArgumentException('Выберите область экспорта.');}
            $ids=match($scope){'one'=>[$id],'selected'=>bulk_ids($selected),default=>null};
            if($scope==='one'&&!$id||$scope==='type'&&!$type){throw new InvalidArgumentException('Выберите материал или тип.');}
            $result=material_export(database(),$ids,$scope==='type'?$type:null,$mode,$base);
            $suffix=$scope==='one'?'-'.$id:($scope==='type'?'-type-'.$type:'');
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
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $types=content_types();
}catch(Throwable $e){unavailable($e);}
page_start('Экспорт материалов',true);
?>
<p><a href="<?= e(url('admin/materials.php')) ?>">Материалы</a></p>
<section class="panel"><h1>Экспорт материалов</h1>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<p class="muted">Дополнительные поля-изображения переносятся целиком в полном ZIP. В JSON без изображений они пропускаются; в JSON со ссылками для публичных необязательных полей добавляются ссылки. Для обязательного изображения нужен полный ZIP.</p>
<form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($id) ?>"><input type="hidden" name="ids" value="<?= e($selected) ?>">
<label for="scope">Какие материалы экспортировать</label>
<select id="scope" name="scope">
<?php if($scope==='selected'): ?><option value="selected" selected>Выделенные материалы</option><?php endif; ?>
<?php if($id): ?><option value="one"<?= $scope==='one'?' selected':'' ?>>Один материал №<?= e($id) ?></option><?php endif; ?>
<option value="type"<?= $scope==='type'?' selected':'' ?>>Все материалы выбранного типа</option>
<option value="all"<?= $scope==='all'?' selected':'' ?>>Все материалы сайта</option>
</select>
<label for="type">Тип материала (для экспорта типа)</label><select id="type" name="type"><option value="">Выберите тип</option>
<?php foreach($types as $t): ?><option value="<?= e($t['id']) ?>"<?= $type===(int)$t['id']?' selected':'' ?>><?= e($t['label']) ?></option><?php endforeach; ?></select>
<?php require __DIR__.'/../modules/materials/export-options.php'; ?>
<div class="form-actions"><button type="submit">Скачать</button><a href="<?= e(url('admin/materials.php')) ?>">Отмена</a></div></form></section>
<?php page_end(); ?>

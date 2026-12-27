<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try {
    require_permission('manage_types');
    if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');
    $type=$id?content_type($id):null;
    if(isset($_GET['id'])&&!$type){not_found();}
    $data=$type??['machine_name'=>'','label'=>'','description'=>''];
    $display=type_metadata_options(site_settings(),$id);
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        $display=['show_type'=>post_string('show_type')==='1','show_date'=>post_string('show_date')==='1'];
        $data=['machine_name'=>$type['machine_name']??trim(post_string('machine_name')),'label'=>trim(post_string('label')),'description'=>trim(post_string('description'))];
        if(!valid_machine_name($data['machine_name'])||!valid_label($data['label'])||strlen($data['description'])>10000||preg_match('//u',$data['description'])!==1){
            $errorMessage='Проверьте название, системное имя и описание.';
        }else{
            try{
                $pdo=database();$pdo->beginTransaction();
                try{
                    if($id){$pdo->prepare('UPDATE cms_content_types SET label=?,description=? WHERE id=?')->execute([$data['label'],$data['description'],$id]);$savedId=$id;}
                    else{$pdo->prepare('INSERT INTO cms_content_types(machine_name,label,description) VALUES(?,?,?)')->execute([$data['machine_name'],$data['label'],$data['description']]);$savedId=(int)$pdo->lastInsertId();}
                    type_metadata_save($pdo,$savedId,$display['show_type'],$display['show_date']);
                    $pdo->commit();
                }catch(Throwable $error){if($pdo->inTransaction()){$pdo->rollBack();}throw $error;}
                redirect('admin/type-fields.php?id='.$savedId.'&saved=1');
            }catch(PDOException $error){if(($error->errorInfo[1]??null)==1062){$errorMessage='Такое системное имя уже существует.';}else{throw $error;}}
        }
    }
}catch(Throwable $error){unavailable($error);}
page_start($id?'Редактирование типа':'Новый тип',true);
?>
<p><a href="<?= e(url('admin/types.php')) ?>">Типы материалов</a></p><?php if($id){render_type_navigation($id,'settings');} ?><section class="panel narrow"><h1><?= $id?'Редактирование типа':'Новый тип материала' ?></h1>
<?php if($errorMessage): ?><p class="notice error"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post"><?= csrf_field() ?>
<label for="label">Название</label><input id="label" name="label" required maxlength="160" value="<?= e($data['label']) ?>">
<label for="machine_name">Системное имя</label><input id="machine_name" name="machine_name" required pattern="[a-z][a-z0-9_]{0,63}" maxlength="64" value="<?= e($data['machine_name']) ?>" <?= $id?'readonly':'' ?>>
<small>Латинские строчные буквы, цифры и подчёркивания; первый символ — буква. После создания не изменяется.</small>
<label for="description">Описание</label><textarea id="description" name="description" rows="4"><?= e($data['description']) ?></textarea>
<h2>Отображение страницы материала</h2>
<label class="checkbox-label"><input type="checkbox" name="show_type" value="1" <?= $display['show_type']?'checked':'' ?>> Показывать название типа под заголовком</label>
<label class="checkbox-label"><input type="checkbox" name="show_date" value="1" <?= $display['show_date']?'checked':'' ?>> Показывать дату материала под заголовком</label>
<small>По умолчанию оба поля скрыты. Это не меняет дату в базе, сортировку и настройки списков.</small>
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/types.php')) ?>">Отмена</a></div></form></section>
<?php page_end(); ?>

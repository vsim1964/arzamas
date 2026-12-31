<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
$errorMessage='';
try{
    require_permission('manage_taxonomy');if(!materials_ready()){redirect('admin/');}
    $id=material_id($_GET['id']??'');$row=vocabulary($id);if(!$row){not_found();}
    $rules=taxonomy_dependency_rules(database());
    $rule=$rules[$id]??['controller'=>0,'terms'=>[]];
    $all=vocabularies();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        verify_csrf();
        try{
            $raw=post_string('controller');$controller=material_id($raw);
            if($raw!=='0'&&!$controller){throw new InvalidArgumentException('Выберите управляющий словарь.');}
            $submitted=$_POST['rule_terms']??[];
            if(post_string('form_complete')!=='1'||!is_array($submitted)||!is_array($submitted[$controller]??[])){throw new InvalidArgumentException('Форма передана не полностью.');}
            $rule=['controller'=>$controller,'terms'=>array_map('material_id',$submitted[$controller]??[])];
            taxonomy_dependency_save($id,$controller,$submitted[$controller]??[]);
            redirect('admin/taxonomy.php?saved=1');
        }catch(InvalidArgumentException $error){$errorMessage=$error->getMessage();}
    }
}catch(Throwable $error){unavailable($error);}
page_start('Доступность словаря',true);
?>
<p><a href="<?= e(url('admin/taxonomy.php')) ?>">Таксономия</a> / Доступность</p>
<section class="panel narrow"><h1><?= e($row['label']) ?></h1>
<p>Укажите, когда словарь должен появляться в редакторе материала. Подключите оба словаря к нужным типам материалов в разделе «Типы материалов → Словари».</p>
<?php if($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
<form method="post" data-taxonomy-rule-form><?= csrf_field() ?>
<label for="controller">Управляющий словарь</label>
<select id="controller" name="controller">
<option value="0">Всегда доступен (без условия)</option>
<?php foreach($all as $v): if((int)$v['id']===$id){continue;} ?>
<option value="<?= e($v['id']) ?>" <?= (int)$v['id']===$rule['controller']?'selected':'' ?>><?= e($v['label']) ?></option>
<?php endforeach; ?></select>
<p>Достаточно выбора любого из отмеченных ниже терминов. Дочерние термины не учитываются автоматически. Один словарь может управлять несколькими словарями; цепочки зависимостей не допускаются.</p>
<?php foreach($all as $v): $vid=(int)$v['id'];if($vid===$id){continue;} ?>
<fieldset data-rule-controller="<?= e($vid) ?>"><legend><?= e($v['label']) ?> — управляющие термины</legend>
<?php foreach(taxonomy_tree(vocabulary_terms($vid)) as $t): ?>
<label class="checkbox-label"><input type="checkbox" name="rule_terms[<?= e($vid) ?>][]" value="<?= e($t['id']) ?>" <?= $vid===$rule['controller']&&in_array((int)$t['id'],$rule['terms'],true)?'checked':'' ?>> <?= e(str_repeat('— ',min(20,$t['depth'])).$t['label']) ?></label>
<?php endforeach; ?></fieldset>
<?php endforeach; ?>
<p class="muted">Настройка не удаляет существующие связи с материалами. Если ранее выбранные рубрики не соответствуют условию, при редактировании они останутся видимыми до исправления; сохранение потребует устранить конфликт.</p>
<input type="hidden" name="form_complete" value="1">
<div class="form-actions"><button>Сохранить</button><a href="<?= e(url('admin/taxonomy.php')) ?>">Отмена</a></div>
</form></section>
<script src="<?= e(url('assets/js/taxonomy-dependencies.js?v='.CMS_VERSION)) ?>" defer></script>
<?php page_end(); ?>

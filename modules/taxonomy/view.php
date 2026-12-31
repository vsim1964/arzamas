<?php
declare(strict_types=1);

function render_taxonomy_fields(array $groups,array $selected): void
{
    if(!$groups){return;}
    ?><h2 class="field-heading">Таксономия</h2>
    <div data-taxonomy-fields>
    <?php foreach($groups as $group): $rule=$group['dependency']??null; ?>
    <fieldset class="taxonomy-group" data-taxonomy-vocab="<?= e($group['id']) ?>"<?php if($rule): ?> data-taxonomy-controller="<?= e($rule['controller']) ?>" data-taxonomy-required="<?= e(implode(',',$rule['terms'])) ?>"<?php endif; ?>><legend><?= e($group['label']) ?></legend>
    <?php if($rule): ?><p class="notice error" data-taxonomy-conflict<?= taxonomy_dependency_active($group,$groups,$selected)?' hidden':'' ?>>Условие доступности не выполнено. Выберите подходящий управляющий термин или снимите отмеченные термины этого словаря. Сохранённые данные не удаляются автоматически.</p><?php endif; ?>
    <?php if(!$group['terms']): ?><p class="muted">В словаре пока нет терминов.</p><?php endif; ?>
    <?php foreach($group['terms'] as $term): ?>
    <label class="checkbox-label"><input type="checkbox" name="terms[]" value="<?= e($term['id']) ?>" <?= in_array((int)$term['id'],$selected,true)?'checked':'' ?>> <?= e(str_repeat('— ',min(20,$term['depth'])).$term['label']) ?></label>
    <?php endforeach; ?></fieldset><?php endforeach; ?></div>
    <script src="<?= e(url('assets/js/taxonomy-dependencies.js?v='.CMS_VERSION)) ?>" defer></script><?php
}

function render_material_terms(array $terms): void
{
    if(!$terms){return;}
    $groups=[];
    foreach($terms as $term){$groups[$term['vocabulary_id']][]=$term;}
    ?><section class="taxonomy-links material-classification"><h2>Классификация</h2><?php foreach($groups as $group): ?>
    <p class="material-link-line"><strong><?= e(rtrim($group[0]['vocabulary_label'],": \t\r\n")) ?>:</strong> <?php
    foreach($group as $i=>$term){if($i){echo ', ';}?><a href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a><?php } ?></p>
    <?php endforeach; ?></section><?php
}

function render_taxonomy_map_block(): void
{
    static $instance=0;
    $mapId='taxonomy-map-'.(++$instance);
    $vocabs=vocabularies();
    foreach($vocabs as &$v){$v['terms']=vocabulary_terms((int)$v['id']);}
    unset($v);
    require theme_template('taxonomy-map');
}

<?php
declare(strict_types=1);

function render_taxonomy_fields(array $groups,array $selected): void
{
    if(!$groups){return;}
    ?><h2 class="field-heading">Таксономия</h2>
    <?php foreach($groups as $group): ?>
    <fieldset class="taxonomy-group"><legend><?= e($group['label']) ?></legend>
    <?php if(!$group['terms']): ?><p class="muted">В словаре пока нет терминов.</p><?php endif; ?>
    <?php foreach($group['terms'] as $term): ?>
    <label class="checkbox-label"><input type="checkbox" name="terms[]" value="<?= e($term['id']) ?>" <?= in_array((int)$term['id'],$selected,true)?'checked':'' ?>> <?= e(str_repeat('— ',min(20,$term['depth'])).$term['label']) ?></label>
    <?php endforeach; ?></fieldset><?php endforeach;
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

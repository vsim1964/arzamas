<?php
declare(strict_types=1);

// A native details element changes presentation only: closed checkboxes still
// participate in form submission. Dependency logic continues to find every term.
function render_taxonomy_editor_nodes(array $children,int $parent,array $selected): void
{
    if(empty($children[$parent])){return;}
    ?><ul class="taxonomy-editor-tree"><?php foreach($children[$parent] as $term):
        $id=(int)$term['id'];$branch=!empty($children[$id]); ?>
    <li class="taxonomy-editor-node"><?php if($branch): ?><details class="taxonomy-editor-branch"><summary><?php endif; ?>
    <label class="checkbox-label"><input type="checkbox" name="terms[]" value="<?= e($id) ?>" <?= isset($selected[$id])?'checked':'' ?>> <span><?= e($term['label']) ?></span></label>
    <?php if($branch): ?></summary><?php render_taxonomy_editor_nodes($children,$id,$selected); ?></details><?php endif; ?></li>
    <?php endforeach; ?></ul><?php
}

function render_taxonomy_fields(array $groups,array $selected,?array $user=null,array $freeInput=[]): void
{
    if(!$groups){return;}
    $selectedSet=array_fill_keys($selected,true);
    ?><h2 class="field-heading">Таксономия</h2>
    <div data-taxonomy-fields>
    <?php foreach($groups as $group): $rule=$group['dependency']??null;
        $children=[];$count=0;
        foreach($group['terms'] as $term){
            $children[(int)($term['parent_id']??0)][]=$term;
            if(isset($selectedSet[(int)$term['id']])){$count++;}
        }
        $hierarchical=(bool)array_diff(array_keys($children),[0]);
        $free=$user!==null&&isset($group['free_tags'])&&free_tag_allowed($group['free_tags'],$user);
        ?>
    <div class="taxonomy-group" role="group" aria-label="<?= e($group['label']) ?>" data-taxonomy-vocab="<?= e($group['id']) ?>"<?php if($rule): ?> data-taxonomy-controller="<?= e($rule['controller']) ?>" data-taxonomy-required="<?= e(implode(',',$rule['terms'])) ?>"<?php endif; ?>>
    <details class="taxonomy-editor-vocabulary"<?= !$hierarchical?' open':'' ?>><summary><span><?= e($group['label']) ?></span><small class="taxonomy-editor-count" data-taxonomy-count>Выбрано: <?= e($count) ?></small></summary>
    <?php if($free): $vid=(int)$group['id'];$options=$group['free_tags']; ?>
    <div class="free-tag-editor" data-free-tags data-free-multiple="<?= $options['multiple']?'1':'0' ?>" data-free-autocomplete="<?= $options['autocomplete']?'1':'0' ?>">
      <label for="free-tag-<?= $vid ?>">Добавить теги</label>
      <textarea id="free-tag-<?= $vid ?>" name="free_tags[<?= $vid ?>]" rows="2" maxlength="64000" data-free-input placeholder="Введите новые названия"><?= e($freeInput[$vid]??'') ?></textarea>
      <small><?= $options['multiple']?'Через запятую или с новой строки.':'Каждый тег с новой строки.' ?> Новые названия сохраняются вместе с материалом. <?= $options['moderate']&&!has_permission($user,'manage_taxonomy')?'Новые теги появятся на сайте после утверждения.':'' ?></small>
      <div data-free-enhanced hidden>
        <div class="free-tag-chips" data-free-chips aria-live="polite"></div>
        <div class="free-tag-entry"><input type="text" data-free-entry maxlength="64000" aria-label="Название тега"<?= $options['autocomplete']?' list="free-tag-list-'.$vid.'"':'' ?> placeholder="Введите название тега"><button type="button" data-free-add>Добавить</button></div>
        <datalist id="free-tag-list-<?= $vid ?>"><?php if($options['autocomplete']): foreach($group['terms'] as $term): ?><option value="<?= e($term['label']) ?>"></option><?php endforeach; endif; ?></datalist>
      </div>
    </div>
    <?php elseif(!empty($freeInput[(int)$group['id']])): ?><p class="muted">Ожидают утверждения: <?= e(str_replace("\n",', ',$freeInput[(int)$group['id']])) ?></p><?php endif; ?>
    <div<?= $free?' data-free-existing':'' ?>><?php if(!$group['terms']): ?><p class="muted">В словаре пока нет терминов.</p><?php else: render_taxonomy_editor_nodes($children,0,$selectedSet); endif; ?></div>
    </details>
    <?php if($rule): ?><p class="notice error" data-taxonomy-conflict<?= taxonomy_dependency_active($group,$groups,$selected)?' hidden':'' ?>>Условие доступности не выполнено. Выберите подходящий управляющий термин или снимите отмеченные термины этого словаря. Сохранённые данные не удаляются автоматически.</p><?php endif; ?>
    </div><?php endforeach; ?></div>
    <script src="<?= e(url('assets/js/taxonomy-dependencies.js?v='.CMS_VERSION)) ?>" defer></script><?php if($user!==null): ?><script src="<?= e(url('assets/js/free-tags.js?v='.CMS_VERSION)) ?>" defer></script><?php endif; ?><?php
}

function render_material_terms(array $terms,?array $heading=null): void
{
    if(!$terms){return;}
    $groups=[];
    foreach($terms as $term){$groups[$term['vocabulary_id']][]=$term;}
    ?><section class="taxonomy-links material-classification"><?php if($heading===null||!empty($heading['show_title'])): ?><h2><?= e($heading['title']??'Классификация') ?></h2><?php endif; ?><?php foreach($groups as $group): ?>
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


/** Counts only published material links. Pending free-tag requests are not term records. */
function taxonomy_block_counts(int $vocab): array
{
    $q=database()->prepare("SELECT t.id,COUNT(m.id) AS total FROM cms_terms t LEFT JOIN cms_material_terms mt ON mt.term_id=t.id LEFT JOIN cms_materials m ON m.id=mt.material_id AND m.status='published' WHERE t.vocabulary_id=? GROUP BY t.id");
    $q->execute([$vocab]);$counts=[];
    foreach($q->fetchAll() as $row){$counts[(int)$row['id']]=(int)$row['total'];}
    return $counts;
}

function render_taxonomy_block_terms(array $terms,string $format,array $counts=[]): void
{
    if($format==='list'){
        ?><ul class="taxonomy-tree"><?php foreach($terms as $term): ?><li><?= e(str_repeat('— ',min(20,(int)$term['depth']))) ?><a href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a></li><?php endforeach; ?></ul><?php
        return;
    }
    if($format==='comma'){
        ?><div class="taxonomy-inline"><?php foreach($terms as $i=>$term): ?><?= $i?', ':'' ?><a href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?></a><?php endforeach; ?></div><?php
        return;
    }
    $max=max(array_merge([1],array_values($counts)));
    ?><ul class="taxonomy-cloud" role="list"><?php foreach($terms as $term): $count=$counts[(int)$term['id']]??0;$weight=min(5,(int)round(5*sqrt($count/$max))); ?><li><a class="tag-weight-<?= $weight ?>" href="<?= e(url('term.php?id='.$term['id'])) ?>"><?= e($term['label']) ?> <span class="tag-count">(<?= $count ?>)</span></a></li><?php endforeach; ?></ul><?php
}

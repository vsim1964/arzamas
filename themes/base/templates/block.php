<?php
declare(strict_types=1);
?><section class="site-block<?= !empty($block['options']['class'])?' '.e($block['options']['class']):'' ?>"<?= block_style_attributes($block['options']??[]) ?><?= isset($block['field_element'])?' data-field-element="'.e($block['field_element']).'"':'' ?> data-block-kind="<?= e($block['kind']) ?>" data-block-id="<?= (int)$block['id'] ?>" data-placement-id="<?= (int)($block['placement_id']??0) ?>"><?php if($block['show_title']): ?><h2 class="block-title"><?= e($block['label']) ?></h2><?php endif; ?><?= $html ?></section>

<?php
declare(strict_types=1);
?>
<?php if($afterContent!==null){$afterContent();} ?>
<?php render_page_region($regions,'after_content','cms-composition-after'); ?>
</div>
<?php if(!empty($regions['right'])): ?><aside class="cms-composition-side cms-composition-right" data-region="right" aria-label="Правая колонка"><?= $regions['right'] ?></aside><?php endif; ?>
</div>
</div>
</main>
<?php render_page_region($regions,'page_bottom','wrap region-page-bottom'); ?>
<?php if(($afterPage??null)!==null){$afterPage();} ?>

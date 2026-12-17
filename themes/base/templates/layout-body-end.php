<?php
declare(strict_types=1);
?><?php if($afterContent!==null){$afterContent();} ?><?php render_page_region($regions,'after_content','region-after-content'); ?>
</main>
<?php if(!empty($regions['right'])): ?><aside class="region-right" data-region="right" aria-label="Правая колонка"><?= $regions['right'] ?></aside><?php endif; ?>
<?php if(!empty($regions['left'])||!empty($regions['right'])): ?></div><?php endif; ?>
<?php render_page_region($regions,'page_bottom','wrap region-page-bottom'); ?>
<?php if(($afterPage??null)!==null){$afterPage();} ?>

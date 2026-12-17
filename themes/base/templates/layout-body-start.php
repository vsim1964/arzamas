<?php
declare(strict_types=1);
?><?php if(!empty($regions['page_header'])): ?><div class="composed-page-header-shell"><?php render_page_region($regions,'page_header','wrap region-page-header'); ?></div><?php endif; ?>
<?php if($columns): ?><div class="wrap site-layout<?= e($columns) ?>"><?php if(!empty($regions['left'])): ?><aside class="region-left" data-region="left" aria-label="Левая колонка"><?= $regions['left'] ?></aside><?php endif; ?><main id="layout-main" class="site-main" tabindex="-1"><?php else: ?><main id="layout-main" class="wrap" tabindex="-1"><?php endif; ?>
<?php render_page_region($regions,'content','region-content'); ?>

<?php
declare(strict_types=1);
require theme_template('layout-body-end');
?><?php if(!empty($regions['footer'])): ?><footer class="composed-footer-shell"><?php render_page_region($regions,'footer','wrap composed-footer'); ?></footer><?php endif; ?>
</body></html>

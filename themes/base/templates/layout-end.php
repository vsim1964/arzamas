<?php
declare(strict_types=1);
require layout_body_template('end',$context['layout_appearance']??'theme');
?><?php if(!empty($regions['footer'])): ?><footer class="composed-footer-shell"><?php render_page_region($regions,'footer','wrap composed-footer'); ?></footer><?php endif; ?>
</body></html>

<?php
declare(strict_types=1);
require __DIR__.'/core/bootstrap.php';
header('Content-Type: text/css; charset=UTF-8');
header('Cache-Control: no-store');
echo theme_css(theme_public_state()['config']);

<?php
declare(strict_types=1);
require layout_body_template('end',$context['layout_appearance']??'theme');
?>

<footer class="composed-footer-shell">

<?php if(!empty($regions['footer'])): ?>
    <?php render_page_region($regions,'footer','wrap composed-footer'); ?>
<?php endif; ?>

<div class="wrap" style="text-align:center; font-size:12px; padding:10px 0;">
    При создании энциклопедии использован ChatGPT: иллюстрации, создание баз данных, корректура, фактчекинг, автоматизация процессов.
</div>

</footer>

</body>
</html>

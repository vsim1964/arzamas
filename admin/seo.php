<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';require_installation();
$error='';
try{
    require_admin();if(!materials_ready()){redirect('admin/');}
    $settings=site_settings();
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
        verify_csrf();
        try{
            $base=seo_base(post_string('base'));
            $description=trim(post_string('description'));
            if(strlen($description)>2000||preg_match('//u',$description)!==1){throw new InvalidArgumentException('Описание должно быть корректным текстом до 2000 байт.');}
            $mode=post_string('url_mode');
            if(!in_array($mode,['auto','system'],true)){throw new InvalidArgumentException('Недопустимый режим адресов.');}
            $pdo=database();$pdo->beginTransaction();
            try{
                theme_setting_set($pdo,'seo_base',$base);
                theme_setting_set($pdo,'seo_description',$description);
                theme_setting_set($pdo,'seo_noindex',post_string('noindex')==='1'?'1':'0');
                theme_setting_set($pdo,'seo_url_mode',$mode);
                $pdo->commit();
            }catch(Throwable $e){if($pdo->inTransaction()){$pdo->rollBack();}throw $e;}
            redirect('admin/seo.php?saved=1');
        }catch(InvalidArgumentException $e){$error=$e->getMessage();}
    }
    $base=seo_configured_base($settings);
    $noindex=($settings['seo_noindex']??'0')==='1';
    $count=(int)database()->query("SELECT COUNT(*) FROM cms_materials WHERE status='published'")->fetchColumn();
    $summaryCount=(int)database()->query("SELECT COUNT(*) FROM cms_materials WHERE status='published' AND TRIM(COALESCE(summary,''))=''")->fetchColumn();
}catch(Throwable $e){unavailable($e);}
page_start('Поисковая оптимизация (SEO)',true);
?>
<div class="admin-header"><h1>Поисковая оптимизация (SEO)</h1><a href="<?= e(url('admin/site.php')) ?>">Настройки сайта</a></div>
<?php if(isset($_GET['saved'])): ?><p class="notice">Настройки сохранены.</p><?php endif; ?>
<?php if($error!==''): ?><p class="notice error"><?= e($error) ?></p><?php endif; ?>
<p><a href="<?= e(url('admin/geo.php')) ?>">SEO и GEO: авторство, структурированные данные, соцсети, роботы и диагностика</a></p>
<section class="panel">
<form method="post"><?= csrf_field() ?>
<label for="base">Публичный адрес сайта</label>
<input id="base" name="base" type="url" maxlength="500" placeholder="http://example.org/" value="<?= e($settings['seo_base']??'') ?>">
<small>Укажите точный адрес вместе с протоколом и подпапкой, если CMS установлена в ней. HTTP и HTTPS поддерживаются.</small>
<label for="description">Описание главной страницы</label>
<textarea id="description" name="description" rows="3" maxlength="500"><?= e($settings['seo_description']??'') ?></textarea>
<small>Кратко опишите содержание сайта. Для материала используется его анонс, при отсутствии — начало текста.</small>
<label>Публичные адреса
<select name="url_mode"><option value="auto" <?= ($settings['seo_url_mode']??'auto')==='auto'?'selected':'' ?>>ЧПУ (обычный режим)</option><option value="system" <?= ($settings['seo_url_mode']??'auto')==='system'?'selected':'' ?>>Системные адреса (если ЧПУ не работают)</option></select></label>
<label class="checkbox-label"><input type="checkbox" name="noindex" value="1" <?= $noindex?'checked':'' ?>> Просить поисковые системы не индексировать весь сайт (например, тестовая копия)</label>
<button>Сохранить</button>
</form>
</section>
<section class="panel"><h2>Проверка SEO</h2>
<dl>
<dt>Публичный адрес</dt><dd><?= $base!==''?e($base):'Не задан — абсолютные canonical и карта сайта пока недоступны' ?></dd>
<dt>Индексация</dt><dd><?= $noindex?'Запрещена через noindex':'Разрешена для публичных страниц' ?></dd>
<dt>Опубликованные материалы</dt><dd><?= e($count) ?></dd>
<dt>Материалы без собственного анонса</dt><dd><?= e($summaryCount) ?> — описание создаётся из текста</dd>
<dt>Карта сайта</dt><dd><?php if($base!==''): ?><a href="<?= e(url('index.php?seo=sitemap')) ?>">Открыть XML</a><?php else: ?>Укажите публичный адрес<?php endif; ?></dd>
<dt>Правила обхода</dt><dd><a href="<?= e(url('index.php?seo=robots')) ?>">Открыть robots.txt (содержимое)</a></dd>
</dl>
<?php if($base!==''&&parse_url($base,PHP_URL_PATH)!==base_path()): ?><p class="notice">Подпапка в публичном адресе отличается от текущего пути CMS. Проверьте настройку.</p><?php endif; ?>
<?php if($base!==''): ?><p>Адрес для Google Search Console и Яндекс Вебмастера: <code><?= e($base.'index.php?seo=sitemap') ?></code></p><?php endif; ?>
<p>При включённом mod_rewrite доступны также <a href="<?= e(url('robots.txt')) ?>">robots.txt</a> и <a href="<?= e(url('sitemap.xml')) ?>">sitemap.xml</a>. Для сайта в подпапке robots.txt должен быть опубликован в корне домена.</p>
</section>
<?php page_end(); ?>

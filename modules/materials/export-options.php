<?php if(!defined('CMS_ROOT')){http_response_code(404);exit;} ?>
<label>Формат экспорта
<select name="mode">
<option value="none"<?= $mode==='none'?' selected':'' ?>>JSON без изображений</option>
<option value="links"<?= $mode==='links'?' selected':'' ?>>JSON со ссылками на изображения</option>
<option value="zip"<?= $mode==='zip'?' selected':'' ?>>ZIP с изображениями</option>
</select></label>
<label>Публичный адрес исходного сайта (для ссылок)
<input type="url" name="base" value="<?= e($base) ?>" placeholder="https://example.org/"></label>
<p class="muted">JSON без изображений исключает обложки и картинки из текста, сохраняя подписи. JSON со ссылками содержит обычные гиперссылки, а не файлы. ZIP включает обложки, боковые и встроенные изображения. Если системных имён нет, CMS назначит их автоматически. Локальные ссылки в тексте ведут на исходный сайт при указанном адресе.</p>

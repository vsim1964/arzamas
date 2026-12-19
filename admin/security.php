<?php
declare(strict_types=1);
require __DIR__.'/../core/bootstrap.php';
require_installation();
require_admin();
require_once CMS_ROOT.'/modules/site/security.php';
$rows=security_diagnostics(CMS_ROOT,$_SERVER);
page_start('Диагностика безопасности',true);
?>
<h1>Диагностика безопасности</h1>
<p><a href="<?= e(url('admin/maintenance.php')) ?>">Обслуживание</a></p>
<section class="panel"><p>Локальная проверка не заменяет проверку защиты файлов через веб-сервер. Пароли, журналы и содержимое конфигурации не выводятся.</p>
<table><thead><tr><th>Проверка</th><th>Состояние</th><th>Пояснение</th></tr></thead><tbody>
<?php foreach($rows as $row): ?>
<tr><td><?= e($row['label']) ?></td><td><?= e(['ok'=>'В норме','warn'=>'Проверьте','info'=>'Сведения'][$row['status']]) ?></td><td><?= e($row['detail']) ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<p>Для проверки HTTP-защиты создайте безобидный текстовый файл <code>security-probe.txt</code> в <code>site/config</code> и <code>site/uploads</code>. Откройте его адрес без входа в CMS: сервер должен ответить 403 или 404. Затем удалите пробные файлы. Не используйте реальные конфигурации или резервные копии для проверки.</p>
<p>Подробности: <code>docs/SECURITY.md</code> в репозитории.</p>
</section><?php page_end(); ?>

<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require CMS_ROOT . '/core/installer.php';
if (installed()) {
    redirect('');
}
require CMS_ROOT . '/core/install-access.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$mode = install_access_mode($_SERVER);
$httpNotice = install_http_confirmation_required($_SERVER, $mode);
if ($mode === 'key' && install_read_key() === null) {
    http_response_code(403);
    exit('Включена дополнительная защита установки, но файл site/config/install.key некорректен. Исправьте его или удалите через файловый менеджер для обычной установки.');
}
start_session();
$requirements = [
    'PHP 8.2 или новее' => PHP_VERSION_ID >= 80200,
    'Расширение pdo_mysql' => extension_loaded('pdo_mysql'),
    'Расширение mbstring' => extension_loaded('mbstring'),
    'Защищённая папка site/config доступна для записи' => storage_protected_directory(CMS_ROOT.'/site/config')&&is_writable(CMS_ROOT.'/site/config'),
    'Защищённая папка site/uploads доступна для записи' => storage_protected_directory(storage_upload_directory(CMS_ROOT))&&is_writable(storage_upload_directory(CMS_ROOT)),
];
$ready = !in_array(false, $requirements, true);
$values = ['host' => $mode === 'local' ? '127.0.0.1' : 'localhost', 'port' => '3306', 'name' => $mode === 'local' ? 'cms' : '', 'user' => $mode === 'local' ? 'root' : '', 'site' => 'Мой сайт', 'admin' => 'admin'];
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $value) {
        $values[$key] = trim(post_string($key, $value));
    }
    if ($mode === 'key' && !install_key_matches(post_string('install_key'))) {
        http_response_code(403);
        $errorMessage = 'Неверный установочный ключ.';
    } elseif ($httpNotice && post_string('http_confirm') !== '1') {
        $errorMessage = 'Подтвердите, что понимаете риск установки по HTTP.';
    } elseif (!$ready) {
        $errorMessage = 'Сначала выполните требования установки.';
    } else {
        try {
            $password = post_string('admin_password');
            if ($password !== post_string('confirm_password')) {
                throw new InvalidArgumentException('Пароли администратора не совпадают.');
            }
            if (!ctype_digit($values['port'])) {
                throw new InvalidArgumentException('Укажите корректный номер порта.');
            }
            if ($mode !== 'local' && (strcasecmp($values['user'], 'root') === 0 || post_string('db_password') === '')) {
                throw new InvalidArgumentException('Для хостинга нужен отдельный пользователь базы с паролем.');
            }
            install_cms([
                'host' => $values['host'], 'port' => (int) $values['port'], 'name' => $values['name'],
                'user' => $values['user'], 'password' => post_string('db_password'),
            ], $values['site'], $values['admin'], $password, $mode === 'key' ? post_string('install_key') : null, $mode === 'local');
            unset($_SESSION['csrf']);
            redirect('admin/login.php');
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            $errorMessage = match ($code) {
                1044, 1045, 1142 => 'Доступ к базе данных запрещён. Проверьте имя пользователя, пароль и права.',
                2002, 2003 => 'Нет соединения с MySQL/MariaDB. Проверьте адрес, порт и доступность сервера базы данных.',
                1049 => 'База данных не существует. Создайте её в панели хостинга.',
                default => 'Не удалось установить CMS. Код ошибки базы данных: ' . $code . '.',
            };
        } catch (InvalidArgumentException | RuntimeException $error) {
            $errorMessage = $error->getMessage();
        } catch (Throwable $error) {
            error_log('CMS install: ' . get_class($error));
            $errorMessage = 'Не удалось завершить установку. Проверьте журнал PHP.';
        }
    }
}
page_start('Установка');
?>
<section class="panel narrow">
    <div class="eyebrow">Первоначальная настройка</div>
    <h1>Установка <?= e(CMS_NAME . ' ' . CMS_DISPLAY_VERSION) ?></h1>
    <p>Создайте независимый сайт и учётную запись администратора.</p>
    <?php if ($mode === 'hosted'): ?>
    <p class="muted">Завершите установку сразу после загрузки файлов. До завершения установщик доступен посетителям сайта.</p>
    <?php endif; ?>
    <?php if ($httpNotice): ?>
    <p class="notice" role="alert"><strong>Соединение HTTP не защищено.</strong> Пароли базы данных, администратора, сеанс и установочный ключ (если задан) передаются без шифрования. Рекомендуем HTTPS. Если сертификат ещё не готов, ограничьте доступ к сайту средствами хостинга, используйте отдельные временные пароли и замените их после перехода на HTTPS.</p>
    <?php endif; ?>
    <ul>
        <?php foreach ($requirements as $name => $ok): ?>
            <li><?= e($name) ?> — <?= $ok ? 'готово' : 'не выполнено' ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
    <?php if ($ready): ?>
    <form method="post">
        <?= csrf_field() ?>
        <?php if ($mode === 'key'): ?>
        <label for="install_key">Одноразовый установочный ключ</label>
        <input id="install_key" name="install_key" type="password" required minlength="64" maxlength="64" autocomplete="off">
        <?php endif; ?>
        <h2>База данных</h2>
        <div class="fields">
            <div><label for="host">Сервер</label><input id="host" name="host" required value="<?= e($values['host']) ?>"></div>
            <div><label for="port">Порт</label><input id="port" name="port" type="number" min="1" max="65535" required value="<?= e($values['port']) ?>"></div>
        </div>
        <label for="name">Имя базы данных</label><input id="name" name="name" required maxlength="64" value="<?= e($values['name']) ?>">
        <small><?= $mode === 'local' ? 'Если базы ещё нет, установщик попробует её создать.' : 'Сначала создайте отдельную пустую базу в панели хостинга.' ?></small>
        <label for="user">Пользователь MySQL</label><input id="user" name="user" required value="<?= e($values['user']) ?>">
        <label for="db_password">Пароль MySQL</label><input id="db_password" name="db_password" type="password" autocomplete="off">
        <?php if ($mode === 'local'): ?><p class="muted"><small>При стандартной локальной установке XAMPP пользователь root обычно не имеет пароля. Для публичного сайта такая конфигурация недопустима.</small></p><?php endif; ?>
        <h2>Сайт и администратор</h2>
        <label for="site">Название сайта</label><input id="site" name="site" required value="<?= e($values['site']) ?>">
        <label for="admin">Имя администратора</label><input id="admin" name="admin" required autocomplete="username" value="<?= e($values['admin']) ?>">
        <label for="admin_password">Пароль администратора</label><input id="admin_password" name="admin_password" type="password" required minlength="12" autocomplete="new-password">
        <small>Не менее 12 символов; для первого теста используйте латиницу.</small>
        <label for="confirm_password">Повторите пароль</label><input id="confirm_password" name="confirm_password" type="password" required minlength="12" autocomplete="new-password">
        <?php if ($httpNotice): ?>
        <label class="checkbox-label"><input type="checkbox" name="http_confirm" value="1" required> Понимаю риск незашифрованного соединения и хочу установить по HTTP.</label>
        <?php endif; ?>
        <button>Установить <?= e(CMS_NAME) ?></button>
    </form>
    <?php endif; ?>
</section>
<?php page_end(); ?>

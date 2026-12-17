<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require CMS_ROOT . '/core/installer.php';
if (installed()) {
    redirect('');
}
// Version 0.1 is intended for local XAMPP installation only.
if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
    http_response_code(403);
    exit('В этой версии установка разрешена только с локального компьютера.');
}
start_session();
$requirements = [
    'PHP 8.2 или новее' => PHP_VERSION_ID >= 80200,
    'Расширение pdo_mysql' => extension_loaded('pdo_mysql'),
    'Защищённая папка site/config доступна для записи' => storage_protected_directory(CMS_ROOT.'/site/config')&&is_writable(CMS_ROOT.'/site/config'),
    'Защищённая папка site/uploads доступна для записи' => storage_protected_directory(storage_upload_directory(CMS_ROOT))&&is_writable(storage_upload_directory(CMS_ROOT)),
];
$ready = !in_array(false, $requirements, true);
$values = ['host' => '127.0.0.1', 'port' => '3306', 'name' => 'cms', 'user' => 'root', 'site' => 'Мой сайт', 'admin' => 'admin'];
$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($values as $key => $value) {
        $values[$key] = trim(post_string($key, $value));
    }
    if (!$ready) {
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
            install_cms([
                'host' => $values['host'], 'port' => (int) $values['port'], 'name' => $values['name'],
                'user' => $values['user'], 'password' => post_string('db_password'),
            ], $values['site'], $values['admin'], $password);
            unset($_SESSION['csrf']);
            redirect('admin/login.php');
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            $errorMessage = match ($code) {
                1044, 1045, 1142 => 'Доступ к базе данных запрещён. Проверьте имя пользователя, пароль и права.',
                2002, 2003 => 'Нет соединения с MySQL/MariaDB. Запустите MySQL в XAMPP и проверьте адрес и порт.',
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
    <ul>
        <?php foreach ($requirements as $name => $ok): ?>
            <li><?= e($name) ?> — <?= $ok ? 'готово' : 'не выполнено' ?></li>
        <?php endforeach; ?>
    </ul>
    <?php if ($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
    <?php if ($ready): ?>
    <form method="post">
        <?= csrf_field() ?>
        <h2>База данных</h2>
        <div class="fields">
            <div><label for="host">Сервер</label><input id="host" name="host" required value="<?= e($values['host']) ?>"></div>
            <div><label for="port">Порт</label><input id="port" name="port" type="number" min="1" max="65535" required value="<?= e($values['port']) ?>"></div>
        </div>
        <label for="name">Имя базы данных</label><input id="name" name="name" required maxlength="64" value="<?= e($values['name']) ?>">
        <small>Если базы ещё нет, установщик попробует её создать.</small>
        <label for="user">Пользователь MySQL</label><input id="user" name="user" required value="<?= e($values['user']) ?>">
        <label for="db_password">Пароль MySQL</label><input id="db_password" name="db_password" type="password" autocomplete="off">
        <p class="muted"><small>При стандартной локальной установке XAMPP пользователь root обычно не имеет пароля. Для публичного сайта такая конфигурация недопустима.</small></p>
        <h2>Сайт и администратор</h2>
        <label for="site">Название сайта</label><input id="site" name="site" required value="<?= e($values['site']) ?>">
        <label for="admin">Имя администратора</label><input id="admin" name="admin" required autocomplete="username" value="<?= e($values['admin']) ?>">
        <label for="admin_password">Пароль администратора</label><input id="admin_password" name="admin_password" type="password" required minlength="12" autocomplete="new-password">
        <small>Не менее 12 символов; для первого теста используйте латиницу.</small>
        <label for="confirm_password">Повторите пароль</label><input id="confirm_password" name="confirm_password" type="password" required minlength="12" autocomplete="new-password">
        <button>Установить <?= e(CMS_NAME) ?></button>
    </form>
    <?php endif; ?>
</section>
<?php page_end(); ?>

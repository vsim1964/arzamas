<?php
declare(strict_types=1);
require __DIR__ . '/../core/bootstrap.php';
require_installation();
start_session();
$errorMessage = '';
$username = '';
try {
    if (current_user()) {
        redirect('admin/');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        verify_csrf();
        $username = trim(post_string('username'));
        $password = post_string('password');
        $key = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $pdo = database();
        $now = time();
        $stmt = $pdo->prepare('SELECT attempts, window_started FROM cms_login_attempts WHERE client_key = ?');
        $stmt->execute([$key]);
        $attempt = $stmt->fetch();
        if ($attempt && $now - (int) $attempt['window_started'] < 300 && (int) $attempt['attempts'] >= 8) {
            http_response_code(429);
            $errorMessage = 'Слишком много попыток входа. Повторите через пять минут.';
        } elseif (strlen($username) <= 100 && strlen($password) <= 72 && login($username, $password)) {
            $pdo->prepare('DELETE FROM cms_login_attempts WHERE client_key = ?')->execute([$key]);
            redirect('admin/');
        } else {
            $stmt = $pdo->prepare('INSERT INTO cms_login_attempts (client_key, attempts, window_started) VALUES (?, 1, ?) ON DUPLICATE KEY UPDATE attempts = IF(window_started <= ?, 1, attempts + 1), window_started = IF(window_started <= ?, ?, window_started)');
            $stmt->execute([$key, $now, $now - 300, $now - 300, $now]);
            $errorMessage = 'Неверное имя пользователя или пароль.';
        }
    }
} catch (Throwable $error) {
    unavailable($error);
}
page_start('Вход');
?>
<section class="panel narrow">
    <h1>Вход в CMS «<?= e(CMS_NAME) ?>»</h1>
    <?php if ($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif; ?>
    <form method="post">
        <?= csrf_field() ?>
        <label for="username">Имя пользователя</label>
        <input id="username" name="username" autocomplete="username" required maxlength="100" value="<?= e($username) ?>">
        <label for="password">Пароль</label>
        <input id="password" name="password" type="password" autocomplete="current-password" required>
        <button>Войти</button>
    </form>
</section>
<?php page_end(); ?>

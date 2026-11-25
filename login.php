<?php
declare(strict_types=1);

/**
 * 登录页
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ban.php';
require_once __DIR__ . '/includes/recaptcha.php';
require_once __DIR__ . '/includes/layout.php';

if (current_user() !== null) {
    redirect(url('index.php'));
}

$error = null;
$name = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = '会话已过期，请刷新页面后重试';
    } else {
        [$tsOk, $tsError] = recaptcha_verify((string)($_POST['g-recaptcha-response'] ?? ''));

        if (!$tsOk) {
            $error = $tsError;
        } else {
            $name = trim((string)($_POST['name'] ?? ''));
            $password = (string)($_POST['password'] ?? '');

            if ($name === '' || $password === '') {
                $error = '请输入用户名和密码';
            } else {
                [$ok, $msg] = user_login($name, $password);
                if ($ok) {
                    redirect(url('index.php'));
                }
                $error = $msg;

                // 被封禁的账号引导到解封申诉页
                if (function_exists('ban_session_state') && ban_session_state() !== null) {
                    redirect(url('banned.php'));
                }
            }
        }
    }
}

$csrf = csrf_token();

auth_page_start([
    'title'    => '登录',
    'heading'  => '欢迎回来',
    'subtitle' => '使用游戏内账号登录，继续记录你的旋律。',
    'kicker'   => 'NIGHTCORD CONSOLE · LOGIN',
]);
?>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('login.php')) ?>" class="form" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

    <div class="field">
        <label for="name">用户名</label>
        <input type="text" id="name" name="name" value="<?= e($name) ?>" required autofocus
               autocomplete="username" placeholder="游戏内用户名" maxlength="16">
    </div>

    <div class="field">
        <label for="password">密码</label>
        <input type="password" id="password" name="password" required
               autocomplete="current-password" placeholder="输入密码">
    </div>

    <?php render_recaptcha_widget(); ?>

    <button type="submit" class="btn btn-primary btn-block">登 录</button>
</form>

<div class="auth-foot">
    <a href="<?= e(url('forgot-password.php')) ?>">忘记密码？</a>
    <span class="foot-divider">·</span>
    <a href="<?= e(url('banned.php')) ?>">账号被封禁？前往申诉</a>
</div>

<div class="auth-foot">
    <span>还没有账号？</span>
    <a href="<?= e(url('register.php')) ?>">立即注册</a>
</div>

<div class="auth-note">
    <?= nav_icon('clock') ?>
    <span>25:00 —— 夜深了也没关系，服务器一直亮着。</span>
</div>

<?php render_recaptcha_reset_after_post(); ?>
<?php auth_page_end(); ?>

<?php
declare(strict_types=1);

/**
 * 注册页：邮箱验证码（Resend.com）→ 邀请码 → 创建账号
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/invite.php';
require_once __DIR__ . '/includes/recaptcha.php';
require_once __DIR__ . '/includes/layout.php';

if (current_user() !== null) {
    redirect(url('index.php'));
}

$error = null;
$email = '';
$name = '';
$inviteCode = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        $error = '会话已过期，请刷新页面后重试';
    } else {
        $email = trim((string)($_POST['email'] ?? ''));
        $code = trim((string)($_POST['code'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $inviteCode = trim((string)($_POST['invite_code'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $password2 = (string)($_POST['password2'] ?? '');

        [$tsOk, $tsError] = recaptcha_verify((string)($_POST['g-recaptcha-response'] ?? ''));

        if (!$tsOk) {
            $error = $tsError;
        } elseif ($inviteCode === '') {
            $error = '请输入邀请码';
        } elseif ($password !== $password2) {
            $error = '两次输入的密码不一致';
        } else {
            app_session_start();
            $vc = $_SESSION['verify_code'] ?? null;

            if (!is_array($vc)
                || empty($vc['code']) || empty($vc['email']) || empty($vc['expires'])
                || !isset($vc['attempts'])) {
                $error = '请先获取邮箱验证码';
            } elseif (!hash_equals((string)$vc['email'], $email)) {
                $error = '验证码与邮箱不匹配，请重新获取';
            } elseif ((int)$vc['expires'] < time()) {
                $error = '验证码已过期，请重新获取';
                unset($_SESSION['verify_code']);
            } elseif ((int)$vc['attempts'] >= 5) {
                $error = '验证码错误次数过多，请重新获取';
                unset($_SESSION['verify_code']);
            } elseif (!hash_equals((string)$vc['code'], hash('sha256', $code))) {
                $_SESSION['verify_code']['attempts'] = (int)$vc['attempts'] + 1;
                $error = '验证码错误';
            } else {
                invite_table_init();

                $claim = function (PDO $db, int $userId) use ($inviteCode): array {
                    return invite_claim($db, $inviteCode, $userId);
                };

                [$ok, $msg] = user_register($name, $password, $email, $claim);
                if ($ok) {
                    unset($_SESSION['verify_code']);
                    flash_set('success', '注册成功，欢迎 ' . $name . '！');
                    redirect(url('index.php'));
                }
                $error = $msg;
            }
        }
    }
}

$csrf = csrf_token();

auth_page_start([
    'title'    => '注册',
    'heading'  => '创建账号',
    'subtitle' => '需要邮箱验证码与有效邀请码，完成后即可进入 Nightcord 控制台。',
    'kicker'   => 'NIGHTCORD CONSOLE · REGISTER',
]);
?>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('register.php')) ?>" class="form" novalidate>
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">

    <div class="field">
        <label for="email">邮箱</label>
        <div class="field-row">
            <input type="email" id="email" name="email" value="<?= e($email) ?>" required
                   autocomplete="email" placeholder="name@example.com" maxlength="64">
            <button type="button" id="send-code-btn" class="btn btn-ghost"
                    data-endpoint="<?= e(url('api/send_code.php')) ?>">发送验证码</button>
        </div>
        <p class="hint">验证码将发送至该邮箱（通过 Resend.com）</p>
    </div>

    <div class="field">
        <label for="code">邮箱验证码</label>
        <input type="text" id="code" name="code" required inputmode="numeric"
               pattern="[0-9]{6}" placeholder="6 位数字验证码" maxlength="6" autocomplete="one-time-code">
    </div>

    <div class="field">
        <label for="invite_code">邀请码</label>
        <div class="field-row">
            <input type="text" id="invite_code" name="invite_code" value="<?= e($inviteCode) ?>" required
                   autocomplete="off" placeholder="请输入邀请码" maxlength="32">
            <a class="btn btn-ghost" href="https://shop.xiaoxinww.xin/cat/3"
               target="_blank" rel="noopener noreferrer">获取邀请码</a>
        </div>
        <p class="hint">需要有效邀请码才能注册</p>
    </div>

    <div class="field">
        <label for="name">用户名</label>
        <input type="text" id="name" name="name" value="<?= e($name) ?>" required
               autocomplete="username" placeholder="3-16 个字符（游戏内用户名）" maxlength="16">
    </div>

    <div class="field-row">
        <div class="field">
            <label for="password">密码</label>
            <input type="password" id="password" name="password" required
                   autocomplete="new-password" placeholder="8-32 个字符" minlength="8" maxlength="32">
        </div>
        <div class="field">
            <label for="password2">确认密码</label>
            <input type="password" id="password2" name="password2" required
                   autocomplete="new-password" placeholder="再次输入密码" minlength="8" maxlength="32">
        </div>
    </div>

    <?php render_recaptcha_widget(); ?>

    <button type="submit" class="btn btn-primary btn-block">注 册</button>
</form>

<div class="auth-foot">
    <span>已有账号？</span>
    <a href="<?= e(url('login.php')) ?>">返回登录</a>
</div>

<div class="auth-note">
    <?= nav_icon('spark') ?>
    <span>注册成功后，你的 PTT 与 #框名次会自动出现在排行榜中。</span>
</div>

<?php render_recaptcha_reset_after_post(); ?>
<?php auth_page_end(); ?>

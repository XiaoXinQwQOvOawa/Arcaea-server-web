<?php
declare(strict_types=1);

/**
 * 解封申诉页（新增）
 *
 * 被封禁的用户在登录失败或会话被踢出后会进入这里，可以：
 * - 查看自己的封禁类型与原因
 * - 提交一次申诉（每个账号只能提交一次，UNIQUE(user_id) 保证）
 * - 查看申诉的处理状态
 *
 * 身份验证：
 * - 从登录页带着正确密码跳转而来（临时封禁）→ 已证明身份
 * - 登录时密码不匹配（永久封禁密码已清空）→ 需输入绑定邮箱证明身份
 * - 直接访问本页 → 输入 用户名 + 绑定邮箱 定位账号
 *
 * 申诉提交后会向管理员邮箱发送通知邮件（附带申诉管理页链接与申诉内容）。
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/ban.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/recaptcha.php';
require_once __DIR__ . '/includes/layout.php';

/* ============================ 请求处理 ============================ */

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    if (!csrf_check()) {
        $error = '会话已过期，请刷新页面后重试';
    } elseif ($action === 'lookup') {
        // 未带会话访问：用户名 + 绑定邮箱 定位被封账号
        $user = ban_verify_identity_by_email(
            trim((string)($_POST['name'] ?? '')),
            trim((string)($_POST['email'] ?? ''))
        );
        if ($user !== null) {
            redirect(url('banned.php'));
        }
        $error = '账号不存在、未被封禁，或绑定邮箱不匹配';
    } elseif ($action === 'verify') {
        // 已定位账号但身份未证明：输入绑定邮箱
        $state = ban_session_state();
        if ($state === null) {
            redirect(url('banned.php'));
        }
        $email = trim((string)($_POST['email'] ?? ''));
        $bound = strtolower(trim((string)($state['user']['email'] ?? '')));
        if ($bound !== '' && strtolower($email) === $bound) {
            app_session_start();
            $_SESSION['ban_uid_proven'] = true;
            redirect(url('banned.php'));
        }
        $error = $bound === ''
            ? '该账号未绑定邮箱，无法在线验证身份，请通过页面下方的管理员邮箱联系处理'
            : '绑定邮箱不匹配，请输入注册时使用的邮箱';
    } elseif ($action === 'appeal') {
        $state = ban_session_state();
        if ($state === null) {
            redirect(url('banned.php'));
        }
        if (!$state['proven']) {
            $error = '请先完成身份验证，再提交申诉';
        } else {
            [$tsOk, $tsError] = recaptcha_verify((string)($_POST['g-recaptcha-response'] ?? ''));
            if (!$tsOk) {
                $error = $tsError;
            } else {
                $user = $state['user'];
                $record = ban_record_active((int)$user['user_id']);
                [$ok, $msg, $appealId] = ban_appeal_create(
                    (int)$user['user_id'],
                    $record !== null ? (int)$record['id'] : 0,
                    (string)($_POST['content'] ?? ''),
                    trim((string)($_POST['contact'] ?? '')),
                    (string)($_SERVER['REMOTE_ADDR'] ?? '')
                );

                if (!$ok) {
                    $error = $msg;
                } else {
                    // 向管理员发送申诉通知邮件（附申诉管理页链接与申诉内容）
                    $info = ban_user_row_info($user);
                    $banTypeText = $info['permanent'] || ($info['banned'] && $info['until_ms'] === 0)
                        ? '永久封禁'
                        : '临时封禁，' . format_ms((string)$info['until_ms']) . ' 到期';
                    if ($record !== null && (int)$record['duration_days'] > 0) {
                        $banTypeText = '临时封禁 ' . (int)$record['duration_days'] . ' 天';
                    }

                    $mailFailed = false;
                    foreach (ban_admin_notify_emails() as $to) {
                        [$mailOk] = resend_send(
                            $to,
                            'Arcaea Server · 新的封禁申诉（' . (string)$user['name'] . '）',
                            resend_ban_appeal_html([
                                'name'            => (string)$user['name'],
                                'user_code'       => (string)$user['user_code'],
                                'ban_reason'      => $record !== null ? (string)$record['reason'] : '',
                                'ban_type_text'   => $banTypeText,
                                'content'         => trim((string)($_POST['content'] ?? '')),
                                'contact'         => trim((string)($_POST['contact'] ?? '')),
                                'created_at_text' => date('Y-m-d H:i'),
                                'admin_url'       => app_absolute_url('admin/appeals.php?id=' . $appealId),
                            ])
                        );
                        if ($mailOk) {
                            ban_appeal_mark_notified($appealId);
                        } else {
                            $mailFailed = true;
                        }
                    }

                    $params = ['sent' => '1'];
                    if ($mailFailed) {
                        $params['mail'] = '0';
                    }
                    redirect(url('banned.php?' . http_build_query($params)));
                }
            }
        }
    }
}

/* ============================ 页面状态 ============================ */

$state = ban_session_state();

$csrf = csrf_token();
$adminContact = ban_admin_contact_email();

auth_page_start([
    'title'    => '解封申诉',
    'heading'  => $state !== null ? '账号封禁申诉' : '封禁状态查询',
    'subtitle' => $state !== null
        ? '你的账号目前处于封禁状态。如果你认为存在误会，可以在这里提交一次申诉。'
        : '输入用户名与绑定邮箱，查询封禁状态并发起申诉。',
    'kicker'   => 'NIGHTCORD CONSOLE · APPEAL',
]);
?>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<?php if ((string)($_GET['sent'] ?? '') === '1'): ?>
    <div class="alert alert-success">
        申诉已提交，管理员会尽快处理，处理结果会通过申诉状态展示。
        <?php if ((string)($_GET['mail'] ?? '') === '0'): ?>
            （通知邮件发送失败，但申诉已记录，管理员可在后台看到）
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($state === null): ?>
    <?php /* ---------- 状态 A：没有会话，输入用户名 + 绑定邮箱定位账号 ---------- */ ?>
    <form method="post" action="<?= e(url('banned.php')) ?>" class="form" novalidate>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="lookup">

        <div class="field">
            <label for="name">用户名</label>
            <input type="text" id="name" name="name" required autofocus
                   autocomplete="username" placeholder="游戏内用户名" maxlength="16">
        </div>

        <div class="field">
            <label for="email">绑定邮箱</label>
            <input type="email" id="email" name="email" required
                   autocomplete="email" placeholder="注册时使用的邮箱" maxlength="64">
        </div>

        <button type="submit" class="btn btn-primary btn-block">查询封禁状态</button>
    </form>

    <div class="auth-foot">
        <span>想起密码了？</span>
        <a href="<?= e(url('login.php')) ?>">返回登录</a>
    </div>

    <?php if ($adminContact !== ''): ?>
        <div class="auth-note">
            <?= nav_icon('shield') ?>
            <span>无法通过邮箱验证？联系管理员：<a href="mailto:<?= e($adminContact) ?>"><?= e($adminContact) ?></a></span>
        </div>
    <?php endif; ?>

<?php else: ?>
    <?php
    $user = $state['user'];
    $info = ban_user_row_info($user);
    $record = ban_record_active((int)$user['user_id']);
    $appeal = ban_appeal_find_by_user((int)$user['user_id']);
    $boundEmail = trim((string)($user['email'] ?? ''));

    $banReason = $record !== null && trim((string)$record['reason']) !== ''
        ? (string)$record['reason']
        : '未填写';

    $autoLending = $record !== null && (string)($record['ban_source'] ?? '') === 'auto_lending';

    if ($info['permanent']) {
        $banTypeText = '永久封禁';
    } elseif ($record !== null && (int)$record['duration_days'] > 0) {
        $banTypeText = '临时封禁 ' . (int)$record['duration_days'] . ' 天';
    } else {
        $remainSec = (int)ceil(($info['until_ms'] - (int)round(microtime(true) * 1000)) / 1000);
        $banTypeText = '临时封禁，剩余 ' . format_duration($remainSec);
    }

    // 临时封禁的解封时间（登录风控文案里也要用）
    $unbanText = !$info['permanent'] && $info['until_ms'] > 0
        ? date('Y-m-d H:i', intdiv($info['until_ms'], 1000))
        : '';
    ?>

    <?php if ($autoLending && $unbanText !== ''): ?>
        <div class="alert alert-warn">
            疑似出现账号出借情况，按要求已被封禁，解封时间：<?= e($unbanText) ?>，如有异议可提交申诉。
        </div>
    <?php endif; ?>

    <?php /* ---------- 封禁信息 ---------- */ ?>
    <div class="ban-brief">
        <div class="ban-brief-row">
            <span class="ban-brief-label">账号</span>
            <strong><?= e((string)$user['name']) ?></strong>
            <span class="mono muted-cell"><?= e((string)$user['user_code']) ?></span>
        </div>
        <div class="ban-brief-row">
            <span class="ban-brief-label">封禁类型</span>
            <span class="pill is-warn"><?= e($banTypeText) ?></span>
        </div>
        <div class="ban-brief-row">
            <span class="ban-brief-label">封禁原因</span>
            <span><?= e($banReason) ?></span>
        </div>
        <div class="ban-brief-row">
            <span class="ban-brief-label">封禁时间</span>
            <span><?= e(format_ms((string)($record['banned_at'] ?? ''))) ?></span>
        </div>
        <?php if ($unbanText !== ''): ?>
            <div class="ban-brief-row">
                <span class="ban-brief-label">解封时间</span>
                <span><?= e($unbanText) ?></span>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($appeal !== null): ?>
        <?php /* ---------- 已提交过申诉：展示状态，不再提供表单 ---------- */ ?>
        <?php
        $statusMap = [
            'pending'  => ['待处理', 'is-pending'],
            'accepted' => ['已通过', 'is-accepted'],
            'rejected' => ['已驳回', 'is-rejected'],
        ];
        [$statusText, $statusClass] = $statusMap[(string)$appeal['status']] ?? $statusMap['pending'];
        ?>
        <div class="alert alert-error appeal-alert">
            <strong>该账号已提交过申诉（<?= e($statusText) ?>）。</strong>
            每个账号只能申诉一次，无法再次提交。
        </div>

        <div class="ban-brief">
            <div class="ban-brief-row">
                <span class="ban-brief-label">申诉状态</span>
                <span class="appeal-status <?= e($statusClass) ?>"><?= e($statusText) ?></span>
            </div>
            <div class="ban-brief-row">
                <span class="ban-brief-label">提交时间</span>
                <span><?= e(format_ms((string)$appeal['created_at'])) ?></span>
            </div>
            <div class="ban-brief-row">
                <span class="ban-brief-label">申诉内容</span>
                <span class="appeal-content"><?= e((string)$appeal['content']) ?></span>
            </div>
            <?php if (trim((string)($appeal['admin_note'] ?? '')) !== ''): ?>
                <div class="ban-brief-row">
                    <span class="ban-brief-label">处理备注</span>
                    <span><?= e((string)$appeal['admin_note']) ?></span>
                </div>
            <?php endif; ?>
        </div>

    <?php elseif (!$state['proven']): ?>
        <?php /* ---------- 身份未证明：输入绑定邮箱 ---------- */ ?>
        <div class="alert alert-warn">
            为了保护账号安全，请输入该账号绑定的邮箱完成身份验证后，再提交申诉。
        </div>

        <?php if ($boundEmail !== ''): ?>
            <form method="post" action="<?= e(url('banned.php')) ?>" class="form" novalidate>
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="verify">

                <div class="field">
                    <label for="email">绑定邮箱</label>
                    <input type="email" id="email" name="email" required autofocus
                           autocomplete="email" placeholder="注册时使用的邮箱" maxlength="64">
                </div>

                <button type="submit" class="btn btn-primary btn-block">验证身份</button>
            </form>
        <?php else: ?>
            <div class="auth-note">
                <?= nav_icon('shield') ?>
                <span>该账号未绑定邮箱，无法在线验证身份。<?php if ($adminContact !== ''): ?>请联系管理员：<a href="mailto:<?= e($adminContact) ?>"><?= e($adminContact) ?></a><?php endif; ?></span>
            </div>
        <?php endif; ?>

    <?php else: ?>
        <?php /* ---------- 申诉表单 ---------- */ ?>
        <form method="post" action="<?= e(url('banned.php')) ?>" class="form" novalidate>
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="appeal">

            <div class="field">
                <label for="content">申诉内容（10-600 字）</label>
                <textarea id="content" name="content" rows="6" required
                          placeholder="请说明你认为封禁存在误判的理由，以及希望解封的诉求…"
                          maxlength="600"><?= e(trim((string)($_POST['content'] ?? ''))) ?></textarea>
            </div>

            <div class="field">
                <label for="contact">联系方式（选填，管理员可能会通过它联系你）</label>
                <input type="text" id="contact" name="contact" maxlength="100"
                       placeholder="QQ / 邮箱 / 其他联系方式"
                       value="<?= e(trim((string)($_POST['contact'] ?? '')) !== ''
                           ? trim((string)($_POST['contact'] ?? ''))
                           : $boundEmail) ?>">
            </div>

            <?php render_recaptcha_widget(); ?>

            <button type="submit" class="btn btn-primary btn-block">提交申诉</button>
        </form>

        <div class="auth-note">
            <?= nav_icon('clock') ?>
            <span>每个账号只能提交一次申诉，请认真填写。提交后管理员会收到邮件通知。</span>
        </div>
    <?php endif; ?>

    <div class="auth-foot">
        <span>已解封？</span>
        <a href="<?= e(url('login.php')) ?>">返回登录</a>
    </div>

<?php endif; ?>

<?php render_recaptcha_reset_after_post(); ?>
<?php auth_page_end(); ?>

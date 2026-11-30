<?php
declare(strict_types=1);

/**
 * 管理后台 · 用户管理
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ban.php';
require_once __DIR__ . '/../includes/invite.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/admin_players.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/ranking.php';

require_admin();

$me = current_user();
$meId = $me !== null ? (int)$me['user_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
    } else {
        $action = (string)($_POST['action'] ?? '');
        $search = trim((string)($_POST['q'] ?? ''));
        $targetId = (int)($_POST['user_id'] ?? 0);
        $target = $targetId > 0 ? admin_user_by_id($targetId) : null;

        if ($action === 'create_user') {
            $inviteCode = trim((string)($_POST['invite_code'] ?? ''));
            $claim = null;
            if ($inviteCode !== '') {
                $claim = static function (PDO $db, int $userId) use ($inviteCode): array {
                    return invite_claim($db, $inviteCode, $userId);
                };
            }

            [$ok, $message] = admin_create_user([
                'name'      => (string)($_POST['name'] ?? ''),
                'password'  => (string)($_POST['password'] ?? ''),
                'email'     => (string)($_POST['email'] ?? ''),
            ], $claim);

            flash_set($ok ? 'success' : 'error', $message);
            if ($ok) {
                $search = trim((string)($_POST['name'] ?? ''));
            }
        } elseif ($action === 'ban_user') {
            if ($target === null) {
                flash_set('error', '该用户不存在');
            } elseif ($targetId === $meId) {
                flash_set('error', '不能封禁当前登录的管理员账号');
            } elseif (is_admin_user($targetId)) {
                flash_set('error', '不能封禁管理员账号');
            } else {
                $days = (int)($_POST['days'] ?? 0);
                if (!in_array($days, [0, 1, 3, 7, 30], true)) {
                    flash_set('error', '封禁时长不合法');
                } else {
                    [$ok, $message] = ban_apply($targetId, (string)($_POST['reason'] ?? ''), $days, $meId);
                    flash_set($ok ? 'success' : 'error', '「' . (string)$target['name'] . '」' . $message
                        . '。被封玩家登录时会进入解封申诉页，可提交一次申诉。');
                }
            }
        } elseif ($action === 'unban_user') {
            if ($target === null) {
                flash_set('error', '该用户不存在');
            } else {
                [$ok, $message, $newPassword] = ban_lift($targetId, $meId);
                if (!$ok) {
                    flash_set('error', $message);
                } else {
                    $flash = '已解封「' . (string)$target['name'] . '」';
                    $email = trim((string)($target['email'] ?? ''));
                    if ($email !== '') {
                        [$mailOk, $mailError] = resend_send(
                            $email,
                            'Arcaea Server · 你的账号已解封',
                            resend_unban_html((string)$target['name'], $newPassword)
                        );
                        $flash .= $mailOk ? '，已邮件通知玩家' : '，但通知邮件发送失败：' . $mailError;
                    }
                    if ($newPassword !== null) {
                        $flash .= '。临时密码：' . $newPassword . '（请转告玩家并提醒其尽快修改）';
                    }
                    flash_set('success', $flash);
                }
            }
        } elseif ($action === 'delete_user') {
            [$ok, $message] = admin_delete_user((string)($_POST['identifier'] ?? ''));
            flash_set($ok ? 'success' : 'error', $message);
        } else {
            flash_set('error', '未知操作');
        }

        $params = [];
        if ($search !== '') {
            $params['q'] = $search;
        }
        redirect(url('admin/users.php' . ($params !== [] ? '?' . http_build_query($params) : '')));
    }
}

$q = trim((string)($_GET['q'] ?? ''));
$pageSize = 20;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = admin_user_count($q);
$totalPages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$users = admin_user_list($q, $pageSize, $offset);
$csrf = csrf_token();
$banRecords = ban_record_map(array_map(static fn ($u) => (int)$u['user_id'], $users));
$pendingAppeals = ban_appeal_pending_count();

$stats = admin_stats();

$pageUrl = function (int $targetPage) use ($q): string {
    $params = ['page' => max(1, $targetPage)];
    if ($q !== '') {
        $params['q'] = $q;
    }
    return url('admin/users.php?' . http_build_query($params));
};

page_start([
    'title'    => '用户管理',
    'heading'  => '用户管理',
    'eyebrow'  => 'ADMIN · USERS',
    'subtitle' => '创建账号、搜索玩家、封禁 / 解封，或删除账号及其全部数据。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">USER DATABASE</span>
        <h2>管理服务器玩家</h2>
        <p>封禁会立即让游戏与网站登录失效，被封玩家可以在解封申诉页提交一次申诉。删除账号不可恢复。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= (int)$stats['users_total'] ?></span>
        <span class="big-number-label">注册用户</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('users'); ?>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">CREATE USER</span>
            <h3>创建用户</h3>
        </div>
        <?= nav_icon('user') ?>
    </div>

    <form method="post" action="<?= e(url('admin/users.php')) ?>" class="form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="create_user">
        <input type="hidden" name="q" value="<?= e($q) ?>">

        <div class="form-row">
            <div class="field">
                <label for="create-name">用户名</label>
                <input type="text" id="create-name" name="name" required minlength="3" maxlength="16"
                       autocomplete="off" placeholder="3-16 个字符（游戏内用户名）">
            </div>
            <div class="field">
                <label for="create-email">邮箱（选填）</label>
                <input type="email" id="create-email" name="email" maxlength="64"
                       autocomplete="off" placeholder="用于玩家自助找回密码">
            </div>
        </div>

        <div class="field">
            <label for="create-password">初始密码（选填）</label>
            <input type="password" id="create-password" name="password"
                   autocomplete="new-password" placeholder="8-32 个字符">
            <p class="form-hint">留空则自动生成，创建成功后只显示一次；好友码会自动随机生成。</p>
        </div>

        <div class="field">
            <label for="create-invite">邀请码（选填）</label>
            <input type="text" id="create-invite" name="invite_code" maxlength="32"
                   autocomplete="off" placeholder="填写后该邀请码会被标记为已使用">
        </div>

        <p class="form-hint">创建后账号可立即登录游戏与网站，不需要邮箱验证码。邮箱留空时玩家无法自助找回密码。</p>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">创建用户</button>
        </div>
    </form>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">SEARCH</span>
            <h3>查找玩家</h3>
        </div>
        <span class="card-head-meta">
            <?php if ($pendingAppeals > 0): ?>
                <a class="text-link" href="<?= e(url('admin/appeals.php')) ?>">
                    待处理申诉 <?= (int)$pendingAppeals ?> <?= nav_icon('arrow') ?>
                </a>
            <?php endif; ?>
            <span class="pill"><?= (int)$total ?> 条结果</span>
        </span>
    </div>

    <form class="filter-bar" method="get" action="<?= e(url('admin/users.php')) ?>">
        <label class="search-box">
            <?= nav_icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="user_id / 用户名 / 好友码">
        </label>
        <button type="submit" class="btn btn-ghost">搜索</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-quiet" href="<?= e(url('admin/users.php')) ?>">重置</a>
        <?php endif; ?>
    </form>

    <?php if ($users === []): ?>
        <?php render_empty_state('没有找到玩家', $q !== '' ? '换一个关键词再试试。' : '数据库里还没有用户。', 'users'); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>UID</th>
                    <th>玩家</th>
                    <th>PTT</th>
                    <th>段位</th>
                    <th>状态</th>
                    <th>注册时间</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $target): ?>
                    <?php
                    $isSelf = $me !== null && (int)$me['user_id'] === (int)$target['user_id'];
                    $isTargetAdmin = !empty($target['is_admin']);
                    $targetBanned = !empty($target['is_banned']);
                    $targetRecord = $banRecords[(int)$target['user_id']] ?? null;
                    $targetReason = $targetRecord !== null && trim((string)$targetRecord['reason']) !== ''
                        ? (string)$targetRecord['reason'] : '';
                    ?>
                    <tr class="<?= $isSelf ? 'is-me' : '' ?>">
                        <td class="mono"><?= (int)$target['user_id'] ?></td>
                        <td>
                            <span class="player-cell">
                                <?php render_avatar((string)$target['name'], user_qq((int)$target['user_id']), 'avatar avatar-xs'); ?>
                                <a class="player-name" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$target['name']]))) ?>">
                                    <?= e((string)$target['name']) ?>
                                </a>
                                <?php if ($isTargetAdmin): ?><span class="mini-badge">ADMIN</span><?php endif; ?>
                                <?php if ($isSelf): ?><span class="mini-badge is-muted">你</span><?php endif; ?>
                            </span>
                            <span class="player-email"><?= e((string)($target['email'] ?? '')) ?></span>
                        </td>
                        <td><?php render_ptt_plate((float)$target['rating_ptt'], 'sm'); ?></td>
                        <td><span class="frame-chip frame-<?= e($target['frame']['key']) ?>"><?= e(ptt_frame_label($target['frame'])) ?></span></td>
                        <td>
                            <?php if ($targetBanned): ?>
                                <span class="status-dot is-banned"
                                      title="<?= $targetReason !== '' ? '封禁原因：' . e($targetReason) : '未填写封禁原因' ?>">已封禁</span>
                            <?php else: ?>
                                <span class="status-dot is-ok">正常</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted-cell"><?= e(format_ms_date((string)$target['join_date'])) ?></td>
                        <td>
                            <?php if ($isSelf): ?>
                                <span class="muted-cell">当前账号</span>
                            <?php else: ?>
                                <span class="action-group">
                                    <?php if ($targetBanned): ?>
                                        <form method="post" action="<?= e(url('admin/users.php')) ?>" class="inline-form">
                                            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                            <input type="hidden" name="action" value="unban_user">
                                            <input type="hidden" name="q" value="<?= e($q) ?>">
                                            <input type="hidden" name="user_id" value="<?= (int)$target['user_id'] ?>">
                                            <button type="submit" class="btn btn-ghost btn-sm"
                                                    onclick="return confirm('确认解封 <?= e((string)$target['name']) ?>？永久封禁的账号会生成临时密码并邮件通知玩家。')">
                                                解封
                                            </button>
                                        </form>
                                    <?php elseif (!$isTargetAdmin): ?>
                                        <button type="button" class="btn btn-danger btn-sm"
                                                data-ban-user="<?= (int)$target['user_id'] ?>"
                                                data-ban-name="<?= e((string)$target['name']) ?>">
                                            封禁
                                        </button>
                                    <?php endif; ?>
                                    <form method="post" action="<?= e(url('admin/users.php')) ?>" class="inline-form">
                                        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                        <input type="hidden" name="action" value="delete_user">
                                        <input type="hidden" name="q" value="<?= e($q) ?>">
                                        <input type="hidden" name="identifier" value="<?= (int)$target['user_id'] ?>">
                                        <button type="submit" class="btn btn-danger btn-sm"
                                                onclick="return confirm('确认删除账号 <?= e((string)$target['name']) ?> 及其全部数据？此操作不可恢复！')">
                                            删除
                                        </button>
                                    </form>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($page, $totalPages, $pageUrl); ?>
    <?php endif; ?>
</section>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">BAN &amp; DANGER ZONE</span>
            <h3>封禁与删除账号说明</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>「封禁」支持永久封禁或临时封禁 1 / 3 / 7 / 30 天，立即让游戏端与网站端登录失效。</li>
        <li><span class="note-dot"></span>永久封禁会清空登录密码；解封时系统会生成临时密码，并邮件通知玩家（绑定了邮箱时）。</li>
        <li><span class="note-dot"></span>被封玩家登录时会进入解封申诉页，每个账号只能提交一次申诉；提交后管理员会收到邮件通知。</li>
        <li><span class="note-dot"></span>申诉统一在 <a class="text-link" href="<?= e(url('admin/appeals.php')) ?>">封禁申诉</a> 页处理，不能封禁管理员账号。</li>
        <li><span class="note-dot"></span>删除账号会清理 user、login、best_score、recent30 等主库表与日志库成绩，并释放邀请码，此操作不可恢复。</li>
        <li><span class="note-dot"></span>不能删除当前登录的管理员账号，避免把自己锁在门外。</li>
    </ul>
</section>

<dialog class="ban-dialog" id="ban-dialog">
    <form method="post" action="<?= e(url('admin/users.php')) ?>" class="form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="ban_user">
        <input type="hidden" name="q" value="<?= e($q) ?>">
        <input type="hidden" name="user_id" id="ban-user-id" value="">

        <div class="dialog-head">
            <div>
                <span class="eyebrow">BAN USER</span>
                <h3>封禁 <span id="ban-user-name"></span></h3>
            </div>
            <button type="button" class="icon-btn dialog-close" aria-label="关闭"><?= nav_icon('arrow') ?></button>
        </div>

        <div class="field">
            <label for="ban-days">封禁时长</label>
            <select id="ban-days" name="days">
                <option value="0">永久封禁</option>
                <option value="1">临时封禁 1 天</option>
                <option value="3">临时封禁 3 天</option>
                <option value="7">临时封禁 7 天</option>
                <option value="30">临时封禁 30 天</option>
            </select>
        </div>

        <div class="field">
            <label for="ban-reason">封禁原因（会展示给被封玩家，选填）</label>
            <textarea id="ban-reason" name="reason" rows="3" maxlength="200"
                      placeholder="例如：使用第三方软件修改成绩"></textarea>
        </div>

        <p class="form-hint">封禁立即生效；被封玩家登录时会进入解封申诉页，每个账号只能提交一次申诉，提交后你会收到邮件通知。</p>

        <div class="form-actions">
            <button type="button" class="btn btn-quiet" data-cancel>取消</button>
            <button type="submit" class="btn btn-danger">确认封禁</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    'use strict';
    var dialog = document.getElementById('ban-dialog');
    if (!dialog || typeof dialog.showModal !== 'function') {
        return;
    }

    var idInput = document.getElementById('ban-user-id');
    var nameSpan = document.getElementById('ban-user-name');

    document.querySelectorAll('[data-ban-user]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!idInput || !nameSpan) {
                return;
            }
            idInput.value = btn.getAttribute('data-ban-user') || '';
            nameSpan.textContent = btn.getAttribute('data-ban-name') || '';
            dialog.showModal();
        });
    });

    dialog.querySelectorAll('[data-cancel], .dialog-close').forEach(function (btn) {
        btn.addEventListener('click', function () {
            dialog.close();
        });
    });

    dialog.addEventListener('click', function (event) {
        // 点击遮罩区域关闭
        if (event.target === dialog) {
            dialog.close();
        }
    });
})();
</script>

<?php page_end(); ?>

<?php
declare(strict_types=1);

/**
 * 管理后台 · 封禁申诉
 *
 * 处理玩家提交的封禁申诉：
 * - 通过并解封（永久封禁会自动生成临时密码并邮件通知玩家）
 * - 驳回申诉（可附处理备注）
 * - 删除申诉记录（重置该账号的申诉机会）
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ban.php';
require_once __DIR__ . '/../includes/mailer.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();

$me = current_user();
$meId = $me !== null ? (int)$me['user_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
    } else {
        $action = (string)($_POST['action'] ?? '');
        $appealId = (int)($_POST['appeal_id'] ?? 0);

        // 处理后回到原来的过滤视图（参数白名单重建，避免开放跳转）
        $backParams = [];
        $backStatus = (string)($_POST['back_status'] ?? 'all');
        if (in_array($backStatus, ['pending', 'accepted', 'rejected'], true)) {
            $backParams['status'] = $backStatus;
        }
        $backPage = max(1, (int)($_POST['back_page'] ?? 1));
        if ($backPage > 1) {
            $backParams['page'] = $backPage;
        }
        $backUrl = $backParams !== []
            ? url('admin/appeals.php?' . http_build_query($backParams))
            : url('admin/appeals.php');

        $appeal = $appealId > 0 ? ban_appeal_get($appealId) : null;

        if ($action === 'accept') {
            if ($appeal === null) {
                flash_set('error', '申诉不存在');
            } elseif ((string)$appeal['status'] !== 'pending') {
                flash_set('error', '该申诉已被处理过');
            } else {
                [$ok, $message, $newPassword] = ban_lift((int)$appeal['user_id'], $meId);
                if (!$ok) {
                    flash_set('error', $message);
                } else {
                    ban_appeal_set_status($appealId, 'accepted', $meId, trim((string)($_POST['note'] ?? '')));

                    // 邮件通知玩家（绑定邮箱存在时）
                    $mailNote = '';
                    $email = trim((string)($appeal['email'] ?? ''));
                    if ($email !== '') {
                        [$mailOk, $mailError] = resend_send(
                            $email,
                            'Arcaea Server · 你的账号已解封',
                            resend_unban_html((string)$appeal['name'], $newPassword)
                        );
                        $mailNote = $mailOk ? '，已邮件通知玩家' : '，但通知玩家失败：' . $mailError;
                    }

                    $flash = '已通过申诉并解封「' . (string)$appeal['name'] . '」' . $mailNote;
                    if ($newPassword !== null) {
                        $flash .= '。临时密码：' . $newPassword . '（请转告玩家并提醒其尽快修改）';
                    }
                    flash_set('success', $flash);
                }
            }
        } elseif ($action === 'reject') {
            if ($appeal === null) {
                flash_set('error', '申诉不存在');
            } elseif ((string)$appeal['status'] !== 'pending') {
                flash_set('error', '该申诉已被处理过');
            } else {
                $ok = ban_appeal_set_status($appealId, 'rejected', $meId, trim((string)($_POST['note'] ?? '')));
                flash_set($ok ? 'success' : 'error', $ok
                    ? '已驳回「' . (string)$appeal['name'] . '」的申诉'
                    : '操作失败，请稍后重试');
            }
        } elseif ($action === 'delete_appeal') {
            $ok = $appealId > 0 && ban_appeal_delete($appealId);
            flash_set($ok ? 'success' : 'error', $ok
                ? '申诉记录已删除，该账号可以重新提交申诉'
                : '删除失败，请稍后重试');
        } else {
            flash_set('error', '未知操作');
        }

        redirect($backUrl);
    }
}

/* ============================ 列表 ============================ */

$statusFilter = (string)($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'pending', 'accepted', 'rejected'], true)) {
    $statusFilter = 'all';
}

$focusId = (int)($_GET['id'] ?? 0);
$pageSize = 10;
$page = max(1, (int)($_GET['page'] ?? 1));

if ($focusId > 0) {
    $appeals = [];
    $focus = ban_appeal_get($focusId);
    if ($focus !== null) {
        $appeals = [$focus];
    }
    $total = count($appeals);
    $totalPages = 1;
} else {
    $total = ban_appeal_count($statusFilter === 'all' ? null : $statusFilter);
    $totalPages = max(1, (int)ceil($total / $pageSize));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $pageSize;
    $appeals = ban_appeal_list($statusFilter === 'all' ? null : $statusFilter, $pageSize, $offset);
}

$pendingCount = ban_appeal_pending_count();
$csrf = csrf_token();

$pageUrl = function (int $targetPage) use ($statusFilter): string {
    $params = ['page' => max(1, $targetPage)];
    if ($statusFilter !== 'all') {
        $params['status'] = $statusFilter;
    }
    return url('admin/appeals.php?' . http_build_query($params));
};

$statusMeta = [
    'pending'  => ['label' => '待处理', 'class' => 'is-pending'],
    'accepted' => ['label' => '已通过', 'class' => 'is-accepted'],
    'rejected' => ['label' => '已驳回', 'class' => 'is-rejected'],
];

page_start([
    'title'    => '封禁申诉',
    'heading'  => '封禁申诉',
    'eyebrow'  => 'ADMIN · APPEALS',
    'subtitle' => '处理玩家提交的封禁申诉，通过后自动解封并邮件通知玩家。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">BAN APPEALS</span>
        <h2>封禁申诉</h2>
        <p>每个账号只能提交一次申诉。通过申诉会自动解封；永久封禁的账号解封时会生成临时密码并邮件通知玩家。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= (int)$pendingCount ?></span>
        <span class="big-number-label">待处理申诉</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('appeals'); ?>

<?php if ($focusId > 0 && $appeals === []): ?>
    <section class="card">
        <?php render_empty_state('申诉不存在', '邮件里的链接可能已失效，或该申诉已被删除。', 'shield'); ?>
    </section>
<?php else: ?>
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow"><?= $focusId > 0 ? 'FROM EMAIL LINK' : 'INBOX' ?></span>
                <h3><?= $focusId > 0 ? '邮件直达的申诉' : '申诉列表' ?></h3>
            </div>
            <div class="appeal-filter">
                <?php
                $filters = [
                    'all'      => '全部（' . ban_appeal_count(null) . '）',
                    'pending'  => '待处理（' . ban_appeal_count('pending') . '）',
                    'accepted' => '已通过（' . ban_appeal_count('accepted') . '）',
                    'rejected' => '已驳回（' . ban_appeal_count('rejected') . '）',
                ];
                foreach ($filters as $key => $label):
                    $active = $statusFilter === $key;
                    $href = $key === 'all' ? url('admin/appeals.php') : url('admin/appeals.php?status=' . $key);
                    ?>
                    <a class="filter-chip<?= $active ? ' is-active' : '' ?>" href="<?= e($href) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>
        </div>

        <?php if ($appeals === []): ?>
            <?php render_empty_state(
                '没有申诉记录',
                $statusFilter === 'pending' ? '没有待处理的申诉，节奏刚刚好。' : '这里还空着。',
                'shield'
            ); ?>
        <?php else: ?>
            <div class="appeal-list">
                <?php foreach ($appeals as $appeal): ?>
                    <?php
                    $appealId = (int)$appeal['id'];
                    $status = (string)$appeal['status'];
                    $meta = $statusMeta[$status] ?? ['label' => '待处理', 'class' => 'is-pending'];
                    $statusLabel = (string)$meta['label'];
                    $statusClass = (string)$meta['class'];

                    // 当前是否仍处于封禁状态（封禁申诉期间可能已被管理员手动解封）
                    $stillBanned = null;
                    if ($appeal['user_id'] !== null) {
                        $stillBanned = user_ban_message([
                            'ban_flag' => $appeal['ban_flag'],
                            'password' => $appeal['password'],
                        ]) !== null;
                    }

                    $banTypeText = '—';
                    if ((string)($appeal['ban_type'] ?? '') === 'temporary' && (int)($appeal['duration_days'] ?? 0) > 0) {
                        $banTypeText = '临时封禁 ' . (int)$appeal['duration_days'] . ' 天';
                    } elseif ((string)($appeal['ban_type'] ?? '') === 'permanent') {
                        $banTypeText = '永久封禁';
                    } elseif ($stillBanned !== null) {
                        $info = ban_user_row_info([
                            'ban_flag' => $appeal['ban_flag'],
                            'password' => $appeal['password'],
                        ]);
                        $banTypeText = $info['permanent'] ? '永久封禁'
                            : ($info['until_ms'] > 0 ? '临时封禁（' . format_ms((string)$info['until_ms']) . ' 到期）' : '封禁中');
                    }

                    $banReason = trim((string)($appeal['ban_reason'] ?? ''));
                    ?>
                    <article class="appeal-item <?= $status === 'pending' ? 'is-pending' : '' ?>" id="appeal-<?= $appealId ?>">
                        <div class="appeal-item-head">
                            <span class="player-cell">
                                <?php render_avatar((string)($appeal['name'] ?? '?'), user_qq((int)($appeal['user_id'] ?? 0)), 'avatar avatar-sm'); ?>
                                <a class="player-name"
                                   href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)($appeal['name'] ?? '')]))) ?>">
                                    <?= e((string)($appeal['name'] ?? '未知用户')) ?>
                                </a>
                                <span class="mono muted-cell"><?= e((string)($appeal['user_code'] ?? '')) ?></span>
                            </span>
                            <span class="appeal-item-meta">
                                <span class="appeal-status <?= e($statusClass) ?>"><?= e($statusLabel) ?></span>
                                <span class="muted-cell"><?= e(format_ms((string)$appeal['created_at'])) ?></span>
                            </span>
                        </div>

                        <div class="appeal-grid">
                            <div class="appeal-fact">
                                <span class="appeal-fact-label">封禁类型</span>
                                <span><?= e($banTypeText) ?></span>
                            </div>
                            <div class="appeal-fact">
                                <span class="appeal-fact-label">封禁原因</span>
                                <span><?= e($banReason !== '' ? $banReason : '未填写') ?></span>
                            </div>
                            <div class="appeal-fact">
                                <span class="appeal-fact-label">当前状态</span>
                                <span class="<?= $stillBanned ? 'text-danger' : 'text-ok' ?>">
                                    <?= $stillBanned === null ? '用户已注销' : ($stillBanned ? '仍处于封禁' : '已解封') ?>
                                </span>
                            </div>
                            <div class="appeal-fact">
                                <span class="appeal-fact-label">联系方式</span>
                                <span><?= e(trim((string)($appeal['contact'] ?? '')) !== '' ? (string)$appeal['contact'] : '未填写') ?></span>
                            </div>
                        </div>

                        <div class="appeal-content">
                            <?= nl2br(e((string)$appeal['content'])) ?>
                        </div>

                        <?php if ($status !== 'pending'): ?>
                            <div class="appeal-handled">
                                <?= e($statusLabel) ?> · <?= e(format_ms((string)($appeal['handled_at'] ?? ''))) ?>
                                <?php if (trim((string)($appeal['admin_note'] ?? '')) !== ''): ?>
                                    · 备注：<?= e((string)$appeal['admin_note']) ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="appeal-actions">
                            <?php if ($status === 'pending' && $stillBanned): ?>
                                <form method="post" action="<?= e(url('admin/appeals.php')) ?>" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="accept">
                                    <input type="hidden" name="appeal_id" value="<?= $appealId ?>">
                                    <input type="hidden" name="back_status" value="<?= e($statusFilter) ?>">
                                    <input type="hidden" name="back_page" value="<?= $page ?>">
                                    <button type="submit" class="btn btn-primary btn-sm"
                                            onclick="return confirm('通过申诉并解封该账号？永久封禁的账号会生成临时密码并邮件通知玩家。')">
                                        通过并解封
                                    </button>
                                </form>
                                <form method="post" action="<?= e(url('admin/appeals.php')) ?>" class="inline-form">
                                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <input type="hidden" name="appeal_id" value="<?= $appealId ?>">
                                    <input type="hidden" name="back_status" value="<?= e($statusFilter) ?>">
                                    <input type="hidden" name="back_page" value="<?= $page ?>">
                                    <button type="submit" class="btn btn-ghost btn-sm"
                                            onclick="return confirm('驳回该申诉？玩家将无法再次申诉。')">驳回</button>
                                </form>
                            <?php endif; ?>
                            <form method="post" action="<?= e(url('admin/appeals.php')) ?>" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="delete_appeal">
                                <input type="hidden" name="appeal_id" value="<?= $appealId ?>">
                                <input type="hidden" name="back_status" value="<?= e($statusFilter) ?>">
                                <input type="hidden" name="back_page" value="<?= $page ?>">
                                <button type="submit" class="btn btn-quiet btn-sm"
                                        onclick="return confirm('删除申诉记录？删除后该账号可以重新提交申诉。')">删除记录</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <?php if ($focusId === 0): ?>
                <?php render_pagination($page, $totalPages, $pageUrl); ?>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">HOW IT WORKS</span>
            <h3>申诉流程说明</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>玩家在登录被封禁的账号后会进入解封申诉页（banned.php），每个账号只能提交一次申诉。</li>
        <li><span class="note-dot"></span>服务端登录风控：登录 IP 归属城市变化且设备不同时，自动封禁 30 天（来源 auto_lending），玩家会看到「疑似账号出借」提示并可申诉。</li>
        <li><span class="note-dot"></span>被封玩家不参与网站 PTT 榜与 #框榜，解封后自动恢复。</li>
        <li><span class="note-dot"></span>申诉提交后，系统会向 <code>config.php</code> 中 <code>ban_appeal.notify_emails</code> 配置的邮箱发送通知邮件（未配置时发给所有管理员账号的绑定邮箱）。</li>
        <li><span class="note-dot"></span>「通过并解封」会立即解除封禁；永久封禁的账号密码已被清空，解封时会生成临时密码并邮件通知玩家。</li>
        <li><span class="note-dot"></span>「驳回」后玩家不能再次申诉；如需重新给机会，可以删除申诉记录。</li>
    </ul>
</section>

<?php page_end(); ?>

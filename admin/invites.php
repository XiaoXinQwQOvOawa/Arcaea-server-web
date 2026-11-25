<?php
declare(strict_types=1);

/**
 * 管理后台 · 邀请码
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/invite.php';
require_once __DIR__ . '/../includes/layout.php';

require_admin();
invite_table_init();

$status = (string)($_GET['status'] ?? 'all');
if (!in_array($status, ['all', 'unused', 'used'], true)) {
    $status = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
    } else {
        $action = (string)($_POST['action'] ?? '');
        $postStatus = (string)($_POST['status'] ?? 'all');
        if (!in_array($postStatus, ['all', 'unused', 'used'], true)) {
            $postStatus = 'all';
        }

        if ($action === 'generate') {
            $count = (int)($_POST['count'] ?? 0);
            $note = (string)($_POST['note'] ?? '');
            [$ok, $message] = invite_batch_generate($count, (int)current_user()['user_id'], $note);
            flash_set($ok ? 'success' : 'error', (string)$message);
        } elseif ($action === 'delete_codes') {
            [$ok, $message] = invite_batch_delete((string)($_POST['codes'] ?? ''));
            flash_set($ok ? 'success' : 'error', (string)$message);
        } elseif ($action === 'delete_code') {
            [$ok, $message] = invite_batch_delete((string)($_POST['code'] ?? ''));
            flash_set($ok ? 'success' : 'error', (string)$message);
        } else {
            flash_set('error', '未知操作');
        }

        redirect(url('admin/invites.php?status=' . $postStatus));
    }
}

$pageSize = 30;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = invite_count($status);
$totalPages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;
$codes = invite_list($status, $pageSize, $offset);
$csrf = csrf_token();

$allTotal = invite_count('all');
$unusedTotal = invite_count('unused');
$usedTotal = invite_count('used');

$statusUrl = function (string $targetStatus) use ($page): string {
    $params = [];
    if ($targetStatus !== 'all') {
        $params['status'] = $targetStatus;
    }
    if ($page > 1) {
        $params['page'] = $page;
    }
    return url('admin/invites.php' . ($params !== [] ? '?' . http_build_query($params) : ''));
};

$pageUrl = function (int $targetPage) use ($status): string {
    $params = ['page' => max(1, $targetPage)];
    if ($status !== 'all') {
        $params['status'] = $status;
    }
    return url('admin/invites.php?' . http_build_query($params));
};

page_start([
    'title'    => '邀请码管理',
    'heading'  => '邀请码管理',
    'eyebrow'  => 'ADMIN · INVITES',
    'subtitle' => '批量生成、删除与查看邀请码使用情况。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">INVITE CODES</span>
        <h2>控制注册入口</h2>
        <p>邀请码为 12 位大写字母数字，使用后立即失效。删除已使用的邀请码不会影响对应账号。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= $unusedTotal ?></span>
        <span class="big-number-label">个未使用邀请码</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('invites'); ?>

<div class="stat-row stat-row-cards">
    <div class="stat-cell card"><span class="stat-label">邀请码总数</span><strong class="stat-number"><?= $allTotal ?></strong></div>
    <div class="stat-cell card"><span class="stat-label">未使用</span><strong class="stat-number accent"><?= $unusedTotal ?></strong></div>
    <div class="stat-cell card"><span class="stat-label">已使用</span><strong class="stat-number"><?= $usedTotal ?></strong></div>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">GENERATE</span>
                <h3>批量生成</h3>
            </div>
            <?= nav_icon('ticket') ?>
        </div>
        <form method="post" action="<?= e(url('admin/invites.php')) ?>" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="generate">
            <input type="hidden" name="status" value="<?= e($status) ?>">

            <div class="form-row">
                <div class="field">
                    <label for="count">生成数量（1-500）</label>
                    <input type="number" id="count" name="count" value="10" min="1" max="500" required>
                </div>
                <div class="field">
                    <label for="note">备注（可选）</label>
                    <input type="text" id="note" name="note" maxlength="50" placeholder="例如：玩家群 / 活动批次">
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">生成邀请码</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">DELETE</span>
                <h3>批量删除</h3>
            </div>
        </div>
        <form method="post" action="<?= e(url('admin/invites.php')) ?>" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="delete_codes">
            <input type="hidden" name="status" value="<?= e($status) ?>">

            <div class="field">
                <label for="codes">邀请码（多个用英文逗号分隔）</label>
                <textarea id="codes" name="codes" rows="3" placeholder="CODE1,CODE2,..."></textarea>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-danger"
                        onclick="return confirm('确认删除这些邀请码？')">删除邀请码</button>
            </div>
        </form>
    </section>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">LIST</span>
            <h3>邀请码列表</h3>
        </div>
        <div class="tabs">
            <a href="<?= e($statusUrl('all')) ?>" class="<?= $status === 'all' ? 'is-active' : '' ?>">全部</a>
            <a href="<?= e($statusUrl('unused')) ?>" class="<?= $status === 'unused' ? 'is-active' : '' ?>">未使用</a>
            <a href="<?= e($statusUrl('used')) ?>" class="<?= $status === 'used' ? 'is-active' : '' ?>">已使用</a>
        </div>
    </div>

    <?php if ($codes === []): ?>
        <?php render_empty_state('暂无邀请码', '先在上方批量生成一些邀请码。', 'ticket'); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>邀请码</th>
                    <th>备注</th>
                    <th>生成时间</th>
                    <th>使用者</th>
                    <th>使用时间</th>
                    <th>状态</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($codes as $code): ?>
                    <?php $used = $code['used_by'] !== null; ?>
                    <tr>
                        <td>
                            <span class="copy-line">
                                <strong class="mono"><?= e((string)$code['code']) ?></strong>
                                <button type="button" class="copy-btn copy-btn-icon" data-copy="<?= e((string)$code['code']) ?>" title="复制邀请码">
                                    <?= nav_icon('copy') ?>
                                </button>
                            </span>
                        </td>
                        <td><?= e((string)($code['note'] ?? '')) !== '' ? e((string)$code['note']) : '—' ?></td>
                        <td class="muted-cell"><?= e(format_ms((string)$code['created_at'])) ?></td>
                        <td>
                            <?php if ($used): ?>
                                <?= e((string)($code['used_by_name'] ?? '')) !== ''
                                    ? e((string)$code['used_by_name']) . '（UID ' . (int)$code['used_by'] . '）'
                                    : 'UID ' . (int)$code['used_by'] ?>
                            <?php else: ?>
                                <span class="muted-cell">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted-cell"><?= $used ? e(format_ms((string)$code['used_at'])) : '—' ?></td>
                        <td>
                            <span class="badge <?= $used ? 'badge-used' : 'badge-unused' ?>"><?= $used ? '已使用' : '未使用' ?></span>
                        </td>
                        <td>
                            <form method="post" action="<?= e(url('admin/invites.php')) ?>" class="inline-form">
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="action" value="delete_code">
                                <input type="hidden" name="status" value="<?= e($status) ?>">
                                <input type="hidden" name="code" value="<?= e((string)$code['code']) ?>">
                                <button type="submit" class="btn btn-quiet btn-sm"
                                        onclick="return confirm('确认删除该邀请码？')">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($page, $totalPages, $pageUrl); ?>
    <?php endif; ?>
</section>

<?php page_end(); ?>

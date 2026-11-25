<?php
declare(strict_types=1);

/**
 * 玩家档案（从排行榜进入）
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/ranking.php';

require_login();

$playerName = trim((string)($_GET['name'] ?? ''));
$player = null;

if ($playerName !== '') {
    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, rating_ptt, join_date, ban_flag, is_hide_rating
             FROM user WHERE name = :name'
        );
        $stmt->execute([':name' => $playerName]);
        $row = $stmt->fetch();
        if ($row !== false) {
            $player = $row;
        }
    } catch (Throwable $e) {
        $player = null;
    }
}

if ($player === null) {
    http_response_code(404);
    page_start([
        'title'    => '玩家不存在',
        'heading'  => '玩家档案',
        'eyebrow'  => 'PLAYER · NOT FOUND',
        'subtitle' => '没有找到这个玩家。',
        'active'   => 'ranking',
    ]);
    render_empty_state('玩家不存在', '这个玩家可能已被删除，或者链接有误。', 'user');
    echo '<div class="page-actions"><a class="btn btn-ghost" href="' . e(url('pages/ranking.php')) . '">返回排行榜</a></div>';
    page_end();
    exit;
}

$name = (string)$player['name'];
$ptt = (float)$player['rating_ptt'];
$hidden = (int)($player['is_hide_rating'] ?? 0) === 1;
$rank = $hidden ? null : world_user_rank((int)$player['user_id']);
$frame = ptt_frame_of($ptt);
$progress = ptt_frame_progress($ptt);
$isBanned = !empty($player['ban_flag']);
$isMe = (int)$player['user_id'] === (int)(current_user()['user_id'] ?? 0);
$tierKey = $hidden ? ptt_hidden_frame()['key'] : $frame['key'];
$tierLabel = $hidden ? ptt_hidden_frame()['label'] : ptt_frame_label($frame);

$history = $hidden ? [] : load_ptt_history((int)$player['user_id']);
$historyJson = json_encode(
    $history,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
);
if ($historyJson === false) {
    $historyJson = '[]';
}

page_start([
    'title'    => $name . ' 的档案',
    'heading'  => '玩家档案',
    'eyebrow'  => 'PLAYER · #' . ($rank !== null ? (int)$rank : '—'),
    'subtitle' => '来自排行榜的公开资料。',
    'active'   => 'ranking',
]);
?>

<section class="profile-hero">
    <div class="profile-hero-main">
        <?php render_avatar($name, user_qq((int)$player['user_id']), 'avatar avatar-xl'); ?>
        <div class="profile-hero-copy">
            <span class="eyebrow">PLAYER PROFILE</span>
            <h2><?= e($name) ?>
                <?php if ($isMe): ?><span class="mini-badge is-muted">你</span><?php endif; ?>
                <?php if ($isBanned): ?><span class="mini-badge is-warn">已封禁</span><?php endif; ?>
                <?php if ($hidden): ?><span class="mini-badge is-muted">潜力值隐藏</span><?php endif; ?>
            </h2>
            <p>注册于 <?= e(format_ms((string)$player['join_date'])) ?></p>
            <div class="profile-hero-links">
                <a class="text-link" href="<?= e(url('pages/ranking.php')) ?>"><?= nav_icon('arrow') ?> 返回排行榜</a>
                <a class="text-link" href="<?= e(url('pages/frame.php')) ?>"><?= nav_icon('frame') ?> #框画廊</a>
            </div>
        </div>
    </div>
    <div class="profile-hero-side">
        <?php if ($hidden): ?>
            <?php render_hidden_ptt_plate('lg'); ?>
        <?php else: ?>
            <?php render_ptt_plate($ptt, 'lg'); ?>
        <?php endif; ?>
        <div class="profile-rank-line">
            <span>#框名次</span>
            <?php render_rank_badge($rank, 'lg'); ?>
            <?php if (!$hidden): ?>
                <span class="frame-chip frame-<?= e($tierKey) ?>"><?= e($tierLabel) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <span class="profile-mark" aria-hidden="true">25</span>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">POTENTIAL TIER</span>
                <h3>潜力值段位</h3>
            </div>
            <span class="frame-chip frame-<?= e($tierKey) ?>"><?= e($tierLabel) ?></span>
        </div>
        <?php if ($hidden): ?>
            <?php render_empty_state('潜力值隐藏', '该玩家选择隐藏自己的潜力值，因此不展示段位进度。', 'frame'); ?>
        <?php else: ?>
            <div class="frame-progress">
                <div class="frame-progress-top">
                    <span class="frame-progress-current frame-text-<?= e($frame['key']) ?>"><?= e(ptt_format($ptt)) ?></span>
                    <?php if ($progress['next'] !== null): ?>
                        <span class="frame-progress-next">下一段位 <?= e(ptt_frame_label($progress['next'])) ?></span>
                    <?php else: ?>
                        <span class="frame-progress-next">已达最高段位</span>
                    <?php endif; ?>
                </div>
                <div class="progress-track">
                    <span class="progress-fill frame-<?= e($frame['key']) ?>" style="--progress: <?= e(number_format($progress['progress'] * 100, 1, '.', '')) ?>%"></span>
                </div>
                <?php if ($progress['next'] !== null): ?>
                    <p class="frame-progress-note">
                        距离 <strong class="frame-text-<?= e($progress['next']['key']) ?>"><?= e(ptt_frame_label($progress['next'])) ?></strong>
                        还需 <strong><?= e(ptt_format($progress['remaining'])) ?></strong> PTT。
                    </p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">STATUS</span>
                <h3>账号状态</h3>
            </div>
            <span class="pill <?= $isBanned ? 'is-warn' : 'is-ok' ?>"><?= $isBanned ? '已封禁' : '正常' ?></span>
        </div>
        <div class="info-list">
            <div class="info-row"><span>服务器 #框</span><strong><?= $rank !== null ? '#' . (int)$rank : '未上榜' ?></strong></div>
            <div class="info-row"><span>段位</span><strong class="<?= $hidden ? '' : 'frame-text-' . e($frame['key']) ?>"><?= e($tierLabel) ?></strong></div>
            <div class="info-row"><span>注册时间</span><strong><?= e(format_ms((string)$player['join_date'])) ?></strong></div>
            <div class="info-row"><span>潜力值状态</span><strong><?= $hidden ? '隐藏' : '公开' ?></strong></div>
        </div>
    </section>
</div>

<?php if (!$hidden): ?>
    <section class="chart-card">
        <div class="chart-head">
            <div>
                <span class="eyebrow">POTENTIAL CURVE</span>
                <div class="chart-title"><?= e($name) ?> 的 PTT 变化</div>
                <div class="chart-sub" id="ptt-chart-sub">上传成绩时自动记录</div>
            </div>
            <div class="chart-tabs" id="ptt-range-tabs" hidden>
                <button type="button" data-ptt-range="7">7 天</button>
                <button type="button" data-ptt-range="30">30 天</button>
                <button type="button" data-ptt-range="90">90 天</button>
                <button type="button" data-ptt-range="all" class="active">全部</button>
            </div>
        </div>
        <div class="ptt-chart" id="ptt-chart">
            <div class="chart-empty">加载中…</div>
        </div>
    </section>

    <script type="application/json" id="ptt-history-data"><?= $historyJson ?></script>
<?php endif; ?>

<div class="page-actions">
    <a class="btn btn-ghost" href="<?= e(url('pages/ranking.php')) ?>">返回 PTT 排行榜</a>
    <a class="btn btn-ghost" href="<?= e(url('pages/frame.php')) ?>">浏览 #框画廊</a>
</div>

<?php page_end($hidden ? [] : ['assets/ptt-chart.js']); ?>

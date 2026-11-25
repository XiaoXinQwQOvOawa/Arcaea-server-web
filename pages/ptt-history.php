<?php
declare(strict_types=1);

/**
 * PTT 记录
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/ranking.php';

require_login();

$user = current_user();
if ($user === null) {
    redirect(url('login.php'));
}

$uid = (int)$user['user_id'];
$ptt = (float)$user['rating_ptt'];
$history = load_ptt_history($uid);

$values = array_map(static fn(array $point): float => (float)$point[1], $history);
$recordCount = count($history);
$historyMax = $values !== [] ? max($values) : null;
$historyMin = $values !== [] ? min($values) : null;
$firstTime = $history !== [] ? (int)$history[0][0] : null;
$lastTime = $history !== [] ? (int)$history[$recordCount - 1][0] : null;
$lastDelta = null;
if ($recordCount >= 2) {
    $lastDelta = $values[$recordCount - 1] - $values[$recordCount - 2];
}

$historyJson = json_encode(
    $history,
    JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES
);
if ($historyJson === false) {
    $historyJson = '[]';
}

page_start([
    'title'    => 'PTT 记录',
    'heading'  => 'PTT 记录',
    'eyebrow'  => 'ACCOUNT · POTENTIAL LOG',
    'subtitle' => '每一次上传成绩，服务器都会记录你的 PTT 变化。',
    'active'   => 'history',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">POTENTIAL HISTORY</span>
        <h2>你的推分轨迹</h2>
        <p>折线数据来自日志库 log_user_rating_history。切换时间范围，看看最近一段时间的走势。</p>
    </div>
    <div class="page-hero-side">
        <?php render_ptt_plate($ptt, 'lg'); ?>
        <?php if ($lastDelta !== null): ?>
            <span class="delta-badge <?= $lastDelta >= 0 ? 'is-up' : 'is-down' ?>">
                最近 <?= $lastDelta >= 0 ? '+' : '' ?><?= e(number_format($lastDelta, 3, '.', '')) ?>
            </span>
        <?php endif; ?>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<div class="stat-row stat-row-cards">
    <div class="stat-cell card">
        <span class="stat-label">历史最高</span>
        <strong class="stat-number"><?= $historyMax !== null ? e(ptt_format($historyMax)) : '—' ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">历史最低</span>
        <strong class="stat-number"><?= $historyMin !== null ? e(ptt_format($historyMin)) : '—' ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">记录条数</span>
        <strong class="stat-number"><?= $recordCount ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">记录跨度</span>
        <strong class="stat-number stat-number-sm">
            <?php if ($firstTime !== null && $lastTime !== null): ?>
                <?= e(format_ms_date((string)$firstTime)) ?> → <?= e(format_ms_date((string)$lastTime)) ?>
            <?php else: ?>
                —
            <?php endif; ?>
        </strong>
    </div>
</div>

<section class="chart-card">
    <div class="chart-head">
        <div>
            <span class="eyebrow">CURVE</span>
            <div class="chart-title">PTT 变化</div>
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

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">ABOUT</span>
            <h3>关于 PTT 记录</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>只有 PTT 数值发生变化时才会写入一条记录。</li>
        <li><span class="note-dot"></span>日志库不存在或尚未升级时，本页会显示为空，不影响其他功能。</li>
        <li><span class="note-dot"></span>PTT 由 Best 30 与 Recent 10 共同计算，上传成绩后自动更新。</li>
    </ul>
</section>

<script type="application/json" id="ptt-history-data"><?= $historyJson ?></script>

<?php page_end(['assets/ptt-chart.js']); ?>

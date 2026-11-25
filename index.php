<?php
declare(strict_types=1);

/**
 * 控制台首页
 */

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/ranking.php';

require_login();

$user = current_user();
if ($user === null) {
    redirect(url('login.php'));
}

$uid = (int)$user['user_id'];
$name = (string)$user['name'];
$ptt = (float)$user['rating_ptt'];
$hidden = (int)($user['is_hide_rating'] ?? 0) === 1;
$frame = ptt_frame_of($ptt);
$rank = world_user_rank($uid);
$stats = ptt_stats();
$topPlayers = world_ranking_fetch(5, 0);
$csrf = csrf_token();

$hour = (int)date('G');
if ($hour < 5) {
    $greeting = '夜深了';
} elseif ($hour < 11) {
    $greeting = '早上好';
} elseif ($hour < 18) {
    $greeting = '下午好';
} else {
    $greeting = '晚上好';
}

$weekdays = ['日', '一', '二', '三', '四', '五', '六'];
$today = date('Y 年 n 月 j 日') . ' · 星期' . $weekdays[(int)date('w')];

/* PTT 最近一次变化 */
$pttDelta = null;
$logPdo = app_log_db();
if ($logPdo !== null) {
    try {
        $stmt = $logPdo->prepare(
            'SELECT rating_ptt FROM log_user_rating_history WHERE user_id = :id ORDER BY id DESC LIMIT 2'
        );
        $stmt->execute([':id' => $uid]);
        $recent = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if (count($recent) >= 2) {
            $pttDelta = (float)$recent[0] - (float)$recent[1];
        }
    } catch (Throwable $e) {
        $pttDelta = null;
    }
}

$frameMax = 0;
foreach ($stats['frames'] as $f) {
    $frameMax = max($frameMax, (int)$f['count']);
}

page_start([
    'title'    => '控制台',
    'heading'  => '控制台',
    'eyebrow'  => 'NIGHTCORD · DASHBOARD',
    'subtitle' => $today,
    'active'   => 'home',
]);
?>

<section class="hero-card">
    <div class="hero-copy">
        <span class="eyebrow">WELCOME BACK</span>
        <h2><?= e($greeting) ?>，<?= e($name) ?>。</h2>
        <p>这里记录着你在 Arcaea 服务器中的每一步。查看排行、回顾 PTT 轨迹，或者为下一次突破做好准备。</p>
        <div class="hero-actions">
            <a class="btn btn-primary" href="<?= e(url('pages/ranking.php')) ?>">
                <?= nav_icon('trophy') ?><span>PTT 排行榜</span>
            </a>
            <a class="btn btn-ghost" href="<?= e(url('pages/profile.php')) ?>">
                <?= nav_icon('user') ?><span>我的账号</span>
            </a>
        </div>
    </div>
    <div class="hero-identity">
        <?php render_avatar($name, user_qq($uid), 'avatar avatar-xl'); ?>
        <div class="hero-name"><?= e($name) ?></div>
        <?php render_ptt_plate($ptt, 'lg'); ?>
        <div class="hero-rank">
            <span class="hero-rank-label">当前 #框</span>
            <?php render_rank_badge($rank); ?>
        </div>
        <div class="hero-frame-label"><?= $hidden ? e(ptt_hidden_frame()['label']) : e(ptt_frame_label($frame)) ?></div>
    </div>
    <span class="hero-mark" aria-hidden="true">25</span>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">ACCOUNT</span>
                <h3>账号概览</h3>
            </div>
            <a class="text-link" href="<?= e(url('pages/profile.php')) ?>">详情 <?= nav_icon('arrow') ?></a>
        </div>
        <div class="info-list">
            <div class="info-row">
                <span>UID</span>
                <strong class="mono"><?= e((string)$uid) ?></strong>
            </div>
            <div class="info-row">
                <span>好友码</span>
                <strong class="mono"><?= e((string)$user['user_code']) ?></strong>
            </div>
            <div class="info-row">
                <span>绑定邮箱</span>
                <strong><?= e((string)($user['email'] ?? '') !== '' ? (string)$user['email'] : '未绑定') ?></strong>
            </div>
            <div class="info-row">
                <span>注册时间</span>
                <strong><?= e(format_ms((string)$user['join_date'])) ?></strong>
            </div>
            <div class="info-row">
                <span>记忆源点</span>
                <strong class="accent"><?= e(number_format((int)$user['ticket'])) ?></strong>
            </div>
        </div>
        <div class="card-foot-links">
            <a class="chip-link" href="<?= e(url('pages/settings.php')) ?>"><?= nav_icon('gem') ?>用户设置</a>
            <a class="chip-link" href="<?= e(url('pages/ptt-history.php')) ?>"><?= nav_icon('wave') ?>PTT 记录</a>
            <a class="chip-link" href="<?= e(url('pages/delete-score.php')) ?>"><?= nav_icon('trash') ?>删除成绩</a>
        </div>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">SERVER</span>
                <h3>服务器概况</h3>
            </div>
            <span class="pill"><?= (int)$stats['players_total'] ?> 位玩家</span>
        </div>
        <div class="stat-row">
            <div class="stat-cell">
                <span class="stat-label">参与排行</span>
                <strong class="stat-number"><?= (int)$stats['ranked_total'] ?></strong>
            </div>
            <div class="stat-cell">
                <span class="stat-label">平均 PTT</span>
                <strong class="stat-number"><?= e(ptt_format($stats['avg_ptt'])) ?></strong>
            </div>
            <div class="stat-cell">
                <span class="stat-label">最高 PTT</span>
                <strong class="stat-number accent"><?= e(ptt_format($stats['max_ptt'])) ?></strong>
            </div>
        </div>
        <div class="frame-bars">
            <?php foreach ($stats['frames'] as $f): ?>
                <?php $width = $frameMax > 0 ? max(2, (int)round(((int)$f['count'] / $frameMax) * 100)) : 2; ?>
                <div class="frame-bar-row">
                    <span class="frame-bar-label frame-text-<?= e($f['key']) ?>"><?= e($f['label']) ?></span>
                    <span class="frame-bar-track">
                        <span class="frame-bar-fill frame-<?= e($f['key']) ?>" style="--bar-width: <?= $width ?>%"></span>
                    </span>
                    <span class="frame-bar-count"><?= (int)$f['count'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($pttDelta !== null): ?>
            <div class="delta-note <?= $pttDelta >= 0 ? 'is-up' : 'is-down' ?>">
                最近一次 PTT 变化：<?= $pttDelta >= 0 ? '+' : '' ?><?= e(number_format($pttDelta, 3, '.', '')) ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">TOP RANK</span>
                <h3>#框前五</h3>
            </div>
            <a class="text-link" href="<?= e(url('pages/frame.php')) ?>">完整榜单 <?= nav_icon('arrow') ?></a>
        </div>
        <?php if ($topPlayers === []): ?>
            <?php render_empty_state('榜单还是空的', '等第一位玩家上传成绩后，这里就会亮起来。', 'frame'); ?>
        <?php else: ?>
            <ol class="rank-mini-list">
                <?php foreach ($topPlayers as $player): ?>
                    <li>
                        <a class="rank-mini-item" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$player['name']]))) ?>">
                            <?php render_rank_badge((int)$player['rank_no'], 'sm'); ?>
                            <span class="rank-mini-main">
                                <span class="rank-mini-name"><?= e((string)$player['name']) ?></span>
                                <span class="rank-mini-meta"><?= e(ptt_frame_label($player['frame'])) ?> · <?= e(format_ms_date((string)$player['join_date'])) ?> 加入</span>
                            </span>
                            <?php render_world_score_plate((float)$player['world_rank_score'], 'sm'); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <section class="card quick-card">
        <div class="card-head">
            <div>
                <span class="eyebrow">SHORTCUTS</span>
                <h3>快捷入口</h3>
            </div>
        </div>
        <div class="quick-grid">
            <a class="quick-link" href="<?= e(url('pages/ranking.php')) ?>">
                <span class="quick-icon"><?= nav_icon('trophy') ?></span>
                <span><strong>PTT 排行榜</strong><small>按 Potential 排序</small></span>
            </a>
            <a class="quick-link" href="<?= e(url('pages/frame.php')) ?>">
                <span class="quick-icon"><?= nav_icon('frame') ?></span>
                <span><strong>#框排行榜</strong><small>头像旁的名次</small></span>
            </a>
            <a class="quick-link" href="<?= e(url('pages/ptt-history.php')) ?>">
                <span class="quick-icon"><?= nav_icon('wave') ?></span>
                <span><strong>PTT 记录</strong><small>查看变化曲线</small></span>
            </a>
            <a class="quick-link" href="<?= e(url('pages/settings.php')) ?>">
                <span class="quick-icon"><?= nav_icon('gem') ?></span>
                <span><strong>用户设置</strong><small>Memories 与全解开关</small></span>
            </a>
            <a class="quick-link" href="<?= e(url('pages/delete-score.php')) ?>">
                <span class="quick-icon"><?= nav_icon('trash') ?></span>
                <span><strong>删除成绩</strong><small>从排行榜与云存档移除</small></span>
            </a>
        </div>
    </section>
</div>

<?php page_end(); ?>

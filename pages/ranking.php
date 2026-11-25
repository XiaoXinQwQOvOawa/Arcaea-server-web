<?php
declare(strict_types=1);

/**
 * PTT 排行榜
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
$myRank = ptt_user_rank($uid);
$stats = ptt_stats();

$pageSize = max(1, (int)(app_config()['ranking_page_size'] ?? 20));
$q = trim((string)($_GET['q'] ?? ''));
$tier = (string)($_GET['tier'] ?? 'all');
if (ptt_frame_query($tier) === null) {
    $tier = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));

$total = ptt_ranking_count($q, $tier);
$totalPages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;

$players = ptt_ranking_fetch($pageSize, $offset, $q, $tier);
$showPodium = $q === '' && $tier === 'all' && $page === 1;
$podium = $showPodium ? array_slice($players, 0, 3) : [];

$urlFor = function (int $targetPage, string $targetTier = '', string $targetQ = '') use ($q, $tier): string {
    $params = ['page' => max(1, $targetPage)];
    $targetQ = $targetQ !== '' ? $targetQ : $q;
    $targetTier = $targetTier !== '' ? $targetTier : $tier;
    if ($targetQ !== '') {
        $params['q'] = $targetQ;
    }
    if ($targetTier !== 'all') {
        $params['tier'] = $targetTier;
    }
    return url('pages/ranking.php?' . http_build_query($params));
};

$tierUrl = function (string $key) use ($q): string {
    $params = [];
    if ($q !== '') {
        $params['q'] = $q;
    }
    if ($key !== 'all') {
        $params['tier'] = $key;
    }
    return url('pages/ranking.php' . ($params !== [] ? '?' . http_build_query($params) : ''));
};

page_start([
    'title'    => 'PTT 排行榜',
    'heading'  => 'PTT 排行榜',
    'eyebrow'  => 'RANKING · POTENTIAL',
    'subtitle' => '按 rating_ptt 从高到低排序，「PTT 排名」列为玩家在全服 PTT 榜中的名次；隐藏潜力值的玩家不参与排行。',
    'active'   => 'ranking',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">GLOBAL POTENTIAL RANKING</span>
        <h2>谁的旋律更接近夜空</h2>
        <p>排行榜每页 <?= $pageSize ?> 人。点击玩家可以查看单独的 PTT 档案与变化曲线。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= $myRank !== null ? '#' . (int)$myRank : '—' ?></span>
        <span class="big-number-label">你的 PTT 排名</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<div class="stat-row stat-row-cards">
    <div class="stat-cell card">
        <span class="stat-label">参与排行</span>
        <strong class="stat-number"><?= (int)$stats['ranked_total'] ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">平均 PTT</span>
        <strong class="stat-number"><?= e(ptt_format($stats['avg_ptt'])) ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">最高 PTT</span>
        <strong class="stat-number accent"><?= e(ptt_format($stats['max_ptt'])) ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">你的 PTT</span>
        <strong class="stat-number"><?= e(ptt_format((float)$user['rating_ptt'])) ?></strong>
    </div>
</div>

<?php if ($showPodium && $podium !== []): ?>
    <section class="podium" aria-label="排行榜前三名">
        <?php foreach ($podium as $player): ?>
            <a class="podium-card podium-<?= (int)$player['rank_no'] ?>"
               href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$player['name']]))) ?>">
                <span class="podium-label">TOP <?= (int)$player['rank_no'] ?></span>
                <?php render_avatar((string)$player['name'], user_qq((int)$player['user_id']), 'avatar avatar-lg podium-avatar'); ?>
                <strong class="podium-name"><?= e((string)$player['name']) ?></strong>
                <?php render_ptt_plate((float)$player['rating_ptt'], 'md'); ?>
                <span class="frame-chip frame-<?= e($player['frame']['key']) ?>">
                    <?= e(ptt_frame_label($player['frame'])) ?>
                </span>
            </a>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">ALL PLAYERS</span>
            <h3>完整榜单</h3>
        </div>
        <span class="pill"><?= (int)$total ?> 条结果</span>
    </div>

    <form class="filter-bar" method="get" action="<?= e(url('pages/ranking.php')) ?>">
        <label class="search-box">
            <?= nav_icon('search') ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索用户名">
        </label>
        <select name="tier" class="select">
            <option value="all">全部段位</option>
            <?php foreach (ptt_frames() as $frameOption): ?>
                <option value="<?= e($frameOption['key']) ?>" <?= $tier === $frameOption['key'] ? 'selected' : '' ?>>
                    <?= e(ptt_frame_label($frameOption)) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-ghost">筛选</button>
        <?php if ($q !== '' || $tier !== 'all'): ?>
            <a class="btn btn-quiet" href="<?= e(url('pages/ranking.php')) ?>">重置</a>
        <?php endif; ?>
    </form>

    <div class="tier-chips">
        <a class="tier-chip <?= $tier === 'all' ? 'is-active' : '' ?>" href="<?= e($tierUrl('all')) ?>">
            全部 <span><?= (int)$stats['ranked_total'] ?></span>
        </a>
        <?php foreach ($stats['frames'] as $frameOption): ?>
            <a class="tier-chip frame-<?= e($frameOption['key']) ?> <?= $tier === $frameOption['key'] ? 'is-active' : '' ?>"
               href="<?= e($tierUrl($frameOption['key'])) ?>">
                <?= e(ptt_frame_label($frameOption)) ?> <span><?= (int)$frameOption['count'] ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($players === []): ?>
        <?php render_empty_state(
            $q !== '' || $tier !== 'all' ? '没有匹配的玩家' : '榜单还是空的',
            $q !== '' || $tier !== 'all' ? '换一个关键词或段位再试试。' : '等第一位玩家上传成绩后，这里就会亮起来。',
            'trophy'
        ); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>PTT 排名</th>
                    <th>玩家</th>
                    <th>PTT</th>
                    <th>段位</th>
                    <th>注册时间</th>
                    <th>状态</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($players as $player): ?>
                    <?php $isMe = (int)$player['user_id'] === $uid; ?>
                    <tr class="<?= $isMe ? 'is-me' : '' ?>">
                        <td><?php render_rank_badge((int)$player['rank_no'], 'sm'); ?></td>
                        <td>
                            <span class="player-cell">
                                <?php render_avatar((string)$player['name'], user_qq((int)$player['user_id']), 'avatar avatar-xs'); ?>
                                <a class="player-name" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$player['name']]))) ?>">
                                    <?= e((string)$player['name']) ?>
                                </a>
                                <?php if ($isMe): ?><span class="mini-badge is-muted">你</span><?php endif; ?>
                            </span>
                        </td>
                        <td><?php render_ptt_plate((float)$player['rating_ptt'], 'sm'); ?></td>
                        <td><span class="frame-chip frame-<?= e($player['frame']['key']) ?>"><?= e(ptt_frame_label($player['frame'])) ?></span></td>
                        <td class="muted-cell"><?= e(format_ms_date((string)$player['join_date'])) ?></td>
                        <td>
                            <?php if (!empty($player['is_banned'])): ?>
                                <span class="status-dot is-banned">已封禁</span>
                            <?php else: ?>
                                <span class="status-dot is-ok">正常</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($page, $totalPages, function (int $targetPage) use ($urlFor): string {
            return $urlFor($targetPage);
        }); ?>
    <?php endif; ?>
</section>

<?php page_end(); ?>

<?php
declare(strict_types=1);

/**
 * #框排行榜
 *
 * #框 = 游戏内头像旁的世界排名编号。名次按 world_rank_score 计算，
 * 与 Python 服务器 UserInfo.global_rank 保持一致。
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
$myRank = world_user_rank($uid);
$stats = world_ranking_stats();

$pageSize = max(1, (int)(app_config()['frame_page_size'] ?? 24));
$tier = (string)($_GET['tier'] ?? 'all');
if (ptt_frame_query($tier) === null) {
    $tier = 'all';
}
$page = max(1, (int)($_GET['page'] ?? 1));

$total = world_ranking_count('', $tier);
$totalPages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $totalPages);
$offset = ($page - 1) * $pageSize;

$players = world_ranking_fetch($pageSize, $offset, '', $tier);
$isFirstView = $tier === 'all' && $page === 1;
$topOne = $isFirstView ? world_ranking_fetch(1, 0) : [];
$topOne = $topOne[0] ?? null;

$frameUrl = function (string $key, int $targetPage = 1) use ($tier): string {
    $params = [];
    if ($key !== 'all') {
        $params['tier'] = $key;
    }
    if ($targetPage > 1) {
        $params['page'] = $targetPage;
    }
    return url('pages/frame.php' . ($params !== [] ? '?' . http_build_query($params) : ''));
};

page_start([
    'title'    => '#框排行榜',
    'heading'  => '#框排行榜',
    'eyebrow'  => 'RANKING · FRAME',
    'subtitle' => '#框是游戏内头像旁的世界排名编号（按 world_rank_score 计算），这里展示服务器内的名次与潜力值段位。',
    'active'   => 'frame',
]);
?>

<?php if ($topOne !== null): ?>
    <?php $topRank = (int)$topOne['rank_no']; ?>
    <section class="frame-feature">
        <div class="frame-feature-copy">
            <span class="eyebrow">SERVER WORLD RANK #<?= $topRank ?></span>
            <h2>当前站在 #<?= $topRank ?> 框的人</h2>
            <p><?= e((string)$topOne['name']) ?> 的世界排名分为 <?= e(world_score_format((float)$topOne['world_rank_score'])) ?>，
                排在服务器 #<?= $topRank ?> 框。世界排名按全部最佳成绩计算，下一份成绩也许就会改写这里。</p>
            <div class="frame-feature-meta">
                <?php render_world_score_plate((float)$topOne['world_rank_score'], 'md', '世界排名分'); ?>
                <span class="frame-chip frame-<?= e($topOne['frame']['key']) ?>">
                    <?= e(ptt_frame_label($topOne['frame'])) ?>
                </span>
                <a class="text-link" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$topOne['name']]))) ?>">
                    查看档案 <?= nav_icon('arrow') ?>
                </a>
            </div>
        </div>
        <div class="frame-feature-visual">
            <span class="frame-portrait frame-portrait-lg frame-<?= e($topOne['frame']['key']) ?>">
                <span class="frame-portrait-rank">#<?= $topRank ?></span>
                <?php render_frame_avatar((string)$topOne['name'], user_qq((int)$topOne['user_id'])); ?>
                <span class="frame-portrait-label"><?= e(ptt_frame_label($topOne['frame'])) ?></span>
            </span>
        </div>
        <span class="frame-feature-mark" aria-hidden="true">#</span>
    </section>
<?php endif; ?>

<section class="tier-grid" aria-label="潜力值段位分布">
    <a class="tier-card <?= $tier === 'all' ? 'is-active' : '' ?>" href="<?= e($frameUrl('all')) ?>">
        <span class="tier-card-label">全部</span>
        <strong class="tier-card-count"><?= (int)$stats['ranked_total'] ?></strong>
        <span class="tier-card-range">所有上榜玩家</span>
    </a>
    <?php foreach ($stats['frames'] as $frameOption): ?>
        <?php
        $share = $stats['ranked_total'] > 0
            ? (int)round(((int)$frameOption['count'] / $stats['ranked_total']) * 100)
            : 0;
        ?>
        <a class="tier-card frame-<?= e($frameOption['key']) ?> <?= $tier === $frameOption['key'] ? 'is-active' : '' ?>"
           href="<?= e($frameUrl($frameOption['key'])) ?>">
            <span class="tier-card-label"><?= e(ptt_frame_label($frameOption)) ?></span>
            <strong class="tier-card-count"><?= (int)$frameOption['count'] ?></strong>
            <span class="tier-card-range">占全部 <?= $share ?>%</span>
        </a>
    <?php endforeach; ?>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">FRAME RANKING</span>
            <h3><?= $tier === 'all' ? '#框榜单' : e(ptt_frame_query($tier)['label'] ?? '') . ' 的玩家' ?></h3>
        </div>
        <div class="card-head-meta">
            <?php if ($myRank !== null): ?>
                <span class="pill">你的 #框 <strong>#<?= (int)$myRank ?></strong></span>
            <?php endif; ?>
            <span class="pill"><?= (int)$total ?> 位</span>
        </div>
    </div>

    <?php if ($players === []): ?>
        <?php render_empty_state('这一档还没有玩家', '换一个段位，或者等待新的成绩上传。', 'frame'); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>#框</th>
                    <th>玩家</th>
                    <th>世界排名分</th>
                    <th>段位</th>
                    <th>注册时间</th>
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
                        <td><?php render_world_score_plate((float)$player['world_rank_score'], 'sm'); ?></td>
                        <td><span class="frame-chip frame-<?= e($player['frame']['key']) ?>"><?= e(ptt_frame_label($player['frame'])) ?></span></td>
                        <td class="muted-cell"><?= e(format_ms_date((string)$player['join_date'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($page, $totalPages, function (int $targetPage) use ($frameUrl, $tier): string {
            return $frameUrl($tier, $targetPage);
        }); ?>
    <?php endif; ?>
</section>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">TIER GUIDE</span>
            <h3>潜力值段位说明</h3>
        </div>
    </div>
    <div class="frame-guide">
        <?php foreach (array_reverse(ptt_frames()) as $frame): ?>
            <div class="frame-guide-item">
                <span class="frame-chip frame-<?= e($frame['key']) ?>"><?= e(ptt_frame_label($frame)) ?></span>
            </div>
        <?php endforeach; ?>
        <div class="frame-guide-item">
            <span class="frame-chip frame-hidden"><?= e(ptt_hidden_frame()['label']) ?></span>
        </div>
    </div>
    <p class="frame-guide-note">
        潜力值的背景色会随段位变化。12.000 起显示 1 颗星（摘星），12.500 起显示 2 颗星（双星），13.000 起显示 3 颗星（三星）。
    </p>
</section>

<?php page_end(); ?>

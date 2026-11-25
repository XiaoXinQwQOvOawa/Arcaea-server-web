<?php
declare(strict_types=1);

/**
 * 管理后台 · 总览
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/invite.php';
require_once __DIR__ . '/../includes/admin.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/ranking.php';

require_admin();

invite_table_init();

$stats = admin_stats();
$recentPlayers = ptt_recent_players(6);
$topPlayers = world_ranking_fetch(5);

page_start([
    'title'    => '管理后台',
    'heading'  => '管理后台',
    'eyebrow'  => 'ADMIN · OVERVIEW',
    'subtitle' => '服务器数据、邀请码与用户管理的入口。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">NIGHTCORD ADMIN</span>
        <h2>后台总览</h2>
        <p>这里集中展示服务器概况。邀请码与用户管理已经拆分为独立页面，避免所有操作挤在一起。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= (int)$stats['users_total'] ?></span>
        <span class="big-number-label">注册用户</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('overview'); ?>

<div class="stat-row stat-row-cards">
    <div class="stat-cell card">
        <span class="stat-label">参与排行</span>
        <strong class="stat-number"><?= (int)$stats['users_ranked'] ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">管理员</span>
        <strong class="stat-number"><?= (int)$stats['admins_total'] ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">未使用邀请码</span>
        <strong class="stat-number accent"><?= (int)$stats['invites_unused'] ?></strong>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">最高 PTT</span>
        <strong class="stat-number"><?= e(ptt_format((float)$stats['max_ptt'])) ?></strong>
    </div>
</div>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">NEWEST</span>
                <h3>最近注册</h3>
            </div>
            <a class="text-link" href="<?= e(url('admin/users.php')) ?>">用户管理 <?= nav_icon('arrow') ?></a>
        </div>
        <?php if ($recentPlayers === []): ?>
            <?php render_empty_state('还没有注册用户', '等第一位玩家注册后，这里会出现记录。', 'users'); ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-compact">
                    <thead><tr><th>玩家</th><th>PTT</th><th>段位</th><th>注册时间</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentPlayers as $player): ?>
                        <tr>
                            <td>
                                <span class="player-cell">
                                    <?php render_avatar((string)$player['name'], user_qq((int)$player['user_id']), 'avatar avatar-xs'); ?>
                                    <a class="player-name" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$player['name']]))) ?>">
                                        <?= e((string)$player['name']) ?>
                                    </a>
                                </span>
                            </td>
                            <td><?php render_ptt_plate((float)$player['rating_ptt'], 'sm'); ?></td>
                            <td><span class="frame-chip frame-<?= e($player['frame']['key']) ?>"><?= e(ptt_frame_label($player['frame'])) ?></span></td>
                            <td class="muted-cell"><?= e(format_ms_date((string)$player['join_date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">TOP PLAYERS</span>
                <h3>#框前五</h3>
            </div>
            <a class="text-link" href="<?= e(url('pages/frame.php')) ?>">#框排行榜 <?= nav_icon('arrow') ?></a>
        </div>
        <?php if ($topPlayers === []): ?>
            <?php render_empty_state('榜单还是空的', '没有玩家上榜。', 'trophy'); ?>
        <?php else: ?>
            <ol class="rank-mini-list">
                <?php foreach ($topPlayers as $player): ?>
                    <li>
                        <a class="rank-mini-item" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$player['name']]))) ?>">
                            <?php render_rank_badge((int)$player['rank_no'], 'sm'); ?>
                            <span class="rank-mini-main">
                                <span class="rank-mini-name"><?= e((string)$player['name']) ?></span>
                                <span class="rank-mini-meta"><?= e(ptt_frame_label($player['frame'])) ?></span>
                            </span>
                            <?php render_world_score_plate((float)$player['world_rank_score'], 'sm'); ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">MANAGE</span>
            <h3>管理入口</h3>
        </div>
    </div>
    <div class="quick-grid">
        <a class="quick-link" href="<?= e(url('admin/invites.php')) ?>">
            <span class="quick-icon"><?= nav_icon('ticket') ?></span>
            <span><strong>邀请码管理</strong><small>生成 / 删除 / 查看使用情况</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/users.php')) ?>">
            <span class="quick-icon"><?= nav_icon('users') ?></span>
            <span><strong>用户管理</strong><small>搜索玩家 / 封禁 / 解封 / 删除账号</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/appeals.php')) ?>">
            <span class="quick-icon"><?= nav_icon('lock') ?></span>
            <span><strong>封禁申诉</strong><small>处理玩家的解封申诉</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/notifications.php')) ?>">
            <span class="quick-icon"><?= nav_icon('megaphone') ?></span>
            <span><strong>通知管理</strong><small>向所有玩家发布公告</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/players.php')) ?>">
            <span class="quick-icon"><?= nav_icon('user') ?></span>
            <span><strong>玩家工具</strong><small>成绩 / Memories / 封禁 / 存档</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/content.php')) ?>">
            <span class="quick-icon"><?= nav_icon('gem') ?></span>
            <span><strong>内容管理</strong><small>歌曲 / 角色 / 物品 / 兑换码</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('admin/system.php')) ?>">
            <span class="quick-icon"><?= nav_icon('shield') ?></span>
            <span><strong>系统工具</strong><small>刷新评分 / 云存档 / 缓存队列</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('index.php')) ?>">
            <span class="quick-icon"><?= nav_icon('home') ?></span>
            <span><strong>返回控制台</strong><small>回到普通用户视图</small></span>
        </a>
    </div>
</section>

<?php page_end(); ?>

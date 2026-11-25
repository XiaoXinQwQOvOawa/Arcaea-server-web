<?php
declare(strict_types=1);

/**
 * 我的账号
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
$name = (string)$user['name'];
$email = (string)($user['email'] ?? '');
$ptt = (float)$user['rating_ptt'];
$rank = world_user_rank($uid);
$frame = ptt_frame_of($ptt);
$progress = ptt_frame_progress($ptt);
$isAdmin = is_current_admin();
$hidden = (int)($user['is_hide_rating'] ?? 0) === 1;
$tierKey = $hidden ? ptt_hidden_frame()['key'] : $frame['key'];
$tierLabel = $hidden ? ptt_hidden_frame()['label'] : ptt_frame_label($frame);

$banText = '正常';
if (!empty($user['ban_flag'])) {
    $parts = explode(':', (string)$user['ban_flag']);
    $until = isset($parts[1]) ? (int)$parts[1] : 0;
    if ($until > (int)round(microtime(true) * 1000)) {
        $banText = '临时封禁至 ' . date('Y-m-d H:i', (int)intdiv($until, 1000));
    }
}

page_start([
    'title'    => '我的账号',
    'heading'  => '我的账号',
    'eyebrow'  => 'ACCOUNT · PROFILE',
    'subtitle' => '查看你的 UID、好友码、PTT 与当前 #框名次。',
    'active'   => 'profile',
]);
?>

<section class="profile-hero">
    <div class="profile-hero-main">
        <?php render_avatar($name, user_qq($uid), 'avatar avatar-xl'); ?>
        <div class="profile-hero-copy">
            <span class="eyebrow">PLAYER PROFILE</span>
            <h2><?= e($name) ?>
                <?php if ($isAdmin): ?><span class="mini-badge">ADMIN</span><?php endif; ?>
                <?php if ($hidden): ?><span class="mini-badge is-muted">潜力值隐藏</span><?php endif; ?>
            </h2>
            <p><?= e($email !== '' ? $email : '未绑定邮箱') ?> · 注册于 <?= e(format_ms((string)$user['join_date'])) ?></p>
        </div>
    </div>
    <div class="profile-hero-side">
        <?php render_ptt_plate($ptt, 'lg'); ?>
        <div class="profile-rank-line">
            <span>当前 #框</span>
            <?php render_rank_badge($rank, 'lg'); ?>
            <span class="frame-chip frame-<?= e($tierKey) ?>"><?= e($tierLabel) ?></span>
        </div>
    </div>
    <span class="profile-mark" aria-hidden="true">25</span>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">ACCOUNT INFO</span>
                <h3>账号资料</h3>
            </div>
            <span class="pill <?= $banText === '正常' ? 'is-ok' : 'is-warn' ?>"><?= e($banText) ?></span>
        </div>
        <div class="info-list">
            <div class="info-row">
                <span>UID</span>
                <strong class="mono"><?= e((string)$uid) ?></strong>
            </div>
            <div class="info-row">
                <span>好友码</span>
                <span class="copy-line">
                    <strong class="mono" id="friend-code"><?= e((string)$user['user_code']) ?></strong>
                    <button type="button" class="copy-btn" data-copy="<?= e((string)$user['user_code']) ?>">
                        <?= nav_icon('copy') ?><span>复制</span>
                    </button>
                </span>
            </div>
            <div class="info-row">
                <span>绑定邮箱</span>
                <strong><?= e($email !== '' ? $email : '未绑定') ?></strong>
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
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">POTENTIAL TIER</span>
                <h3>潜力值段位</h3>
            </div>
            <span class="frame-chip frame-<?= e($tierKey) ?>"><?= e($tierLabel) ?></span>
        </div>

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
            <?php else: ?>
                <p class="frame-progress-note">你已经站在服务器段位的顶端。</p>
            <?php endif; ?>
        </div>

        <div class="info-list compact">
            <div class="info-row">
                <span>服务器 #框</span>
                <strong><?= $rank !== null ? '#' . (int)$rank : '暂未上榜' ?></strong>
            </div>
            <div class="info-row">
                <span>排行状态</span>
                <strong><?= $hidden ? '潜力值隐藏，不参与排行' : ($rank !== null ? '已获得 #框名次' : '暂无 #框名次（需先上传带定数的成绩）') ?></strong>
            </div>
        </div>
    </section>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">NEXT STEP</span>
            <h3>继续</h3>
        </div>
    </div>
    <div class="quick-grid quick-grid-3">
        <a class="quick-link" href="<?= e(url('pages/ptt-history.php')) ?>">
            <span class="quick-icon"><?= nav_icon('wave') ?></span>
            <span><strong>PTT 记录</strong><small>查看 7 / 30 / 90 天曲线</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('pages/settings.php')) ?>">
            <span class="quick-icon"><?= nav_icon('gem') ?></span>
            <span><strong>用户设置</strong><small>Memories 与全解开关</small></span>
        </a>
        <a class="quick-link" href="<?= e(url('pages/ranking.php')) ?>">
            <span class="quick-icon"><?= nav_icon('trophy') ?></span>
            <span><strong>排行榜</strong><small>看看你与大家的距离</small></span>
        </a>
    </div>
</section>

<?php page_end(); ?>

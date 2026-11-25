<?php
declare(strict_types=1);

/**
 * 删除成绩（自助）
 *
 * 用户从自己的成绩列表中选中一条删除：
 * 服务器从 best_score（排行榜）、user_save 云存档（scores / clearlamps）、
 * recent30 中移除该成绩，然后执行与「导入数据」完成时一致的
 * 云存档同步（重算 best_score、PTT 与世界排名分）。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/delete_score.php';

require_login();

$user = current_user();
if ($user === null) {
    redirect(url('login.php'));
}

$uid = (int)$user['user_id'];

/* ---------- 删除提交（POST 后重定向，避免刷新重复提交） ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
        redirect(url('pages/delete-score.php'));
    }

    $songId = trim((string)($_POST['song_id'] ?? ''));
    $difficultyRaw = (string)($_POST['difficulty'] ?? '-1');
    $difficulty = ctype_digit($difficultyRaw) ? (int)$difficultyRaw : -1;

    if ($songId === '' || $difficulty < 0 || $difficulty > 4) {
        flash_set('error', '成绩参数不合法');
        redirect(url('pages/delete-score.php'));
    }

    $result = delete_score_remove($uid, $songId, $difficulty);
    if ($result['ok']) {
        $info = $result['info'];
        $message = '已删除 ' . $songId . ' · ' . admin_difficulty_label((int)$info['difficulty'])
            . ' 的成绩（排行榜 ' . (int)$info['best_deleted'] . ' 条'
            . ($info['save_score_removed'] ? '，云存档 1 条' : '')
            . ($info['recent_deleted'] > 0 ? '，recent30 ' . (int)$info['recent_deleted'] . ' 条' : '')
            . '），PTT 与世界排名分已重算。进入游戏同步云存档后，客户端的这条成绩也会消失。';
        flash_set('success', $message);
    } else {
        flash_set('error', $result['message']);
    }
    redirect(url('pages/delete-score.php'));
}

/* ---------- 成绩列表 ---------- */

$scores = delete_score_user_list($uid);
$csrf = csrf_token();

page_start([
    'title'    => '删除成绩',
    'heading'  => '删除成绩',
    'eyebrow'  => 'ACCOUNT · DELETE SCORE',
    'subtitle' => '选择你自己的一条成绩，从排行榜与云存档中删除。',
    'active'   => 'delete',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">DELETE SCORE</span>
        <h2>删除一条成绩</h2>
        <p>删除会同时清理排行榜、云存档与 recent30，并立即重算 PTT 与世界排名分，处理逻辑与导入数据完成后一致。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= count($scores) ?></span>
        <span class="big-number-label">条成绩记录</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<div class="alert alert-warn">
    <?= nav_icon('shield') ?>
    <span>
        操作<strong>不可恢复</strong>。删除范围包括 best_score（排行榜 / 单曲最佳）、
        云存档中的 scores 与 clearlamps、recent30；删除后立即执行「云存档同步到成绩」。
        删除完成后请先在游戏内<strong>同步（下载）云存档</strong>，再上传存档，否则客户端本地的旧成绩会随上传写回服务器。
    </span>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">YOUR SCORES</span>
            <h3>选择要删除的成绩</h3>
        </div>
        <span class="pill"><?= count($scores) ?> 条</span>
    </div>

    <?php if ($scores === []): ?>
        <?php render_empty_state('没有可删除的成绩', '你还没有任何成绩记录，先去打一首歌吧。', 'trophy'); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead>
                <tr>
                    <th>#</th>
                    <th>歌曲</th>
                    <th>难度</th>
                    <th>Score</th>
                    <th>Clear</th>
                    <th>Rating</th>
                    <th>游玩时间</th>
                    <th>位置</th>
                    <th>操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($scores as $index => $row): ?>
                    <tr>
                        <td class="mono"><?= $index + 1 ?></td>
                        <td>
                            <strong><?= e($row['song_name'] !== '' ? $row['song_name'] : $row['song_id']) ?></strong>
                            <?php if ($row['song_name'] !== ''): ?>
                                <br><span class="mono muted-cell"><?= e((string)$row['song_id']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="diff-tag <?= e(admin_difficulty_class((int)$row['difficulty'])) ?>">
                                <?= e(admin_difficulty_label((int)$row['difficulty'])) ?>
                            </span>
                        </td>
                        <td class="mono"><?= e(number_format((int)$row['score'])) ?></td>
                        <td><?= $row['clear_type'] !== null ? e(admin_clear_label((int)$row['clear_type'])) : '—' ?></td>
                        <td class="mono"><?= e(number_format((float)$row['rating'], 3, '.', '')) ?></td>
                        <td class="muted-cell"><?= e(delete_score_format_time($row['time_played'])) ?></td>
                        <td>
                            <?php if ($row['in_best']): ?><span class="pill is-ok">排行榜</span><?php endif; ?>
                            <?php if ($row['in_save']): ?><span class="pill">云存档</span><?php endif; ?>
                            <?php if (!$row['in_best'] && !$row['in_save']): ?>—<?php endif; ?>
                        </td>
                        <td>
                            <form method="post" action="<?= e(url('pages/delete-score.php')) ?>">
                                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="song_id" value="<?= e((string)$row['song_id']) ?>">
                                <input type="hidden" name="difficulty" value="<?= (int)$row['difficulty'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm"
                                        onclick="return confirm('确认删除这条成绩？删除后不可恢复，排行榜与 PTT 会立即更新。')">删除</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="form-hint">
            按 Rating 从高到低排列。「排行榜」表示成绩已写入 best_score；「云存档」表示成绩在 user_save 中
            （只在客户端游玩、尚未同步到排行榜的成绩也会列出，删除时会一并移除）。
        </p>
    <?php endif; ?>
</section>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">NOTICE</span>
            <h3>说明</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>删除范围为当前登录账号自己的成绩，不会影响其他玩家。</li>
        <li><span class="note-dot"></span>服务器会同时删除 best_score（排行榜 / 单曲最佳）、云存档 scores 与 clearlamps、recent30；若「最近游玩」指向该谱面，也会一并重置。</li>
        <li><span class="note-dot"></span>删除完成后立即执行与「导入数据」一致的云存档同步：重写 best_score、重算 PTT 与世界排名分，段位与 #框名次随之更新。</li>
        <li><span class="note-dot"></span>Clear 记录会随成绩一起删除，客户端同步云存档后不会残留通关标志。</li>
        <li><span class="note-dot"></span>删除后先在游戏内同步（下载）云存档，客户端本地这条成绩就会消失；若客户端随后上传包含该成绩的旧存档，成绩会被写回服务器。</li>
        <li><span class="note-dot"></span>此操作不可恢复，删除前请确认选中了正确的谱面与难度。</li>
    </ul>
</section>

<?php page_end(); ?>

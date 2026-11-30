<?php
declare(strict_types=1);

/**
 * 管理后台 · 玩家工具
 *
 * 迁移自旧版 web 的玩家查询、成绩查询、修改 Memories、改密、封禁、
 * 删除成绩、曲包解锁、云存档同步等功能。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ranking.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/admin_players.php';

require_admin();

$me = current_user();
$redirectTo = function (string $query = ''): never {
    $params = [];
    if ($query !== '') {
        $params['q'] = $query;
    }
    redirect(url('admin/players.php' . ($params !== [] ? '?' . http_build_query($params) : '')));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
        $redirectTo();
    }

    $action = (string)($_POST['action'] ?? '');
    $name = trim((string)($_POST['name'] ?? ''));
    $code = trim((string)($_POST['user_code'] ?? ''));
    $scope = (string)($_POST['scope'] ?? 'single') === 'all' ? 'all' : 'single';
    $target = $scope === 'all' ? null : admin_user_find($name, $code);

    $needsTarget = in_array($action, ['password', 'ban', 'delete_scores_user'], true)
        || (in_array($action, ['memories', 'items', 'save_sync'], true) && $scope === 'single');

    if ($needsTarget && $target === null) {
        flash_set('error', '玩家不存在');
        $redirectTo($name !== '' ? $name : $code);
    }

    if ($action === 'memories') {
        $raw = trim((string)($_POST['ticket'] ?? ''));
        $ticket = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => 1000000000],
        ]);
        if ($ticket === false) {
            flash_set('error', '记忆源点必须是 0 以上的整数');
        } else {
            $count = admin_update_user_memories($target !== null ? (int)$target['user_id'] : null, (int)$ticket);
            flash_set('success', $scope === 'all'
                ? '已修改全部玩家的记忆源点（' . $count . ' 行）'
                : '记忆源点已更新为 ' . number_format((int)$ticket));
        }
    } elseif ($action === 'password') {
        $pwd = (string)($_POST['pwd'] ?? '');
        $pwd2 = (string)($_POST['pwd2'] ?? '');
        $pwdLen = password_length($pwd);
        if ($pwd !== $pwd2) {
            flash_set('error', '两次输入的密码不一致');
        } elseif ($pwdLen < 8 || $pwdLen > 32) {
            flash_set('error', '密码长度需为 8-32 个字符');
        } elseif (admin_update_user_password((int)$target['user_id'], $pwd)) {
            flash_set('success', '玩家密码修改成功（该玩家的游戏登录 token 已失效）');
        } else {
            flash_set('error', '密码修改失败，请稍后重试');
        }
    } elseif ($action === 'ban') {
        if ((int)$target['user_id'] === (int)($me['user_id'] ?? 0)) {
            flash_set('error', '不能封禁当前登录的管理员账号');
        } elseif (admin_ban_user((int)$target['user_id'])) {
            flash_set('success', '玩家已封禁（重置密码即可解封）');
        } else {
            flash_set('error', '封禁失败，请稍后重试');
        }
    } elseif ($action === 'delete_scores_user') {
        [$ok, $archived] = admin_delete_user_scores((int)$target['user_id']);
        if ($ok) {
            flash_set('success', '已删除该玩家的全部成绩' . ($archived ? '（已归档到 deleted 数据库）' : ''));
        } else {
            flash_set('error', '删除成绩失败，请稍后重试');
        }
    } elseif ($action === 'items') {
        $unlock = (string)($_POST['method'] ?? '0') === '0';
        $count = admin_set_user_items($target !== null ? (int)$target['user_id'] : null, $unlock);
        flash_set('success', ($unlock ? '已解锁' : '已封锁') . '单曲与曲包（' . $count . ' 行）');
    } elseif ($action === 'save_sync') {
        $result = admin_sync_user_saves($target !== null ? (int)$target['user_id'] : null);
        flash_set($result['scores'] > 0 ? 'success' : 'error',
            $result['scores'] > 0
                ? '云存档同步完成：' . $result['users'] . ' 位玩家，' . $result['scores'] . ' 条成绩，已重算 ' . $result['ptt_updated'] . ' 位玩家的 PTT'
                : '没有可同步的云存档');
    } elseif ($action === 'delete_scores') {
        $songId = trim((string)($_POST['song_id'] ?? ''));
        $difficultyRaw = (string)($_POST['difficulty'] ?? '-1');
        $difficulty = ctype_digit($difficultyRaw) ? (int)$difficultyRaw : -1;
        $userId = null;
        if ($name !== '' || $code !== '') {
            $found = admin_user_find($name, $code);
            if ($found === null) {
                flash_set('error', '玩家不存在');
                $redirectTo();
            }
            $userId = (int)$found['user_id'];
        }

        if ($songId === '' && $difficulty < 0 && $userId === null) {
            flash_set('error', '歌曲、难度、玩家至少要填写一项');
        } else {
            $count = admin_delete_scores($songId !== '' ? $songId : null, $difficulty >= 0 ? $difficulty : null, $userId);
            flash_set($count > 0 ? 'success' : 'error', $count > 0 ? '已删除 ' . $count . ' 条成绩' : '没有匹配的成绩');
        }
    } else {
        flash_set('error', '未知操作');
    }

    $redirectTo($name !== '' ? $name : $code);
}

$search = trim((string)($_GET['q'] ?? ''));
$foundUser = null;
if ($search !== '') {
    $foundUser = admin_user_find($search, '');
    if ($foundUser === null) {
        $foundUser = admin_user_find('', $search);
    }
    if ($foundUser === null && ctype_digit($search)) {
        $foundUser = admin_user_by_id((int)$search);
    }
}
$pttDetails = $foundUser !== null ? admin_user_ptt_details($foundUser) : null;
$scores = $foundUser !== null ? admin_user_scores((int)$foundUser['user_id']) : [];
$banMessage = $foundUser !== null ? user_ban_message($foundUser) : null;

$pageSize = 30;
$page = max(1, (int)($_GET['page'] ?? 1));
$total = admin_players_count($search);
$totalPages = max(1, (int)ceil($total / $pageSize));
$page = min($page, $totalPages);
$players = admin_players_list($search, $pageSize, ($page - 1) * $pageSize);
$csrf = csrf_token();

$pageUrl = function (int $targetPage) use ($search): string {
    $params = ['page' => max(1, $targetPage)];
    if ($search !== '') {
        $params['q'] = $search;
    }
    return url('admin/players.php?' . http_build_query($params));
};

page_start([
    'title'    => '玩家工具',
    'heading'  => '玩家工具',
    'eyebrow'  => 'ADMIN · PLAYERS',
    'subtitle' => '查询玩家成绩与 PTT，修改 Memories / 密码，封禁、删除成绩和同步云存档。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">PLAYER TOOLS</span>
        <h2>查询与维护玩家数据</h2>
        <p>可以从旧版 web 管理页完成的操作，现在都整合在这里。删除成绩等操作不可恢复，请谨慎使用。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= (int)$total ?></span>
        <span class="big-number-label">位玩家</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('players'); ?>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">SEARCH</span>
            <h3>查询玩家</h3>
        </div>
        <span class="pill">姓名 / 好友码 / UID</span>
    </div>
    <form class="filter-bar" method="get" action="<?= e(url('admin/players.php')) ?>">
        <label class="search-box">
            <?= nav_icon('search') ?>
            <input type="search" name="q" value="<?= e($search) ?>" placeholder="输入用户名、好友码或 UID">
        </label>
        <button type="submit" class="btn btn-ghost">查询</button>
        <?php if ($search !== ''): ?>
            <a class="btn btn-quiet" href="<?= e(url('admin/players.php')) ?>">重置</a>
        <?php endif; ?>
    </form>

    <?php if ($search !== '' && $foundUser === null): ?>
        <div class="alert alert-error">没有找到玩家「<?= e($search) ?>」。</div>
    <?php elseif ($foundUser !== null): ?>
        <?php
        $ptt = (float)$foundUser['rating_ptt'];
        $frame = ptt_frame_of($ptt);
        $hidden = (int)($foundUser['is_hide_rating'] ?? 0) === 1;
        ?>
        <div class="admin-player-head">
            <?php render_avatar((string)$foundUser['name'], user_qq((int)$foundUser['user_id']), 'avatar avatar-lg'); ?>
            <div class="admin-player-main">
                <strong><?= e((string)$foundUser['name']) ?></strong>
                <span class="muted-cell">UID <?= (int)$foundUser['user_id'] ?> · 好友码 <?= e((string)$foundUser['user_code']) ?></span>
                <span class="muted-cell"><?= e((string)($foundUser['email'] ?? '')) !== '' ? e((string)$foundUser['email']) : '未绑定邮箱' ?> · 注册于 <?= e(format_ms((string)$foundUser['join_date'])) ?></span>
            </div>
            <div class="admin-player-side">
                <?php render_ptt_plate($ptt, 'md'); ?>
                <span class="frame-chip frame-<?= e($frame['key']) ?>"><?= e(ptt_frame_label($frame)) ?></span>
                <?php if ($hidden): ?><span class="pill">潜力值隐藏</span><?php endif; ?>
                <?php if ($banMessage !== null): ?><span class="pill is-warn"><?= e($banMessage) ?></span><?php endif; ?>
            </div>
        </div>

        <div class="stat-row stat-row-cards admin-stat-row">
            <div class="stat-cell card"><span class="stat-label">PTT</span><strong class="stat-number"><?= e(ptt_format($ptt)) ?></strong></div>
            <div class="stat-cell card"><span class="stat-label">Best 30 PTT</span><strong class="stat-number"><?= e(number_format($pttDetails['best_ptt'], 3, '.', '')) ?></strong></div>
            <div class="stat-cell card"><span class="stat-label">Recent 10 PTT</span><strong class="stat-number"><?= e(number_format($pttDetails['recent_ptt'], 3, '.', '')) ?></strong></div>
            <div class="stat-cell card"><span class="stat-label">Memories</span><strong class="stat-number"><?= e(number_format((int)$foundUser['ticket'])) ?></strong></div>
        </div>

        <div class="admin-links">
            <a class="text-link" href="<?= e(url('pages/player.php?' . http_build_query(['name' => (string)$foundUser['name']]))) ?>">查看公开档案 <?= nav_icon('arrow') ?></a>
        </div>

        <h3 class="admin-subtitle">Best 30</h3>
        <?php if ($pttDetails['best'] === []): ?>
            <?php render_empty_state('没有成绩', '这个玩家还没有上传过成绩。', 'trophy'); ?>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-compact">
                    <thead><tr><th>#</th><th>歌曲</th><th>难度</th><th>Score</th><th>PURE</th><th>FAR</th><th>LOST</th><th>Clear</th><th>Rating</th></tr></thead>
                    <tbody>
                    <?php foreach ($pttDetails['best'] as $score): ?>
                        <tr>
                            <td class="mono"><?= (int)$score['rank'] ?></td>
                            <td class="mono"><?= e((string)$score['song_id']) ?></td>
                            <td><span class="diff-tag <?= e(admin_difficulty_class((int)$score['difficulty'])) ?>"><?= e(admin_difficulty_label((int)$score['difficulty'])) ?></span></td>
                            <td class="mono"><?= e((string)$score['score']) ?></td>
                            <td class="mono"><?= e((string)$score['perfect_count']) ?> (<?= e((string)$score['shiny_perfect_count']) ?>)</td>
                            <td class="mono"><?= e((string)$score['near_count']) ?></td>
                            <td class="mono"><?= e((string)$score['miss_count']) ?></td>
                            <td><?= e(admin_clear_label((int)$score['clear_type'])) ?></td>
                            <td class="mono"><?= e(number_format((float)$score['rating'], 3, '.', '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <h3 class="admin-subtitle">Recent 30</h3>
        <?php if ($pttDetails['recent'] === []): ?>
            <p class="muted-cell">没有 recent30 数据。</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table table-compact">
                    <thead><tr><th>#</th><th>歌曲</th><th>难度</th><th>Score</th><th>LOST</th><th>Clear</th><th>Rating</th><th>时间</th></tr></thead>
                    <tbody>
                    <?php foreach ($pttDetails['recent'] as $index => $score): ?>
                        <tr>
                            <td class="mono"><?= $index + 1 ?></td>
                            <td class="mono"><?= e((string)$score['song_id']) ?></td>
                            <td><span class="diff-tag <?= e(admin_difficulty_class((int)$score['difficulty'])) ?>"><?= e(admin_difficulty_label((int)$score['difficulty'])) ?></span></td>
                            <td class="mono"><?= e((string)$score['score']) ?></td>
                            <td class="mono"><?= e((string)$score['miss_count']) ?></td>
                            <td><?= e(admin_clear_label((int)$score['clear_type'])) ?></td>
                            <td class="mono"><?= e(number_format((float)$score['rating'], 3, '.', '')) ?></td>
                            <td class="muted-cell"><?= e(format_ms((string)$score['time_played'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <details class="admin-details">
            <summary>全部成绩（<?= count($scores) ?> 条）</summary>
            <?php if ($scores === []): ?>
                <p class="muted-cell">没有成绩。</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead><tr><th>#</th><th>歌曲</th><th>难度</th><th>Score</th><th>Rating</th><th>Clear</th><th>时间</th></tr></thead>
                        <tbody>
                        <?php foreach ($scores as $score): ?>
                            <tr>
                                <td class="mono"><?= (int)$score['rank'] ?></td>
                                <td class="mono"><?= e((string)$score['song_id']) ?></td>
                                <td><span class="diff-tag <?= e(admin_difficulty_class((int)$score['difficulty'])) ?>"><?= e(admin_difficulty_label((int)$score['difficulty'])) ?></span></td>
                                <td class="mono"><?= e((string)$score['score']) ?></td>
                                <td class="mono"><?= e(number_format((float)$score['rating'], 3, '.', '')) ?></td>
                                <td><?= e(admin_clear_label((int)$score['clear_type'])) ?></td>
                                <td class="muted-cell"><?= e(format_ms((string)$score['time_played'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </details>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">ALL PLAYERS</span>
            <h3>全部玩家</h3>
        </div>
        <span class="pill"><?= (int)$total ?> 位</span>
    </div>

    <?php if ($players === []): ?>
        <?php render_empty_state('没有玩家', $search !== '' ? '换一个关键词再试试。' : '数据库里还没有用户。', 'users'); ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>UID</th><th>玩家</th><th>PTT</th><th>好友码</th><th>Memories</th><th>最近成绩</th><th>注册时间</th><th>状态</th></tr></thead>
                <tbody>
                <?php foreach ($players as $player): ?>
                    <tr>
                        <td class="mono"><?= (int)$player['user_id'] ?></td>
                        <td>
                            <a class="player-name" href="<?= e(url('admin/players.php?' . http_build_query(['q' => (string)$player['name']]))) ?>">
                                <?= e((string)$player['name']) ?>
                            </a>
                        </td>
                        <td class="mono"><?= e(ptt_format((float)$player['rating_ptt'])) ?></td>
                        <td class="mono"><?= e((string)$player['user_code']) ?></td>
                        <td class="mono"><?= e(number_format((int)$player['ticket'])) ?></td>
                        <td class="muted-cell">
                            <?php if ((string)$player['song_id'] !== ''): ?>
                                <?= e((string)$player['song_id']) ?> ·
                                <?= e(admin_difficulty_label((int)$player['difficulty'])) ?> ·
                                <?= e((string)$player['score']) ?>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="muted-cell"><?= e(format_ms_date((string)$player['join_date'])) ?></td>
                        <td>
                            <?php if ($player['ban_message'] !== null): ?>
                                <span class="status-dot is-banned">封禁</span>
                            <?php else: ?>
                                <span class="status-dot is-ok">正常</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php render_pagination($page, $totalPages, $pageUrl); ?>
    <?php endif; ?>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">MODIFY</span>
            <h3>玩家操作</h3>
        </div>
        <span class="pill">留空目标 = 全部玩家（仅 Memories / 曲包 / 存档）</span>
    </div>

    <div class="admin-tool-grid">
        <div class="admin-tool">
            <h4>修改 Memories</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="memories">
                <div class="field"><label>玩家（姓名 / 好友码）</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <div class="field"><label>作用范围</label>
                    <select name="scope"><option value="single">指定玩家</option><option value="all">全部玩家</option></select></div>
                <div class="field"><label>Memories</label><input name="ticket" inputmode="numeric" required></div>
                <button class="btn btn-primary btn-sm" type="submit">保存</button>
            </form>
        </div>

        <div class="admin-tool">
            <h4>修改密码</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="password">
                <input type="hidden" name="scope" value="single">
                <div class="field"><label>玩家</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <div class="field"><label>新密码（8-32）</label><input type="password" name="pwd" required></div>
                <div class="field"><label>确认密码</label><input type="password" name="pwd2" required></div>
                <button class="btn btn-primary btn-sm" type="submit">修改密码</button>
            </form>
        </div>

        <div class="admin-tool">
            <h4>封禁玩家</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="ban">
                <input type="hidden" name="scope" value="single">
                <div class="field"><label>玩家</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <p class="form-hint">旧版快捷封禁：清空密码并让游戏 token 失效（无封禁原因记录）。推荐在 <a class="text-link" href="<?= e(url('admin/users.php')) ?>">用户管理</a> 中封禁，可填写原因与时长，玩家也能在解封申诉页申诉。</p>
                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('确认封禁该玩家？')">封禁</button>
            </form>
        </div>

        <div class="admin-tool">
            <h4>删除全部成绩</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="delete_scores_user">
                <input type="hidden" name="scope" value="single">
                <div class="field"><label>玩家</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <p class="form-hint">会重置 PTT / 最近成绩，并删除 best_score 与 recent30。</p>
                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('确认删除该玩家的全部成绩？此操作不可恢复！')">删除成绩</button>
            </form>
        </div>

        <div class="admin-tool">
            <h4>单曲 / 曲包解锁</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="items">
                <div class="field"><label>玩家</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <div class="field"><label>范围</label>
                    <select name="scope"><option value="single">指定玩家</option><option value="all">全部玩家</option></select></div>
                <div class="field"><label>操作</label>
                    <select name="method"><option value="0">解锁 Unlock</option><option value="1">封锁 Lock</option></select></div>
                <button class="btn btn-primary btn-sm" type="submit">执行</button>
            </form>
        </div>

        <div class="admin-tool">
            <h4>云存档同步到成绩</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="save_sync">
                <div class="field"><label>玩家</label>
                    <input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <div class="field"><label>范围</label>
                    <select name="scope"><option value="single">指定玩家</option><option value="all">全部玩家</option></select></div>
                <p class="form-hint">把 user_save 中的云存档覆盖到 best_score，不比较分数。</p>
                <button class="btn btn-primary btn-sm" type="submit">同步</button>
            </form>
        </div>

        <div class="admin-tool admin-tool-wide">
            <h4>按条件删除成绩</h4>
            <form method="post" action="<?= e(url('admin/players.php')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="delete_scores">
                <div class="form-row">
                    <div class="field"><label>歌曲 ID（精确）</label><input name="song_id" placeholder="例如 tempestissimo"></div>
                    <div class="field"><label>难度</label>
                        <select name="difficulty">
                            <option value="-1">全部</option>
                            <option value="0">PST</option><option value="1">PRS</option>
                            <option value="2">FTR</option><option value="3">BYD</option><option value="4">ETR</option>
                        </select>
                    </div>
                    <div class="field"><label>玩家（可选）</label><input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码"></div>
                </div>
                <p class="form-hint">三项至少填写一项；只删除 best_score，不会删除 recent30。</p>
                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('确认按这些条件删除成绩？')">删除成绩</button>
            </form>
        </div>
    </div>
</section>

<?php page_end(); ?>

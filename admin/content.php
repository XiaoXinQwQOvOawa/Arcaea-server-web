<?php
declare(strict_types=1);

/**
 * 管理后台 · 内容管理
 *
 * 迁移自旧版 web 的歌曲 / 角色 / 物品 / 购买 / 奖励 / 兑换码管理。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/admin_players.php';
require_once __DIR__ . '/../includes/admin_content.php';

require_admin();

$tabs = [
    'songs'      => '歌曲',
    'characters' => '角色',
    'items'      => '物品',
    'purchases'  => '购买',
    'presents'   => '奖励',
    'redeems'    => '兑换码',
];

$tab = (string)($_GET['tab'] ?? 'songs');
if (!isset($tabs[$tab])) {
    $tab = 'songs';
}

$contentRedirect = function (string $targetTab) : never {
    redirect(url('admin/content.php?tab=' . rawurlencode($targetTab)));
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
        $contentRedirect($tab);
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'song_add') {
        [$ok, $message] = admin_song_add(
            (string)($_POST['song_id'] ?? ''),
            (string)($_POST['name'] ?? ''),
            [
                'rating_pst' => $_POST['rating_pst'] ?? '',
                'rating_prs' => $_POST['rating_prs'] ?? '',
                'rating_ftr' => $_POST['rating_ftr'] ?? '',
                'rating_byn' => $_POST['rating_byn'] ?? '',
                'rating_etr' => $_POST['rating_etr'] ?? '',
            ]
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('songs');
    }

    if ($action === 'song_delete') {
        [$ok, $message] = admin_song_delete((string)($_POST['song_id'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('songs');
    }

    if ($action === 'character_edit') {
        $levelRaw = trim((string)($_POST['level'] ?? ''));
        $level = null;
        if ($levelRaw !== '') {
            if (!is_numeric($levelRaw)) {
                flash_set('error', '等级必须是数字');
                $contentRedirect('characters');
            }
            $level = (int)$levelRaw;
        }

        $skill = trim((string)($_POST['skill_id'] ?? ''));
        $skillUncap = trim((string)($_POST['skill_id_uncap'] ?? ''));

        [$ok, $message] = admin_character_edit(
            (int)($_POST['character_id'] ?? 0),
            $level,
            $skill === '' ? null : $skill,
            $skillUncap === '' ? null : $skillUncap
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('characters');
    }

    if ($action === 'character_sync') {
        $count = admin_sync_user_char_full();
        flash_set($count > 0 ? 'success' : 'error', $count > 0
            ? '已重建 user_char_full（' . $count . ' 行）'
            : '重建 user_char_full 失败');
        $contentRedirect('characters');
    }

    if ($action === 'item_add') {
        [$ok, $message] = admin_item_add(
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? ''),
            (string)($_POST['is_available'] ?? '0') === '1'
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('items');
    }

    if ($action === 'item_delete') {
        [$ok, $message] = admin_item_delete(
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? '')
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('items');
    }

    if ($action === 'purchase_add') {
        $priceRaw = trim((string)($_POST['price'] ?? ''));
        $origRaw = trim((string)($_POST['orig_price'] ?? ''));
        $price = $priceRaw === '' ? null : filter_var($priceRaw, FILTER_VALIDATE_INT);
        $orig = $origRaw === '' ? null : filter_var($origRaw, FILTER_VALIDATE_INT);
        if ($price === false || $orig === false) {
            flash_set('error', '价格必须是整数');
            $contentRedirect('purchases');
        }

        $fromValue = trim((string)($_POST['discount_from'] ?? ''));
        $toValue = trim((string)($_POST['discount_to'] ?? ''));
        $fromTs = null;
        $toTs = null;
        if ($fromValue !== '') {
            $parsed = strtotime($fromValue);
            if ($parsed === false) {
                flash_set('error', '折扣开始时间格式不正确');
                $contentRedirect('purchases');
            }
            $fromTs = $parsed * 1000;
        }
        if ($toValue !== '') {
            $parsed = strtotime($toValue);
            if ($parsed === false) {
                flash_set('error', '折扣结束时间格式不正确');
                $contentRedirect('purchases');
            }
            $toTs = $parsed * 1000;
        }

        [$ok, $message] = admin_purchase_add(
            (string)($_POST['purchase_name'] ?? ''),
            $price,
            $orig,
            $fromTs,
            $toTs,
            (string)($_POST['discount_reason'] ?? '0')
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('purchases');
    }

    if ($action === 'purchase_delete') {
        [$ok, $message] = admin_purchase_delete((string)($_POST['purchase_name'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('purchases');
    }

    if ($action === 'purchase_item_add') {
        $amountRaw = trim((string)($_POST['amount'] ?? '1'));
        $amount = filter_var($amountRaw, FILTER_VALIDATE_INT);
        if ($amount === false) {
            flash_set('error', '数量必须是整数');
            $contentRedirect('purchases');
        }
        [$ok, $message] = admin_purchase_item_add(
            (string)($_POST['purchase_name'] ?? ''),
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? ''),
            (int)$amount
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('purchases');
    }

    if ($action === 'purchase_item_delete') {
        [$ok, $message] = admin_purchase_item_delete(
            (string)($_POST['purchase_name'] ?? ''),
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? '')
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('purchases');
    }

    if ($action === 'present_add') {
        $expireValue = trim((string)($_POST['expire_ts'] ?? ''));
        $expire = $expireValue === '' ? false : strtotime($expireValue);
        if ($expire === false) {
            flash_set('error', '过期时间格式不正确');
            $contentRedirect('presents');
        }
        $amount = (int)($_POST['amount'] ?? 1);
        [$ok, $message] = admin_present_add(
            (string)($_POST['present_id'] ?? ''),
            $expire * 1000,
            (string)($_POST['description'] ?? ''),
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? ''),
            $amount
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('presents');
    }

    if ($action === 'present_delete') {
        [$ok, $message] = admin_present_delete((string)($_POST['present_id'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('presents');
    }

    if ($action === 'present_deliver') {
        $scope = (string)($_POST['scope'] ?? 'single') === 'all' ? 'all' : 'single';
        $userId = null;
        if ($scope === 'single') {
            $user = admin_user_find(
                (string)($_POST['name'] ?? ''),
                (string)($_POST['user_code'] ?? '')
            );
            if ($user === null) {
                flash_set('error', '玩家不存在');
                $contentRedirect('presents');
            }
            $userId = (int)$user['user_id'];
        }
        [$ok, $message] = admin_present_deliver($userId, (string)($_POST['present_id'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('presents');
    }

    if ($action === 'redeem_add') {
        $amountRaw = trim((string)($_POST['redeem_amount'] ?? ''));
        $amount = $amountRaw === '' ? 0 : filter_var($amountRaw, FILTER_VALIDATE_INT);
        if ($amount === false) {
            flash_set('error', '生成数量必须是整数');
            $contentRedirect('redeems');
        }
        $itemAmount = (int)($_POST['item_amount'] ?? 1);
        [$ok, $message] = admin_redeem_add(
            (string)($_POST['code'] ?? ''),
            (int)$amount,
            (int)($_POST['redeem_type'] ?? 0),
            (string)($_POST['item_id'] ?? ''),
            (string)($_POST['type'] ?? ''),
            $itemAmount
        );
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('redeems');
    }

    if ($action === 'redeem_delete') {
        [$ok, $message] = admin_redeem_delete((string)($_POST['code'] ?? ''));
        flash_set($ok ? 'success' : 'error', $message);
        $contentRedirect('redeems');
    }

    flash_set('error', '未知操作');
    $contentRedirect($tab);
}

$search = trim((string)($_GET['q'] ?? ''));
$charts = $tab === 'songs' ? admin_chart_list($search) : [];
$characters = $tab === 'characters' ? admin_character_list() : [];
$items = $tab === 'items' ? admin_item_list() : [];
$purchases = $tab === 'purchases' ? admin_purchase_list() : [];
$presents = $tab === 'presents' ? admin_present_list() : [];
$redeems = $tab === 'redeems' ? admin_redeem_list() : [];
$skillIds = admin_skill_ids();

$topSong = null;
$topRows = [];
$topError = null;
if ($tab === 'songs' && isset($_GET['top'])) {
    [$topSong, $topRows, $topError] = admin_chart_top(
        (string)($_GET['sid'] ?? ''),
        (int)($_GET['difficulty'] ?? 0)
    );
}

$redeemCode = $tab === 'redeems' ? trim((string)($_GET['code'] ?? '')) : '';
$redeemUsers = $redeemCode !== '' ? admin_redeem_users($redeemCode) : [];

$csrf = csrf_token();

page_start([
    'title'    => '内容管理',
    'heading'  => '内容管理',
    'eyebrow'  => 'ADMIN · CONTENT',
    'subtitle' => '维护歌曲定数、角色、物品、购买项、奖励与兑换码。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">CONTENT DATABASE</span>
        <h2>游戏内容与商店数据</h2>
        <p>这里的修改会直接写入游戏数据库，请确认 ID、类型和数量后再保存。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= count($charts) + count($characters) + count($items) + count($purchases) + count($presents) + count($redeems) ?></span>
        <span class="big-number-label">当前页数据条数</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('content'); ?>

<div class="tabs admin-content-tabs">
    <?php foreach ($tabs as $key => $label): ?>
        <a href="<?= e(url('admin/content.php?tab=' . rawurlencode($key))) ?>" class="<?= $tab === $key ? 'is-active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($tab === 'songs'): ?>
    <section class="card">
        <div class="card-head">
            <div><span class="eyebrow">CHARTS</span><h3>谱面信息</h3></div>
            <span class="pill"><?= count($charts) ?> 首</span>
        </div>
        <form class="filter-bar" method="get" action="<?= e(url('admin/content.php')) ?>">
            <input type="hidden" name="tab" value="songs">
            <label class="search-box"><?= nav_icon('search') ?><input type="search" name="q" value="<?= e($search) ?>" placeholder="搜索 song_id 或名称"></label>
            <button class="btn btn-ghost" type="submit">筛选</button>
            <?php if ($search !== ''): ?><a class="btn btn-quiet" href="<?= e(url('admin/content.php?tab=songs')) ?>">重置</a><?php endif; ?>
        </form>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>song_id</th><th>名称</th><th>PST</th><th>PRS</th><th>FTR</th><th>BYD</th><th>ETR</th></tr></thead>
                <tbody>
                <?php foreach ($charts as $chart): ?>
                    <tr>
                        <td class="mono"><?= e((string)$chart['song_id']) ?></td>
                        <td><?= e((string)$chart['name']) ?></td>
                        <?php foreach (['rating_pst', 'rating_prs', 'rating_ftr', 'rating_byn', 'rating_etr'] as $key): ?>
                            <td class="mono"><?= $chart[$key] === null ? '—' : e(number_format((float)$chart[$key], 1, '.', '')) ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD</span><h3>添加歌曲</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=songs')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="song_add">
                <div class="field"><label>song_id</label><input name="song_id" required></div>
                <div class="field"><label>名称</label><input name="name" required></div>
                <div class="field-row">
                    <div class="field"><label>PST 定数</label><input name="rating_pst" placeholder="-1 表示没有"></div>
                    <div class="field"><label>PRS 定数</label><input name="rating_prs" placeholder="-1"></div>
                    <div class="field"><label>FTR 定数</label><input name="rating_ftr" placeholder="-1"></div>
                </div>
                <div class="field-row">
                    <div class="field"><label>BYD 定数</label><input name="rating_byd" placeholder="-1"></div>
                    <div class="field"><label>ETR 定数</label><input name="rating_etr" placeholder="-1"></div>
                </div>
                <button class="btn btn-primary" type="submit">添加歌曲</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE</span><h3>删除歌曲</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=songs')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="song_delete">
                <div class="field"><label>song_id</label><input name="song_id" required></div>
                <p class="form-hint">只删除 chart 表中的谱面信息，不会删除玩家成绩。</p>
                <button class="btn btn-danger" type="submit" onclick="return confirm('确认删除这个谱面？')">删除歌曲</button>
            </form>
        </section>
    </div>

    <section class="card">
        <div class="card-head"><div><span class="eyebrow">CHART TOP</span><h3>单谱面排行榜</h3></div></div>
        <form class="filter-bar" method="get" action="<?= e(url('admin/content.php')) ?>">
            <input type="hidden" name="tab" value="songs">
            <input type="hidden" name="top" value="1">
            <label class="search-box"><?= nav_icon('search') ?><input type="search" name="sid" value="<?= e((string)($_GET['sid'] ?? '')) ?>" placeholder="song_id（模糊匹配，取第一个）"></label>
            <select name="difficulty" class="select">
                <?php foreach ([0 => 'PST', 1 => 'PRS', 2 => 'FTR', 3 => 'BYD', 4 => 'ETR'] as $value => $label): ?>
                    <option value="<?= $value ?>" <?= (int)($_GET['difficulty'] ?? 0) === $value ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-ghost" type="submit">查询</button>
        </form>
        <?php if ($topError !== null): ?>
            <div class="alert alert-error"><?= e($topError) ?></div>
        <?php elseif ($topSong !== null): ?>
            <h4 class="admin-subtitle"><?= e((string)$topSong['song_id']) ?> · <?= e((string)$topSong['name']) ?> · <?= e(admin_difficulty_label((int)($_GET['difficulty'] ?? 0))) ?></h4>
            <?php if ($topRows === []): ?>
                <p class="muted-cell">这个谱面还没有成绩。</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead><tr><th>#</th><th>玩家</th><th>UID</th><th>Score</th><th>PURE</th><th>FAR</th><th>LOST</th><th>Clear</th><th>时间</th></tr></thead>
                        <tbody>
                        <?php foreach ($topRows as $row): ?>
                            <tr>
                                <td class="mono">#<?= (int)$row['rank'] ?></td>
                                <td><?= e((string)($row['name'] ?? '已删除用户')) ?></td>
                                <td class="mono"><?= (int)$row['user_id'] ?></td>
                                <td class="mono"><?= e((string)$row['score']) ?></td>
                                <td class="mono"><?= e((string)$row['perfect_count']) ?> (<?= e((string)$row['shiny_perfect_count']) ?>)</td>
                                <td class="mono"><?= e((string)$row['near_count']) ?></td>
                                <td class="mono"><?= e((string)$row['miss_count']) ?></td>
                                <td><?= e(admin_clear_label((int)$row['clear_type'])) ?></td>
                                <td class="muted-cell"><?= e(format_ms((string)$row['time_played'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </section>

<?php elseif ($tab === 'characters'): ?>
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">CHARACTERS</span><h3>角色信息</h3></div><span class="pill"><?= count($characters) ?> 个</span></div>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>ID</th><th>名称</th><th>Max Lv</th><th>Frag 1/20/30</th><th>Prog 1/20/30</th><th>OD 1/20/30</th><th>Skill</th><th>Uncap Skill</th><th>Uncap</th></tr></thead>
                <tbody>
                <?php foreach ($characters as $character): ?>
                    <tr>
                        <td class="mono"><?= (int)$character['character_id'] ?></td>
                        <td><?= e((string)$character['name']) ?></td>
                        <td class="mono"><?= (int)$character['max_level'] ?></td>
                        <td class="mono"><?= e((string)$character['frag1']) ?> / <?= e((string)$character['frag20']) ?> / <?= e((string)$character['frag30']) ?></td>
                        <td class="mono"><?= e((string)$character['prog1']) ?> / <?= e((string)$character['prog20']) ?> / <?= e((string)$character['prog30']) ?></td>
                        <td class="mono"><?= e((string)$character['overdrive1']) ?> / <?= e((string)$character['overdrive20']) ?> / <?= e((string)$character['overdrive30']) ?></td>
                        <td class="mono"><?= e((string)$character['skill_id']) ?></td>
                        <td class="mono"><?= e((string)$character['skill_id_uncap']) ?></td>
                        <td><?= (int)$character['is_uncapped'] === 1 ? '是' : '否' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">EDIT</span><h3>修改角色</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=characters')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="character_edit">
                <datalist id="skill-ids">
                    <?php foreach ($skillIds as $skill): ?><option value="<?= e($skill) ?>"></option><?php endforeach; ?>
                </datalist>
                <div class="field"><label>角色 ID</label><input name="character_id" inputmode="numeric" required></div>
                <div class="field"><label>Max Level（留空不修改）</label><input name="level" inputmode="numeric"></div>
                <div class="field"><label>Skill ID（留空不修改，No_skill 清空）</label><input name="skill_id" list="skill-ids"></div>
                <div class="field"><label>Uncapped Skill ID（留空不修改，No_skill 清空）</label><input name="skill_id_uncap" list="skill-ids"></div>
                <button class="btn btn-primary" type="submit">保存角色</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">SYNC</span><h3>重建用户角色</h3></div></div>
            <p class="form-hint">用 character 表重建所有用户的 user_char_full，适用于新增角色后同步全解数据。</p>
            <form method="post" action="<?= e(url('admin/content.php?tab=characters')) ?>">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="character_sync">
                <button class="btn btn-primary" type="submit" onclick="return confirm('确认重建所有用户的 user_char_full？')">重建 user_char_full</button>
            </form>
        </section>
    </div>

<?php elseif ($tab === 'items'): ?>
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">ITEMS</span><h3>物品列表</h3></div><span class="pill"><?= count($items) ?> 个</span></div>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>item_id</th><th>类型</th><th>可用</th></tr></thead>
                <tbody>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td class="mono"><?= e((string)$item['item_id']) ?></td>
                        <td><?= e((string)$item['type']) ?></td>
                        <td><?= (int)$item['is_available'] === 1 ? '是' : '否' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD</span><h3>添加物品</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=items')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="item_add">
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>类型</label>
                    <select name="type"><option value="single">single</option><option value="pack">pack</option><option value="world_song">world_song</option><option value="character">character</option><option value="core">core</option></select>
                </div>
                <div class="field"><label>是否可用</label>
                    <select name="is_available"><option value="1">是</option><option value="0">否</option></select>
                </div>
                <button class="btn btn-primary" type="submit">添加物品</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE</span><h3>删除物品</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=items')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="item_delete">
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>类型</label>
                    <select name="type"><option value="single">single</option><option value="pack">pack</option><option value="world_song">world_song</option><option value="character">character</option><option value="core">core</option></select>
                </div>
                <button class="btn btn-danger" type="submit" onclick="return confirm('确认删除这个物品？')">删除物品</button>
            </form>
        </section>
    </div>

<?php elseif ($tab === 'purchases'): ?>
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">PURCHASES</span><h3>购买项目</h3></div><span class="pill"><?= count($purchases) ?> 个</span></div>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>名称</th><th>价格</th><th>原价</th><th>折扣开始</th><th>折扣结束</th><th>兑换券</th><th>包含物品</th></tr></thead>
                <tbody>
                <?php foreach ($purchases as $purchase): ?>
                    <tr>
                        <td class="mono"><?= e((string)$purchase['purchase_name']) ?></td>
                        <td class="mono"><?= $purchase['price'] === null ? '—' : (int)$purchase['price'] ?></td>
                        <td class="mono"><?= $purchase['orig_price'] === null ? '—' : (int)$purchase['orig_price'] ?></td>
                        <td class="muted-cell"><?= $purchase['discount_from'] !== null && (int)$purchase['discount_from'] >= 0 ? e(format_ms((string)$purchase['discount_from'])) : '—' ?></td>
                        <td class="muted-cell"><?= $purchase['discount_to'] !== null && (int)$purchase['discount_to'] >= 0 ? e(format_ms((string)$purchase['discount_to'])) : '—' ?></td>
                        <td><?= (string)$purchase['discount_reason'] === 'anni5tix' ? '是' : '否' ?></td>
                        <td class="muted-cell">
                            <?php foreach ($purchase['items'] as $item): ?>
                                <div><?= e((string)$item['item_id']) ?> · <?= e((string)$item['type']) ?> × <?= (int)$item['amount'] ?></div>
                            <?php endforeach; ?>
                            <?php if ($purchase['items'] === []): ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD</span><h3>添加购买项目</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=purchases')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="purchase_add">
                <div class="field"><label>purchase_name</label><input name="purchase_name" required></div>
                <div class="field-row">
                    <div class="field"><label>价格（留空=NULL）</label><input name="price" inputmode="numeric"></div>
                    <div class="field"><label>原价（留空=NULL）</label><input name="orig_price" inputmode="numeric"></div>
                </div>
                <div class="field-row">
                    <div class="field"><label>折扣开始</label><input type="datetime-local" name="discount_from"></div>
                    <div class="field"><label>折扣结束</label><input type="datetime-local" name="discount_to"></div>
                </div>
                <div class="field"><label>是否允许兑换券</label>
                    <select name="discount_reason"><option value="0">否</option><option value="anni5tix">是</option></select>
                </div>
                <button class="btn btn-primary" type="submit">添加购买项目</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE</span><h3>删除购买项目</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=purchases')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="purchase_delete">
                <div class="field"><label>purchase_name</label><input name="purchase_name" required></div>
                <p class="form-hint">会同时删除 purchase_item 中的关联物品。</p>
                <button class="btn btn-danger" type="submit" onclick="return confirm('确认删除这个购买项目？')">删除购买项目</button>
            </form>
        </section>
    </div>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD ITEM</span><h3>添加购买项目物品</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=purchases')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="purchase_item_add">
                <div class="field"><label>purchase_name</label><input name="purchase_name" required></div>
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>类型</label>
                    <select name="type"><option value="single">single</option><option value="pack">pack</option><option value="world_song">world_song</option><option value="character">character</option><option value="core">core</option></select>
                </div>
                <div class="field"><label>数量</label><input name="amount" value="1" inputmode="numeric" required></div>
                <button class="btn btn-primary" type="submit">添加物品</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE ITEM</span><h3>删除购买项目物品</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=purchases')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="purchase_item_delete">
                <div class="field"><label>purchase_name</label><input name="purchase_name" required></div>
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>类型</label>
                    <select name="type"><option value="single">single</option><option value="pack">pack</option><option value="world_song">world_song</option><option value="character">character</option><option value="core">core</option></select>
                </div>
                <button class="btn btn-danger" type="submit" onclick="return confirm('确认删除这个购买项目物品？')">删除物品</button>
            </form>
        </section>
    </div>

<?php elseif ($tab === 'presents'): ?>
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">PRESENTS</span><h3>奖励列表</h3></div><span class="pill"><?= count($presents) ?> 个</span></div>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>present_id</th><th>过期时间</th><th>描述</th><th>物品</th></tr></thead>
                <tbody>
                <?php foreach ($presents as $present): ?>
                    <tr>
                        <td class="mono"><?= e((string)$present['present_id']) ?></td>
                        <td class="muted-cell"><?= e(format_ms((string)$present['expire_ts'])) ?></td>
                        <td><?= e((string)$present['description']) ?></td>
                        <td class="muted-cell">
                            <?php foreach ($present['items'] as $item): ?>
                                <div><?= e((string)$item['item_id']) ?> · <?= e((string)$item['type']) ?> × <?= (int)$item['amount'] ?></div>
                            <?php endforeach; ?>
                            <?php if ($present['items'] === []): ?>—<?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD</span><h3>添加奖励</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=presents')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="present_add">
                <div class="field"><label>present_id</label><input name="present_id" required></div>
                <div class="field"><label>描述</label><input name="description" required></div>
                <div class="field"><label>过期时间</label><input type="datetime-local" name="expire_ts" required></div>
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>类型</label>
                    <select name="type">
                        <option value="single">single</option><option value="world_song">world_song</option>
                        <option value="world_unlock">world_unlock</option><option value="character">character</option>
                        <option value="core">core</option><option value="fragment">fragment</option>
                        <option value="memory">memory</option><option value="anni5tix">anni5tix</option>
                        <option value="pick_ticket">pick_ticket</option>
                    </select>
                </div>
                <div class="field"><label>数量</label><input name="amount" value="1" inputmode="numeric" required></div>
                <button class="btn btn-primary" type="submit">添加奖励</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE / DELIVER</span><h3>删除或分发奖励</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=presents')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="present_delete">
                <div class="field"><label>删除 present_id</label><input name="present_id" required></div>
                <button class="btn btn-danger btn-sm" type="submit" onclick="return confirm('确认删除这个奖励？')">删除奖励</button>
            </form>
            <hr class="admin-hr">
            <form method="post" action="<?= e(url('admin/content.php?tab=presents')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="present_deliver">
                <div class="field"><label>present_id</label><input name="present_id" required></div>
                <div class="field"><label>分发范围</label>
                    <select name="scope"><option value="single">指定玩家</option><option value="all">全部玩家</option></select>
                </div>
                <div class="field"><label>玩家（指定玩家时）</label><input name="name" placeholder="用户名"><input name="user_code" placeholder="好友码（优先）"></div>
                <button class="btn btn-primary btn-sm" type="submit">分发奖励</button>
            </form>
        </section>
    </div>

<?php elseif ($tab === 'redeems'): ?>
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">REDEEM CODES</span><h3>兑换码列表</h3></div><span class="pill"><?= count($redeems) ?> 个</span></div>
        <div class="table-wrap">
            <table class="table table-compact">
                <thead><tr><th>code</th><th>类型</th><th>物品</th><th>使用情况</th></tr></thead>
                <tbody>
                <?php foreach ($redeems as $redeem): ?>
                    <tr>
                        <td class="mono"><?= e((string)$redeem['code']) ?></td>
                        <td><?= (int)$redeem['type'] === 0 ? '一次性' : '每人一次' ?></td>
                        <td class="muted-cell">
                            <?php foreach ($redeem['items'] as $item): ?>
                                <div><?= e((string)$item['item_id']) ?> · <?= e((string)$item['type']) ?> × <?= (int)$item['amount'] ?></div>
                            <?php endforeach; ?>
                            <?php if ($redeem['items'] === []): ?>—<?php endif; ?>
                        </td>
                        <td><a class="text-link" href="<?= e(url('admin/content.php?' . http_build_query(['tab' => 'redeems', 'code' => (string)$redeem['code']]))) ?>">查看使用者</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>

    <?php if ($redeemCode !== ''): ?>
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">USERS</span><h3>兑换码 <?= e($redeemCode) ?> 的使用者</h3></div><span class="pill"><?= count($redeemUsers) ?> 人</span></div>
            <?php if ($redeemUsers === []): ?>
                <p class="muted-cell">还没有玩家使用这个兑换码。</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table table-compact">
                        <thead><tr><th>UID</th><th>玩家</th><th>好友码</th></tr></thead>
                        <tbody>
                        <?php foreach ($redeemUsers as $user): ?>
                            <tr><td class="mono"><?= (int)$user['user_id'] ?></td><td><?= e((string)$user['name']) ?></td><td class="mono"><?= e((string)$user['user_code']) ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <div class="grid grid-2">
        <section class="card">
            <div class="card-head"><div><span class="eyebrow">ADD</span><h3>添加兑换码</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=redeems')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="redeem_add">
                <div class="field"><label>指定兑换码（10-20 字符，留空则随机生成）</label><input name="code"></div>
                <div class="field"><label>随机生成数量（1-1000，指定 code 时留空）</label><input name="redeem_amount" inputmode="numeric"></div>
                <div class="field"><label>类型</label>
                    <select name="redeem_type"><option value="0">一次性</option><option value="1">每人一次</option></select>
                </div>
                <div class="field"><label>item_id</label><input name="item_id" required></div>
                <div class="field"><label>物品类型</label>
                    <select name="type">
                        <option value="single">single</option><option value="pack">pack</option>
                        <option value="world_song">world_song</option><option value="world_unlock">world_unlock</option>
                        <option value="character">character</option><option value="core">core</option>
                        <option value="fragment">fragment</option><option value="memory">memory</option>
                        <option value="anni5tix">anni5tix</option><option value="pick_ticket">pick_ticket</option>
                    </select>
                </div>
                <div class="field"><label>数量</label><input name="item_amount" value="1" inputmode="numeric" required></div>
                <button class="btn btn-primary" type="submit">添加兑换码</button>
            </form>
        </section>

        <section class="card">
            <div class="card-head"><div><span class="eyebrow">DELETE</span><h3>删除兑换码</h3></div></div>
            <form method="post" action="<?= e(url('admin/content.php?tab=redeems')) ?>" class="form">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="redeem_delete">
                <div class="field"><label>code</label><input name="code" required></div>
                <p class="form-hint">会同时删除 user_redeem 与 redeem_item 中的关联记录。</p>
                <button class="btn btn-danger" type="submit" onclick="return confirm('确认删除这个兑换码？')">删除兑换码</button>
            </form>
        </section>
    </div>
<?php endif; ?>

<?php page_end(); ?>

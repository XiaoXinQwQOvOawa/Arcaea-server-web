<?php
declare(strict_types=1);

/**
 * 用户设置：记忆源点 / 全解开关
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$user = current_user();
if ($user === null) {
    redirect(url('login.php'));
}

$uid = (int)$user['user_id'];
$name = (string)$user['name'];
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? 'memories');

    if (!csrf_check()) {
        $error = '会话已过期，请刷新页面后重试';
    } elseif ($action === 'full_unlock') {
        $states = [];
        foreach (full_unlock_features() as $feature => $key) {
            $states[$feature] = isset($_POST['full_unlock_' . $feature])
                && (string)$_POST['full_unlock_' . $feature] === '1';
        }

        try {
            $db = app_db();
            $db->beginTransaction();
            foreach ($states as $feature => $enabled) {
                user_set_full_unlock($uid, $feature, $enabled);
            }
            remove_legacy_full_unlock($uid);

            if ($states['character']) {
                // 开启全解搭档时补齐 user_char_full，旧账号也能拿到后来新增的搭档
                $db->prepare(
                    'INSERT IGNORE INTO user_char_full
                        (user_id, character_id, level, exp, is_uncapped, is_uncapped_override, skill_flag)
                     SELECT :id, character_id, max_level,
                            CASE WHEN max_level = 30 THEN 25000 ELSE 10000 END,
                            is_uncapped, 0, 0
                     FROM characters'
                )->execute([':id' => $uid]);
            }

            $db->commit();
            flash_set('success', '全解开关已保存，重新登录游戏后生效');
            redirect(url('pages/settings.php'));
        } catch (Throwable $e) {
            if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
                $db->rollBack();
            }
            $error = '保存全解开关失败：' . $e->getMessage();
        }
    } elseif ($action === 'user_code') {
        [$ok, $msg] = user_set_code($uid, (string)($_POST['user_code'] ?? ''));
        if ($ok) {
            flash_set('success', $msg);
            redirect(url('pages/settings.php'));
        }
        $error = $msg;
    } elseif ($action === 'qq') {
        $qq = trim((string)($_POST['qq'] ?? ''));
        if (isset($_POST['unbind'])) {
            $qq = '';
        }

        if ($qq !== '' && !preg_match('/^[1-9][0-9]{4,11}$/', $qq)) {
            $error = 'QQ 号必须是 5-12 位数字，且不能以 0 开头';
        } else {
            try {
                user_set_qq($uid, $qq);
                flash_set('success', $qq === '' ? '已解绑 QQ 头像' : 'QQ 头像已保存');
                redirect(url('pages/settings.php'));
            } catch (Throwable $e) {
                $error = '保存 QQ 号失败：' . $e->getMessage();
            }
        }
    } else {
        $raw = trim((string)($_POST['memories'] ?? ''));
        $value = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100000],
        ]);

        if ($value === false) {
            $error = '记忆源点必须是 1 - 100000 之间的整数';
        } else {
            app_db()->prepare('UPDATE user SET ticket = :ticket WHERE user_id = :id')
                ->execute([':ticket' => $value, ':id' => $uid]);
            flash_set('success', '记忆源点已更新为 ' . number_format($value));
            redirect(url('pages/settings.php'));
        }
    }
}

$memories = isset($user['ticket']) && is_numeric($user['ticket'])
    ? (int)$user['ticket']
    : 0;

$unlockOptions = [
    'character'     => ['label' => '全解搭档', 'desc' => '解锁全部搭档（读取 user_char_full）；关闭后恢复为真实拥有的搭档。'],
    'world_song'    => ['label' => '全解世界歌曲', 'desc' => '解锁全部世界模式歌曲。'],
    'world_unlock'  => ['label' => '全解世界场景', 'desc' => '解锁全部世界模式场景（World Scenery）。'],
    'online_banner' => ['label' => '全解在线横幅', 'desc' => '解锁全部在线名片背景（Online Banner）。'],
];
$unlockStates = [];
foreach (full_unlock_features() as $feature => $key) {
    $unlockStates[$feature] = user_full_unlock($uid, $feature);
}
$unlockCount = count(array_filter($unlockStates));
$qqBound = user_qq_bound($uid);
$qqEffective = user_qq($uid);
$qqFromEmail = $qqBound === '' && $qqEffective !== '';
$userCode = (string)$user['user_code'];
$csrf = csrf_token();

page_start([
    'title'    => '用户设置',
    'heading'  => '用户设置',
    'eyebrow'  => 'ACCOUNT · SETTINGS',
    'subtitle' => '修改好友码、记忆源点、全解开关与 QQ 头像。',
    'active'   => 'settings',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">ACCOUNT SETTINGS</span>
        <h2>调整你的账号设置</h2>
        <p>好友码、记忆源点与 QQ 头像会立即写入服务器数据库；四个全解开关由你自己选择，默认关闭，修改后重新登录游戏才会生效。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= e(number_format($memories)) ?></span>
        <span class="big-number-label">当前 Memories</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="grid grid-2 grid-wide-left">
    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">SET VALUE</span>
                <h3>设置新的记忆源点</h3>
            </div>
            <?= nav_icon('gem') ?>
        </div>

        <form method="post" action="<?= e(url('pages/settings.php')) ?>" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="memories">

            <div class="field">
                <label for="memories">记忆源点数量（1 - 100000）</label>
                <input type="number" id="memories" name="memories" min="1" max="100000" step="1"
                       value="<?= e((string)$memories) ?>" required>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">保存修改</button>
                <a class="btn btn-ghost" href="<?= e(url('pages/profile.php')) ?>">返回账号</a>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">FULL UNLOCK</span>
                <h3>全解开关</h3>
            </div>
            <span class="pill <?= $unlockCount > 0 ? 'is-ok' : '' ?>">
                <?= $unlockCount > 0 ? '已开启 ' . $unlockCount . ' / ' . count($unlockOptions) : '已关闭' ?>
            </span>
        </div>

        <form method="post" action="<?= e(url('pages/settings.php')) ?>" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="full_unlock">

            <?php foreach ($unlockOptions as $feature => $option): ?>
                <label class="switch">
                    <input type="checkbox" name="full_unlock_<?= e($feature) ?>" value="1"
                        <?= !empty($unlockStates[$feature]) ? 'checked' : '' ?>>
                    <span class="switch-text">
                        <strong><?= e($option['label']) ?></strong>
                        <small><?= e($option['desc']) ?></small>
                    </span>
                </label>
            <?php endforeach; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">保存开关</button>
            </div>
        </form>

        <p class="form-hint">
            四个开关互相独立，默认关闭。开启全解搭档时服务器会读取 user_char_full 并在需要时补齐缺失的搭档记录，
            但不会修改你真实的 user_char / 物品数据；关闭后立即恢复为真实解锁状态。
        </p>
    </section>
</div>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">FRIEND CODE</span>
            <h3>好友码</h3>
        </div>
        <span class="pill mono">当前 <?= e($userCode) ?></span>
    </div>

    <form method="post" action="<?= e(url('pages/settings.php')) ?>" class="form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="user_code">

        <div class="field">
            <label for="user_code">新的好友码（9 位数字）</label>
            <input type="text" id="user_code" name="user_code" inputmode="numeric"
                   pattern="[0-9]{9}" maxlength="9" value="<?= e($userCode) ?>" required>
            <p class="hint">范围 000000000 - 999999999，且不能被其他玩家使用。</p>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary">保存好友码</button>
        </div>
    </form>

    <p class="form-hint">
        好友码用于游戏内添加好友。修改后请重新登录游戏客户端，新的好友码才会同步显示。
    </p>
</section>

<section class="card">
    <div class="card-head">
        <div>
            <span class="eyebrow">QQ AVATAR</span>
            <h3>QQ 头像</h3>
        </div>
        <span class="pill <?= $qqEffective !== '' ? 'is-ok' : '' ?>">
            <?= $qqBound !== '' ? '已绑定' : ($qqFromEmail ? '使用邮箱 QQ' : '未绑定') ?>
        </span>
    </div>

    <div class="qq-setting">
        <div class="qq-preview">
            <?php render_avatar($name, $qqEffective, 'avatar avatar-xl'); ?>
        </div>

        <form method="post" action="<?= e(url('pages/settings.php')) ?>" class="form">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="qq">

            <div class="field">
                <label for="qq">QQ 号（5-12 位数字）</label>
                <input type="text" id="qq" name="qq" inputmode="numeric" pattern="[1-9][0-9]{4,11}"
                       maxlength="12" placeholder="例如 123456789" value="<?= e($qqBound) ?>">
                <?php if ($qqFromEmail): ?>
                    <p class="hint">检测到注册邮箱是 QQ 邮箱，未显式绑定时会自动使用邮箱中的 QQ 号作为头像。</p>
                <?php endif; ?>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">保存 QQ 号</button>
                <?php if ($qqBound !== ''): ?>
                    <button type="submit" name="unbind" value="1" class="btn btn-quiet">解绑</button>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <p class="form-hint">
        绑定后网页会用 QQ 头像替换名字首字头像；未绑定时，如果注册邮箱是「QQ号@qq.com」，会自动使用邮箱中的 QQ 号。
        QQ 号只用于生成头像，不会以文字形式展示在公开页面。如果头像加载失败，会自动回退为名字首字。头像来源：q.qlogo.cn。
    </p>
</section>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">NOTICE</span>
            <h3>说明</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>好友码必须是 9 位数字（000000000 - 999999999），且不能与其他玩家重复。</li>
        <li><span class="note-dot"></span>记忆源点用于购买歌曲、搭档与体力恢复。</li>
        <li><span class="note-dot"></span>数值范围限制为 1 - 100000，超出范围会被拒绝。</li>
        <li><span class="note-dot"></span>四个全解开关互相独立，只影响服务器下发的内容；关闭后恢复为你真实拥有的搭档与物品。</li>
        <li><span class="note-dot"></span>开启全解搭档后，搭档觉醒 / 升级等操作会被服务器拒绝，这是全解状态下的正常行为。</li>
        <li><span class="note-dot"></span>QQ 头像绑定后对所有登录用户可见；未绑定时，QQ 邮箱注册的账号会自动使用邮箱中的 QQ 号。</li>
        <li><span class="note-dot"></span>修改只影响当前账号，不会影响其他玩家。</li>
    </ul>
    <div class="note-footer">
        <?= nav_icon('clock') ?>
        <span>数据库写入是即时的，但游戏客户端需要重新登录才会读取新值。</span>
    </div>
</section>

<?php page_end(); ?>

<?php
declare(strict_types=1);

/**
 * 管理后台 · 系统工具
 *
 * 提供以下数据库维护操作：
 * - 刷新全部成绩 rating
 * - 通过共享数据库请求刷新 Python 内存缓存
 * - 同步全部云存档到成绩
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/admin_players.php';
require_once __DIR__ . '/../includes/admin_system.php';

require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_check()) {
        flash_set('error', '会话已过期，请刷新页面后重试');
        redirect(url('admin/system.php'));
    }

    $action = (string)($_POST['action'] ?? '');

    if ($action === 'refresh_ratings') {
        @set_time_limit(0);
        $result = admin_refresh_all_score_ratings();
        flash_set($result['scores'] > 0 || $result['recent'] > 0 ? 'success' : 'error',
            $result['scores'] > 0 || $result['recent'] > 0
                ? '评分刷新完成：' . $result['scores'] . ' 条 best_score，' . $result['recent'] . ' 条 recent30'
                : '评分刷新失败，请检查数据库');
        redirect(url('admin/system.php'));
    }

    if ($action === 'sync_saves_all') {
        @set_time_limit(0);
        $result = admin_sync_user_saves(null);
        flash_set($result['scores'] > 0 ? 'success' : 'error',
            $result['scores'] > 0
                ? '全部云存档同步完成：' . $result['users'] . ' 位玩家，' . $result['scores'] . ' 条成绩，已重算 ' . $result['ptt_updated'] . ' 位玩家的 PTT'
                : '没有可同步的云存档');
        redirect(url('admin/system.php'));
    }

    if (in_array($action, ['refresh_songhash', 'refresh_bundle', 'refresh_worldmap'], true)) {
        $task = match ($action) {
            'refresh_songhash' => 'songhash',
            'refresh_bundle'   => 'bundle',
            'refresh_worldmap' => 'worldmap',
            default            => '',
        };
        [$ok, $message] = admin_queue_cache_refresh($task);
        flash_set($ok ? 'success' : 'error', $message);
        redirect(url('admin/system.php'));
    }

    flash_set('error', '未知操作');
    redirect(url('admin/system.php'));
}

$config = app_config();
$dbConfig = is_array($config['db'] ?? null) ? $config['db'] : [];
$dbLabel = (string)($dbConfig['database'] ?? '');
$dbHost = (string)($dbConfig['host'] ?? '');
$csrf = csrf_token();

page_start([
    'title'    => '系统工具',
    'heading'  => '系统工具',
    'eyebrow'  => 'ADMIN · SYSTEM',
    'subtitle' => '评分刷新、云存档同步与数据库缓存刷新队列。',
    'active'   => 'admin',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">MAINTENANCE</span>
        <h2>服务器维护工具</h2>
        <p>这些操作会直接影响游戏数据。评分刷新和云存档同步可能耗时较长，建议在维护时段执行。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number">DB</span>
        <span class="big-number-label">缓存刷新队列</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<?php render_admin_tabs('system'); ?>

<div class="stat-row stat-row-cards">
    <div class="stat-cell card">
        <span class="stat-label">数据库</span>
        <strong class="stat-number-sm mono"><?= e($dbLabel !== '' ? $dbLabel : '未配置') ?></strong>
        <span class="muted-cell"><?= e($dbHost !== '' ? 'MySQL · ' . $dbHost : 'MySQL') ?></span>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">缓存刷新</span>
        <strong class="stat-number-sm">数据库</strong>
        <span class="muted-cell">写入 config 表，由 Python 自动应用</span>
    </div>
    <div class="stat-cell card">
        <span class="stat-label">旧库导入</span>
        <strong class="stat-number-sm">CLI</strong>
        <span class="muted-cell">python tools/import_sqlite.py</span>
    </div>
</div>

<section class="card">
    <div class="card-head">
        <div><span class="eyebrow">DATABASE</span><h3>旧 SQLite 数据库导入</h3></div>
    </div>
    <p class="form-hint">
        服务启动时如果检测到 <code>database/arcaea_database.db</code> 等旧库，会自动导入一次。
        需要手动导入或合并时，请在服务器上运行：
    </p>
    <pre class="mono" style="white-space:pre-wrap">python tools/import_sqlite.py --main database/arcaea_database.db --log database/arcaea_log.db</pre>
</section>

<div class="grid grid-2">
    <section class="card">
        <div class="card-head"><div><span class="eyebrow">RATING</span><h3>刷新全部成绩评分</h3></div></div>
        <p class="form-hint">根据 chart 表的当前定数重新计算 best_score 的 rating / score_v2，以及 recent30 的 rating。适用于改定数后。</p>
        <form method="post" action="<?= e(url('admin/system.php')) ?>">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="refresh_ratings">
            <button class="btn btn-primary" type="submit"
                    onclick="return confirm('确认刷新全部成绩评分？数据量大时可能需要较长时间。')">刷新评分</button>
        </form>
    </section>

    <section class="card">
        <div class="card-head"><div><span class="eyebrow">SAVE</span><h3>同步全部云存档到成绩</h3></div></div>
        <p class="form-hint">把 user_save 中的云存档覆盖到 best_score，不比较分数。适用于存档上传后成绩表未同步的情况。</p>
        <form method="post" action="<?= e(url('admin/system.php')) ?>">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="action" value="sync_saves_all">
            <button class="btn btn-primary" type="submit"
                    onclick="return confirm('确认同步全部玩家的云存档？')">同步全部存档</button>
        </form>
    </section>
</div>

<section class="card">
    <div class="card-head">
        <div><span class="eyebrow">CACHE</span><h3>刷新游戏缓存</h3></div>
        <span class="pill is-ok">数据库队列</span>
    </div>
    <p class="form-hint">
        这些操作只会向共享 MySQL 的 <code>config</code> 表写入刷新标记，不会请求游戏 API。
        Python 服务在后续请求前读取标记，并执行原有的 song / content bundle / world map 刷新逻辑。
    </p>
    <div class="admin-tool-grid">
        <div class="admin-tool">
            <h4>刷新歌曲文件缓存</h4>
            <p class="muted-cell">重新扫描 songs 文件夹并重建文件 hash / songlist 缓存。</p>
            <form method="post" action="<?= e(url('admin/system.php')) ?>">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="refresh_songhash">
                <button class="btn btn-ghost btn-sm" type="submit">刷新 song cache</button>
            </form>
        </div>
        <div class="admin-tool">
            <h4>刷新 content bundle</h4>
            <p class="muted-cell">重新解析 bundle 文件夹中的内容包。</p>
            <form method="post" action="<?= e(url('admin/system.php')) ?>">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="refresh_bundle">
                <button class="btn btn-ghost btn-sm" type="submit">刷新 bundle cache</button>
            </form>
        </div>
        <div class="admin-tool">
            <h4>刷新 world map</h4>
            <p class="muted-cell">重新解析 map 文件夹中的世界模式地图。</p>
            <form method="post" action="<?= e(url('admin/system.php')) ?>">
                <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="action" value="refresh_worldmap">
                <button class="btn btn-ghost btn-sm" type="submit">刷新 map cache</button>
            </form>
        </div>
    </div>
</section>

<?php page_end(); ?>

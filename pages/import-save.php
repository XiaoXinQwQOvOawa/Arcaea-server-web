<?php
declare(strict_types=1);

/**
 * 导入官服数据
 *
 * st3 / un 文件只在浏览器本地解析，服务器只接收解析后的选中数据。
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

require_login();

$user = current_user();
if ($user === null) {
    redirect(url('login.php'));
}

$csrf = csrf_token();

page_start([
    'title'    => '导入数据',
    'heading'  => '导入数据',
    'eyebrow'  => 'ACCOUNT · IMPORT',
    'subtitle' => '从官服 st3 / un 文件导入成绩与解锁进度。',
    'active'   => 'import',
]);
?>

<section class="page-hero">
    <div class="page-hero-main">
        <span class="eyebrow">OFFICIAL DATA IMPORT</span>
        <h2>把官服的存档带到这里</h2>
        <p>文件在浏览器本地解析，原始 st3 / un 文件不会上传到服务器；只有你勾选的数据会提交到云存档。</p>
    </div>
    <div class="page-hero-side">
        <span class="big-number"><?= e((string)$user['name']) ?></span>
        <span class="big-number-label">当前导入目标</span>
    </div>
    <span class="page-hero-mark" aria-hidden="true">25</span>
</section>

<div class="alert alert-warn import-warning">
    <?= nav_icon('shield') ?>
    <span>
        温馨提示：访问 <code>/data/user/0/moe.low.arc/files/</code> 需要 <strong>root / adb / Shizuku</strong> 权限。
        请先把 <code>st3</code>（成绩存档，SQLite 数据库）和 <code>un</code>（解锁进度，plist 或 JSON）复制到电脑上再选择。
        本页面不会读取或上传你的原始文件，解析全部在浏览器本地完成。
    </span>
</div>

<div id="import-app"
     data-endpoint="<?= e(url('api/import_save.php')) ?>"
     data-csrf="<?= e($csrf) ?>"
     data-wasm-url="<?= e(asset_url('assets/vendor/sql-wasm.wasm')) ?>">

    <section class="card">
        <div class="card-head">
            <div>
                <span class="eyebrow">STEP 1 · FILES</span>
                <h3>选择官服文件</h3>
            </div>
            <span class="pill">本地解析</span>
        </div>

        <div class="import-file-grid">
            <label class="import-file">
                <span class="eyebrow">ST3</span>
                <strong>成绩存档</strong>
                <small>SQLite 数据库，包含 scores / cleartypes 表</small>
                <input type="file" id="st3-file" accept=".st3,.db,application/octet-stream">
                <span class="import-file-name" id="st3-file-name">未选择文件</span>
            </label>

            <label class="import-file">
                <span class="eyebrow">UN</span>
                <strong>解锁进度</strong>
                <small>plist 或 JSON，包含 unlocklist</small>
                <input type="file" id="un-file" accept=".plist,.json,application/octet-stream,text/plain">
                <span class="import-file-name" id="un-file-name">未选择文件</span>
            </label>
        </div>

        <div id="import-parse-status" class="import-status" role="status"></div>

        <div class="import-toolbar">
            <label class="import-select-all">
                <input type="checkbox" id="import-select-all">
                <span>全选所有数据</span>
            </label>
            <button type="button" id="import-preview" class="btn btn-primary" disabled>
                下一步：检查冲突
            </button>
        </div>
    </section>

    <section class="card" id="import-data-card" hidden>
        <div class="card-head">
            <div>
                <span class="eyebrow">STEP 2 · SELECT</span>
                <h3>选择要导入的数据</h3>
            </div>
            <span class="pill" id="import-total-count">0 条</span>
        </div>
        <p class="form-hint">
            同一谱面只保留最高分 / 最高 Clear；未勾选的项目不会提交。导入后需要进入游戏同步云存档才会生效。
        </p>
        <div id="import-sections"></div>
    </section>

    <section class="card" id="import-conflict-card" hidden>
        <div class="card-head">
            <div>
                <span class="eyebrow">STEP 3 · CONFLICT</span>
                <h3>进度冲突</h3>
            </div>
            <span class="pill is-warn" id="import-conflict-count">0 项</span>
        </div>
        <p class="form-hint">
            下面这些数据在你的云存档中已经存在。请选择「覆盖」或「放弃」；也可以一键全部覆盖 / 全部放弃。
        </p>
        <div class="import-conflict-actions">
            <button type="button" class="btn btn-ghost btn-sm" id="conflict-all-overwrite">全部覆盖</button>
            <button type="button" class="btn btn-quiet btn-sm" id="conflict-all-skip">全部放弃</button>
        </div>
        <div id="import-conflicts" class="import-conflicts"></div>
        <div class="form-actions">
            <button type="button" class="btn btn-primary" id="import-confirm">确认导入</button>
            <button type="button" class="btn btn-ghost" id="import-back">返回修改选择</button>
        </div>
    </section>

    <section class="card" id="import-result-card" hidden>
        <div class="card-head">
            <div>
                <span class="eyebrow">RESULT</span>
                <h3>导入结果</h3>
            </div>
        </div>
        <div id="import-result" class="import-result"></div>
    </section>
</div>

<section class="card card-muted">
    <div class="card-head">
        <div>
            <span class="eyebrow">NOTICE</span>
            <h3>说明</h3>
        </div>
    </div>
    <ul class="note-list">
        <li><span class="note-dot"></span>st3 是官服的本地成绩数据库，包含 scores 与 cleartypes 两张表。</li>
        <li><span class="note-dot"></span>un 是官服的解锁进度文件；本页同时支持 plist 和 JSON。</li>
        <li><span class="note-dot"></span>成绩会校验分数与物量是否匹配；格式异常的成绩会被拒绝，避免写入损坏存档。</li>
        <li><span class="note-dot"></span>数据写入 `user_save` 后会自动执行「云存档同步到成绩」，更新 `best_score`、成绩评分、PTT 与世界排名分。</li>
        <li><span class="note-dot"></span>导入写回时会微调 `installid_data` 中的一位数字，避免与官服原安装标识完全相同。</li>
        <li><span class="note-dot"></span>进入游戏同步云存档后，客户端才会读取新的成绩与解锁进度。</li>
    </ul>
</section>

<?php page_end(['assets/vendor/sql-wasm.js', 'assets/import-save.js']); ?>

<?php
declare(strict_types=1);

/**
 * 全站布局
 *
 * - page_start() / page_end()：登录后的控制台页面
 * - auth_page_start() / auth_page_end()：登录、注册页
 * - 附带导航图标、分页、空状态等展示辅助
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ranking.php';
require_once __DIR__ . '/notification.php';
require_once __DIR__ . '/recaptcha.php';

/* ============================ 图标 ============================ */

function nav_icon(string $name): string
{
    $icons = [
        'home' => '<path d="M4 11.2 12 4l8 7.2"/><path d="M6.5 9.8V20h11V9.8"/><path d="M9.8 20v-5.4h4.4V20"/>',
        'user' => '<circle cx="12" cy="8" r="3.4"/><path d="M5.5 20c.6-3.6 3.1-5.6 6.5-5.6s5.9 2 6.5 5.6"/>',
        'wave' => '<path d="M3.5 14.5h3.2l2.1-6 3.1 10 2.4-7.4 1.6 3.4h4.6"/>',
        'gem'  => '<path d="m12 3.8 6.4 4.1L20 14.6 12 20l-8-5.4 1.6-6.7L12 3.8Z"/><path d="m4.4 8.5 7.6 3.1 7.6-3.1"/><path d="M12 11.6V20"/>',
        'trophy' => '<path d="M8 4.5h8v4.2a4 4 0 0 1-8 0V4.5Z"/><path d="M8 5.6H4.8v1.6A3.1 3.1 0 0 0 8 10.3"/><path d="M16 5.6h3.2v1.6a3.1 3.1 0 0 1-3.2 3.1"/><path d="M12 12.8V17"/><path d="M8.5 20h7"/><path d="M10 17h4l.8 3h-5.6l.8-3Z"/>',
        'frame' => '<rect x="4.5" y="4.5" width="15" height="15" rx="4"/><rect x="8" y="8" width="8" height="8" rx="2"/><path d="M4.5 9.5h2M17.5 14.5h2M9.5 4.5v2M14.5 17.5v2"/>',
        'shield' => '<path d="M12 3.6 19 6v5.2c0 4.4-3 7.2-7 9.2-4-2-7-4.8-7-9.2V6l7-2.4Z"/><path d="m8.8 12.1 2.2 2.2 4.3-4.4"/>',
        'logout' => '<path d="M14.5 8.2V5.6H5.8v12.8h8.7v-2.6"/><path d="M10.8 12h8.6"/><path d="m16.6 8.7 3.4 3.3-3.4 3.3"/>',
        'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'search' => '<circle cx="10.8" cy="10.8" r="5.6"/><path d="m15.2 15.2 4.2 4.2"/>',
        'copy' => '<rect x="8.5" y="8.5" width="10" height="10" rx="2"/><path d="M15.5 8.5v-2a2 2 0 0 0-2-2h-6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/>',
        'arrow' => '<path d="M5 12h14"/><path d="m14 7 5 5-5 5"/>',
        'spark' => '<path d="m12 3 1.7 5.3L19 10l-5.3 1.7L12 17l-1.7-5.3L5 10l5.3-1.7L12 3Z"/><path d="m18.5 15.5.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8.8-2.2Z"/>',
        'chart' => '<path d="M4 19.5V13M9.3 19.5V7.5M14.7 19.5v-9M20 19.5V4.5"/>',
        'users' => '<circle cx="9" cy="8.2" r="3"/><path d="M3.8 19c.5-3.2 2.6-5 5.2-5s4.7 1.8 5.2 5"/><path d="M15.2 5.7a2.8 2.8 0 0 1 0 5.4"/><path d="M16.6 14.2c2 .4 3.3 2.1 3.6 4.8"/>',
        'ticket' => '<path d="M4 7.5h16v3a2 2 0 0 0 0 4v3H4v-3a2 2 0 0 0 0-4v-3Z"/><path d="M9 7.5v10" stroke-dasharray="2 2.4"/>',
        'clock' => '<circle cx="12" cy="12" r="8.2"/><path d="M12 7.5V12l3 1.8"/>',
        'bell' => '<path d="M6.5 9.8a5.5 5.5 0 0 1 11 0c0 4.2 1.4 5.6 2.2 6.4H4.3c.8-.8 2.2-2.2 2.2-6.4Z"/><path d="M9.8 19a2.4 2.4 0 0 0 4.4 0"/>',
        'megaphone' => '<path d="M4.5 10.2v3.6l11 5V5.2l-11 5Z"/><path d="M4.5 10.2H3.2v3.6h1.3"/><path d="M15.5 9.2h2.3a2.8 2.8 0 0 1 0 5.6h-2.3"/><path d="M7 14.2v4.6h2.6v-3.4"/>',
        'key' => '<circle cx="8.4" cy="15.6" r="3.4"/><path d="m10.9 13.1 7.6-7.6"/><path d="m15.6 8.4 2.2 2.2"/><path d="m17.4 6.6 2 2"/>',
        'lock' => '<rect x="5.5" y="10.5" width="13" height="9.5" rx="2"/><path d="M8.5 10.5V7.8a3.5 3.5 0 0 1 7 0v2.7"/><path d="M12 14.5v2.5"/>',
        'upload' => '<path d="M12 16V4"/><path d="m7.5 8.5 4.5-4.5 4.5 4.5"/><path d="M5 14.5V19h14v-4.5"/>',
        'trash' => '<path d="M4.5 7h15"/><path d="M9.5 7V5.4c0-.8.6-1.4 1.4-1.4h2.2c.8 0 1.4.6 1.4 1.4V7"/><path d="M6.5 7l.7 12.1c.1 1 .9 1.9 2 1.9h5.6c1.1 0 1.9-.9 2-1.9L17.5 7"/><path d="M10 11v6M14 11v6"/>',
    ];

    $path = $icons[$name] ?? $icons['spark'];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/* ============================ 导航 ============================ */

function layout_nav_groups(): array
{
    return [
        [
            'label' => 'OVERVIEW',
            'items' => [
                ['key' => 'home', 'label' => '控制台', 'href' => 'index.php', 'icon' => 'home'],
            ],
        ],
        [
            'label' => 'ACCOUNT',
            'items' => [
                ['key' => 'profile', 'label' => '我的账号', 'href' => 'pages/profile.php', 'icon' => 'user'],
                ['key' => 'history', 'label' => 'PTT 记录', 'href' => 'pages/ptt-history.php', 'icon' => 'wave'],
                ['key' => 'settings', 'label' => '用户设置', 'href' => 'pages/settings.php', 'icon' => 'gem'],
                ['key' => 'import', 'label' => '导入数据', 'href' => 'pages/import-save.php', 'icon' => 'upload'],
                ['key' => 'delete', 'label' => '删除成绩', 'href' => 'pages/delete-score.php', 'icon' => 'trash'],
            ],
        ],
        [
            'label' => 'RANKING',
            'items' => [
                ['key' => 'ranking', 'label' => 'PTT 排行榜', 'href' => 'pages/ranking.php', 'icon' => 'trophy'],
                ['key' => 'frame', 'label' => '#框排行榜', 'href' => 'pages/frame.php', 'icon' => 'frame'],
            ],
        ],
    ];
}

/* ============================ 控制台页 ============================ */

/**
 * 打开控制台页面。
 *
 * 支持参数：title、heading、eyebrow、subtitle、active、body_class
 */
function page_start(array $options = []): void
{
    $config = app_config();
    $siteName = (string)($config['site_name'] ?? 'Arcaea Server');
    $siteSubtitle = (string)($config['site_subtitle'] ?? 'NIGHTCORD CONSOLE');

    $title = (string)($options['title'] ?? $siteName);
    $heading = (string)($options['heading'] ?? $title);
    $eyebrow = (string)($options['eyebrow'] ?? 'NIGHTCORD CONSOLE');
    $subtitle = (string)($options['subtitle'] ?? '');
    $active = (string)($options['active'] ?? '');
    $bodyClass = (string)($options['body_class'] ?? 'app-body');

    $user = current_user();
    $isAdmin = $user !== null && is_current_admin();
    $userPtt = $user !== null ? (float)$user['rating_ptt'] : 0.0;

    $notifications = [];
    $unreadCount = 0;
    if ($user !== null) {
        $notifications = notification_list_for_user((int)$user['user_id'], 10);
        $unreadCount = notification_unread_count((int)$user['user_id']);
    }

    echo '<!DOCTYPE html>';
    echo '<html lang="zh-CN">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<meta name="color-scheme" content="dark">';
    echo '<title>' . e($title) . ' · ' . e($siteName) . '</title>';
    echo '<link rel="stylesheet" href="' . e(asset_url('assets/style.css')) . '">';
    echo '<link rel="icon" href="' . e(asset_url('assets/favicon.ico')) . '">';
    echo '</head>';
    echo '<body class="' . e($bodyClass) . '">';

    echo '<div class="app-shell">';

    /* ---------- 侧栏 ---------- */
    echo '<aside class="sidebar" id="sidebar">';
    echo '<a class="brand" href="' . e(url('index.php')) . '">';
    echo '<span class="brand-mark">25<span class="brand-colon">:</span>00</span>';
    echo '<span class="brand-text"><strong>' . e($siteName) . '</strong><small>' . e($siteSubtitle) . '</small></span>';
    echo '</a>';

    echo '<nav class="side-nav" aria-label="主导航">';
    foreach (layout_nav_groups() as $group) {
        echo '<div class="nav-group">';
        echo '<div class="nav-group-label">' . e($group['label']) . '</div>';
        foreach ($group['items'] as $item) {
            $isActive = $active === $item['key'];
            echo '<a class="nav-link' . ($isActive ? ' is-active' : '') . '" href="'
                . e(url($item['href'])) . '">';
            echo nav_icon($item['icon']);
            echo '<span>' . e($item['label']) . '</span>';
            echo '<span class="nav-glow" aria-hidden="true"></span>';
            echo '</a>';
        }
        echo '</div>';
    }

    if ($isAdmin) {
        echo '<div class="nav-group">';
        echo '<div class="nav-group-label">ADMIN</div>';
        echo '<a class="nav-link' . ($active === 'admin' ? ' is-active' : '') . '" href="'
            . e(url('admin/index.php')) . '">';
        echo nav_icon('shield');
        echo '<span>管理后台</span>';
        if ($active !== 'admin') {
            echo '<span class="nav-dot" aria-hidden="true"></span>';
        }
        echo '<span class="nav-glow" aria-hidden="true"></span>';
        echo '</a>';
        echo '</div>';
    }
    echo '</nav>';

    echo '<div class="side-foot">';
    if ($user !== null) {
        echo '<div class="side-user">';
        render_avatar((string)$user['name'], user_qq((int)$user['user_id']), 'avatar avatar-sm');
        echo '<span class="side-user-main">';
        echo '<span class="side-user-name">' . e((string)$user['name']) . '</span>';
        echo '<span class="side-user-meta">PTT ' . e(ptt_format($userPtt)) . '</span>';
        echo '</span>';
        if ($isAdmin) {
            echo '<span class="mini-badge">ADMIN</span>';
        }
        echo '</div>';
    }
    echo '<a class="side-logout" href="' . e(url('actions/logout.php')) . '">'
        . nav_icon('logout') . '<span>退出登录</span></a>';
    echo '<div class="side-signature">25:00 · NIGHT CORD</div>';
    echo '</div>';

    echo '</aside>';
    echo '<div class="sidebar-scrim" id="sidebar-scrim" hidden></div>';

    /* ---------- 主区域 ---------- */
    echo '<div class="app-main">';
    echo '<header class="topbar">';
    echo '<button type="button" class="icon-btn nav-toggle" id="nav-toggle" aria-label="打开导航" aria-controls="sidebar" aria-expanded="false">'
        . nav_icon('menu') . '</button>';
    echo '<div class="topbar-title">';
    echo '<span class="eyebrow">' . e($eyebrow) . '</span>';
    echo '<h1>' . e($heading) . '</h1>';
    if ($subtitle !== '') {
        echo '<p>' . e($subtitle) . '</p>';
    }
    echo '</div>';
    echo '<div class="topbar-side">';
    if ($user !== null) {
        echo '<div class="notify" id="notify">';
        echo '<button type="button" class="icon-btn notify-toggle" id="notify-toggle"'
            . ' aria-label="通知" aria-controls="notify-panel" aria-expanded="false" title="通知">';
        echo nav_icon('bell');
        if ($unreadCount > 0) {
            echo '<span class="notify-badge">' . ($unreadCount > 99 ? '99+' : $unreadCount) . '</span>';
        }
        echo '</button>';
        echo '<div class="notify-panel" id="notify-panel" hidden>';
        echo '<div class="notify-head">';
        echo '<strong>通知</strong>';
        if ($unreadCount > 0) {
            echo '<button type="button" class="notify-read-all" id="notify-read-all"'
                . ' data-endpoint="' . e(url('api/notifications_read.php')) . '"'
                . ' data-csrf="' . e(csrf_token()) . '">全部已读</button>';
        }
        echo '</div>';
        echo '<div class="notify-list">';
        if ($notifications === []) {
            echo '<div class="notify-empty">暂无通知</div>';
        } else {
            foreach ($notifications as $notification) {
                $isUnread = empty($notification['is_read']);
                echo '<article class="notify-item' . ($isUnread ? ' is-unread' : '') . '">';
                echo '<div class="notify-item-head">';
                echo '<strong>' . e((string)$notification['title']) . '</strong>';
                echo '<span>' . e(format_ms((string)$notification['created_at'])) . '</span>';
                echo '</div>';
                echo '<p>' . nl2br(e((string)$notification['body'])) . '</p>';
                echo '</article>';
            }
        }
        echo '</div>';
        echo '</div>';
        echo '</div>';
    }
    echo '<div class="night-clock" title="Nightcord 时间">';
    echo '<span class="clock-dot" aria-hidden="true"></span>';
    echo '<span class="clock-time" id="night-clock">' . e(date('H:i')) . '</span>';
    echo '</div>';
    echo '<a class="icon-btn topbar-logout" href="' . e(url('actions/logout.php')) . '" title="退出登录" aria-label="退出登录">'
        . nav_icon('logout') . '</a>';
    echo '</div>';
    echo '</header>';

    echo '<main class="content">';
    echo '<div class="page-stack">';
    render_flashes();
}

function page_end(array $scripts = []): void
{
    echo '</div>';
    echo '</main>';
    echo '<footer class="app-footer">';
    echo '<span>' . e((string)(app_config()['site_name'] ?? 'Arcaea Server')) . ' · NIGHTCORD CONSOLE</span>';
    echo '<span class="footer-mark">25:00</span>';
    echo '</footer>';
    echo '</div>';
    echo '</div>';

    echo '<script src="' . e(asset_url('assets/main.js')) . '"></script>';
    foreach ($scripts as $script) {
        echo '<script src="' . e(asset_url((string)$script)) . '"></script>';
    }
    echo '</body></html>';
}

/* ============================ 登录 / 注册页 ============================ */

function auth_page_start(array $options = []): void
{
    $config = app_config();
    $siteName = (string)($config['site_name'] ?? 'Arcaea Server');

    $title = (string)($options['title'] ?? '登录');
    $heading = (string)($options['heading'] ?? $title);
    $subtitle = (string)($options['subtitle'] ?? '');
    $kicker = (string)($options['kicker'] ?? 'NIGHTCORD CONSOLE');

    echo '<!DOCTYPE html>';
    echo '<html lang="zh-CN">';
    echo '<head>';
    echo '<meta charset="UTF-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<meta name="color-scheme" content="dark">';
    echo '<title>' . e($title) . ' · ' . e($siteName) . '</title>';
    echo '<link rel="stylesheet" href="' . e(asset_url('assets/style.css')) . '">';
    echo '<link rel="icon" href="' . e(asset_url('assets/favicon.ico')) . '">';
    echo '</head>';
    echo '<body class="auth-body">';
    echo '<div class="auth-shell">';

    echo '<section class="auth-visual">';
    echo '<div class="auth-grid" aria-hidden="true"></div>';
    echo '<div class="auth-orb auth-orb-a" aria-hidden="true"></div>';
    echo '<div class="auth-orb auth-orb-b" aria-hidden="true"></div>';
    echo '<div class="auth-visual-content">';
    echo '<span class="auth-kicker">' . e($kicker) . '</span>';
    echo '<h1>在深夜的服务器里，<br>继续写下你的旋律。</h1>';
    echo '<p>记录每一次 PTT 突破，查看属于你的 #框名次。<br>这里是由 Nightcord 守护的 Arcaea 用户中心。</p>';
    echo '<div class="auth-clock" aria-hidden="true">25<span>:</span>00</div>';
    echo '<div class="auth-tags"><span>POTENTIAL</span><span>#框 RANK</span><span>ARCAEA</span></div>';
    echo '</div>';
    echo '<span class="auth-vertical" aria-hidden="true">夜のコード</span>';
    echo '<div class="auth-corner auth-corner-tl" aria-hidden="true"></div>';
    echo '<div class="auth-corner auth-corner-br" aria-hidden="true"></div>';
    echo '</section>';

    echo '<section class="auth-panel">';
    echo '<div class="auth-card">';
    echo '<a class="auth-brand" href="' . e(url('index.php')) . '">';
    echo '<span class="brand-mark brand-mark-sm">25<span class="brand-colon">:</span>00</span>';
    echo '<span class="auth-brand-text">' . e($siteName) . '</span>';
    echo '</a>';
    echo '<h2 class="auth-title">' . e($heading) . '</h2>';
    if ($subtitle !== '') {
        echo '<p class="auth-sub">' . e($subtitle) . '</p>';
    }
    render_flashes();
}

function auth_page_end(array $scripts = []): void
{
    echo '</div>';
    echo '</section>';
    echo '</div>';

    echo '<script src="' . e(asset_url('assets/main.js')) . '"></script>';
    foreach ($scripts as $script) {
        echo '<script src="' . e(asset_url((string)$script)) . '"></script>';
    }
    render_recaptcha_script();
    echo '</body></html>';
}

/* ============================ 展示辅助 ============================ */

function render_empty_state(string $title, string $text = '', string $icon = 'spark'): void
{
    echo '<div class="empty-state">';
    echo '<span class="empty-icon">' . nav_icon($icon) . '</span>';
    echo '<strong>' . e($title) . '</strong>';
    if ($text !== '') {
        echo '<p>' . e($text) . '</p>';
    }
    echo '</div>';
}

/**
 * 渲染分页。
 *
 * @param callable(int): string $urlFor 传入页码，返回链接
 */
function render_pagination(int $page, int $totalPages, callable $urlFor): void
{
    if ($totalPages <= 1) {
        return;
    }

    $page = max(1, min($page, $totalPages));
    $numbers = [1, $totalPages];
    for ($i = $page - 1; $i <= $page + 1; $i++) {
        if ($i >= 1 && $i <= $totalPages) {
            $numbers[] = $i;
        }
    }
    $numbers = array_values(array_unique($numbers));
    sort($numbers);

    echo '<nav class="pagination" aria-label="分页">';

    if ($page > 1) {
        echo '<a class="page-btn page-arrow" href="' . e($urlFor($page - 1)) . '" aria-label="上一页">'
            . nav_icon('arrow') . '</a>';
    } else {
        echo '<span class="page-btn page-arrow is-disabled">' . nav_icon('arrow') . '</span>';
    }

    $last = 0;
    foreach ($numbers as $number) {
        if ($last > 0 && $number > $last + 1) {
            echo '<span class="page-gap">…</span>';
        }
        if ($number === $page) {
            echo '<span class="page-btn is-active" aria-current="page">' . $number . '</span>';
        } else {
            echo '<a class="page-btn" href="' . e($urlFor($number)) . '">' . $number . '</a>';
        }
        $last = $number;
    }

    if ($page < $totalPages) {
        echo '<a class="page-btn page-arrow is-next" href="' . e($urlFor($page + 1)) . '" aria-label="下一页">'
            . nav_icon('arrow') . '</a>';
    } else {
        echo '<span class="page-btn page-arrow is-next is-disabled">' . nav_icon('arrow') . '</span>';
    }

    echo '</nav>';
}

/** 后台页签 */
function render_admin_tabs(string $active): void
{
    $tabs = [
        ['key' => 'overview', 'label' => '总览', 'href' => 'admin/index.php'],
        ['key' => 'invites', 'label' => '邀请码', 'href' => 'admin/invites.php'],
        ['key' => 'users', 'label' => '用户管理', 'href' => 'admin/users.php'],
        ['key' => 'appeals', 'label' => '封禁申诉', 'href' => 'admin/appeals.php'],
        ['key' => 'notifications', 'label' => '通知', 'href' => 'admin/notifications.php'],
        ['key' => 'players', 'label' => '玩家工具', 'href' => 'admin/players.php'],
        ['key' => 'content', 'label' => '内容管理', 'href' => 'admin/content.php'],
        ['key' => 'system', 'label' => '系统工具', 'href' => 'admin/system.php'],
    ];

    echo '<div class="subnav">';
    foreach ($tabs as $tab) {
        echo '<a class="subnav-link' . ($active === $tab['key'] ? ' is-active' : '') . '" href="'
            . e(url($tab['href'])) . '">' . e($tab['label']) . '</a>';
    }
    echo '</div>';
}

/** 页头大标题（控制台内容区使用） */
function render_page_hero(string $eyebrow, string $title, string $text = '', array $actions = []): void
{
    echo '<section class="page-hero">';
    echo '<div class="page-hero-main">';
    echo '<span class="eyebrow">' . e($eyebrow) . '</span>';
    echo '<h2>' . e($title) . '</h2>';
    if ($text !== '') {
        echo '<p>' . e($text) . '</p>';
    }
    echo '</div>';
    if ($actions !== []) {
        echo '<div class="page-hero-actions">';
        foreach ($actions as $action) {
            echo '<a class="btn ' . e($action['class'] ?? 'btn-ghost') . '" href="'
                . e($action['href']) . '">' . e($action['label']) . '</a>';
        }
        echo '</div>';
    }
    echo '<span class="page-hero-mark" aria-hidden="true">25</span>';
    echo '</section>';
}

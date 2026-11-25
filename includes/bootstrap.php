<?php
declare(strict_types=1);

/**
 * 应用引导
 *
 * 所有对外页面、API、动作脚本都从这里进入：
 * - 加载 public/config.php
 * - 启动会话与 CSRF
 * - 提供全站通用的转义 / 跳转 / 路径 / 提示消息工具
 */

define('ARCAEA_APP', true);

/* ============================ 配置 ============================ */

function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require dirname(__DIR__) . '/config.php';
    }
    return $config;
}

$config = app_config();

if (!empty($config['timezone']) && is_string($config['timezone'])) {
    date_default_timezone_set($config['timezone']);
}

require_once __DIR__ . '/db.php';

/* ============================ 会话 ============================ */

/** 使用本地文件保存会话（独立目录，避免被同机其它 PHP 程序的 GC 清掉） */
function app_session_use_files(array $config): void
{
    $tmp = rtrim(sys_get_temp_dir(), '/\\');
    $candidates = [];
    $configured = trim((string)($config['session_save_path'] ?? ''));
    if ($configured !== '') {
        $candidates[] = $configured;
    }
    $candidates[] = $tmp . DIRECTORY_SEPARATOR . 'arcaea_web_sessions';
    $candidates[] = $tmp;

    $savePath = null;
    foreach ($candidates as $path) {
        if (!is_dir($path)) {
            @mkdir($path, 0770, true);
        }
        if (is_dir($path) && is_writable($path)) {
            $savePath = $path;
            break;
        }
    }

    @ini_set('session.save_handler', 'files');
    if ($savePath !== null) {
        @ini_set('session.save_path', $savePath);
    }
}

/** 尝试启用 Redis 会话存储；Redis 不可用时返回 false 由调用方回退到文件 */
function app_session_enable_redis(array $config): bool
{
    if (!class_exists('Redis')) {
        return false;
    }

    $redis    = is_array($config['session_redis'] ?? null) ? $config['session_redis'] : [];
    $host     = (string)($redis['host'] ?? '127.0.0.1');
    $port     = (int)($redis['port'] ?? 6379);
    $auth     = (string)($redis['auth'] ?? '');
    $database = (int)($redis['database'] ?? 0);
    $prefix   = (string)($redis['prefix'] ?? 'arcaea_web:');
    $timeout  = (float)($redis['timeout'] ?? 1.0);

    try {
        $client = new Redis();
        if (!@$client->connect($host, $port, $timeout)) {
            return false;
        }
        if ($auth !== '') {
            @$client->auth($auth);
        }
        if ($database > 0) {
            @$client->select($database);
        }
        if (@$client->ping() === false) {
            return false;
        }
        $client->close();
    } catch (\Throwable) {
        return false;
    }

    $query = 'database=' . $database . '&timeout=' . $timeout;
    if ($auth !== '') {
        $query = 'auth=' . rawurlencode($auth) . '&' . $query;
    }
    if ($prefix !== '') {
        $query .= '&prefix=' . rawurlencode($prefix);
    }

    if (@ini_set('session.save_handler', 'redis') === false) {
        return false;
    }
    @ini_set('session.save_path', 'tcp://' . $host . ':' . $port . '?' . $query);
    return true;
}

function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $config = app_config();

    // 持久化登录：默认 30 天，避免关闭浏览器或 PHP 回收会话后频繁重新登录
    $lifetime = max(3600, (int)($config['session_lifetime'] ?? 60 * 60 * 24 * 30));

    @ini_set('session.gc_maxlifetime', (string)$lifetime);
    @ini_set('session.cookie_lifetime', (string)$lifetime);
    @ini_set('session.use_strict_mode', '1');

    // 会话存储：必须显式指定 save_handler。
    // 宝塔等面板常把 php.ini 的 session.save_handler 改成 redis，
    // 若服务器没有可用的 Redis，仅设置 save_path 会让 session_start 失败。
    $handler = strtolower(trim((string)($config['session_save_handler'] ?? 'files')));
    if ($handler !== 'redis' || !app_session_enable_redis($config)) {
        app_session_use_files($config);
    }

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

    $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if ($forwardedProto === 'https') {
        $secure = true;
    }

    session_name((string)($config['session_name'] ?? 'arcaea_web'));
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!@session_start() && session_status() !== PHP_SESSION_ACTIVE) {
        // 当前存储方式不可用（例如面板配置的 Redis 连不上）时回退到本地文件
        app_session_use_files($config);
        @session_start();
    }
}

/* ============================ 通用工具 ============================ */

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** 页面跳转（必须在任何输出之前调用） */
function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/**
 * 当前脚本相对 public/ 根目录的层级前缀。
 * 根目录页面返回 ''，pages/、admin/、api/、actions/ 下的页面返回 '../'。
 */
function app_base(): string
{
    static $base = null;
    if ($base !== null) {
        return $base;
    }

    $root = realpath(dirname(__DIR__));
    $script = isset($_SERVER['SCRIPT_FILENAME']) ? realpath($_SERVER['SCRIPT_FILENAME']) : false;

    if ($root === false || $script === false) {
        return $base = '';
    }

    $root = str_replace('\\', '/', $root);
    $dir = str_replace('\\', '/', dirname($script));

    if ($dir === $root) {
        return $base = '';
    }

    if (str_starts_with($dir . '/', rtrim($root, '/') . '/')) {
        $relative = trim(substr($dir, strlen($root)), '/');
        if ($relative === '') {
            return $base = '';
        }
        return $base = str_repeat('../', count(explode('/', $relative)));
    }

    return $base = '';
}

/** 生成站内链接（自动补当前页面到 public/ 根目录的相对前缀） */
function url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $base = app_base();

    if ($path === '') {
        return $base === '' ? './' : $base;
    }

    return $base . $path;
}

/**
 * 生成绝对链接（用于邮件里的密码重置地址）。
 * 优先使用 config.php 的 site_url；未配置时按当前请求的协议 / 主机 / 目录推断。
 */
function app_absolute_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $config = app_config();
    $base = trim((string)($config['site_url'] ?? ''));

    if ($base !== '') {
        return rtrim($base, '/') . ($path !== '' ? '/' . $path : '/');
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;

    $forwardedProto = strtolower(trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    if ($forwardedProto === 'https') {
        $https = true;
    }

    $host = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
    $host = (string)preg_replace('/[^A-Za-z0-9\.\-:\[\]]/', '', $host);
    if ($host === '') {
        $host = 'localhost';
    }

    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = rtrim(dirname($script), '/');
    if ($dir === '.' || $dir === '\\') {
        $dir = '';
    }

    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/' . $path;
}

/**
 * 生成带版本号的静态资源链接。
 *
 * 以文件修改时间作为版本号，部署新文件后 URL 会自动变化，
 * 避免浏览器或 Cloudflare 继续使用旧缓存。
 */
function asset_url(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__) . '/' . $path;
    $version = is_file($file) ? (string)filemtime($file) : (string)(app_config()['asset_version'] ?? '1');

    return url($path) . '?v=' . rawurlencode($version);
}

/* ---------- 一次性提示消息 ---------- */

function flash_set(string $type, string $message): void
{
    app_session_start();
    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $message];
}

/** 取出并清空所有提示消息 */
function flash_get(): array
{
    app_session_start();
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flash;
}

/** 渲染提示消息（layout 中调用） */
function render_flashes(): void
{
    foreach (flash_get() as $item) {
        $type = ($item['type'] ?? '') === 'success' ? 'success' : 'error';
        echo '<div class="alert alert-' . $type . '">' . e($item['msg'] ?? '') . '</div>';
    }
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    app_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): bool
{
    app_session_start();
    $sent = (string)($_POST['csrf'] ?? '');
    return isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $sent);
}

/* ---------- 格式化 ---------- */

/** 把秒数格式化为“x天x小时x分” */
function format_duration(int $seconds): string
{
    $seconds = max(0, $seconds);
    $days = intdiv($seconds, 86400);
    $hours = intdiv($seconds % 86400, 3600);
    $minutes = intdiv($seconds % 3600, 60);

    $parts = [];
    if ($days > 0) {
        $parts[] = $days . ' 天';
    }
    if ($hours > 0) {
        $parts[] = $hours . ' 小时';
    }
    if ($minutes > 0 || $parts === []) {
        $parts[] = max(1, $minutes) . ' 分';
    }
    return implode(' ', $parts);
}

/** 取字符串第一个字符（UTF-8 安全，不依赖 mbstring） */
function first_char(string $s): string
{
    if ($s === '') {
        return '?';
    }
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, 1, 'UTF-8');
    }
    if (preg_match('/./us', $s, $m)) {
        return $m[0];
    }
    return $s[0];
}

/** 毫秒时间戳 → 本地日期时间 */
function format_ms(?string $timestamp, string $fallback = '—'): string
{
    if ($timestamp === null || $timestamp === '' || !is_numeric($timestamp)) {
        return $fallback;
    }
    return date('Y-m-d H:i', (int)intdiv((int)$timestamp, 1000));
}

/** 毫秒时间戳 → 本地日期 */
function format_ms_date(?string $timestamp, string $fallback = '—'): string
{
    if ($timestamp === null || $timestamp === '' || !is_numeric($timestamp)) {
        return $fallback;
    }
    return date('Y-m-d', (int)intdiv((int)$timestamp, 1000));
}

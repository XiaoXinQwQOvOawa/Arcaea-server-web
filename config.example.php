<?php
// ============================================================
//  Arcaea Server · 配置模板（示例）
//  复制本文件为 config.php 后，填入真实的数据库 / 邮件 / reCAPTCHA 密钥。
//  config.php 已被 .gitignore 屏蔽，切勿把真实密钥提交到仓库。
// ------------------------------------------------------------
declare(strict_types=1);

/**
 * Arcaea Server · Nightcord 控制台配置
 *
 * 本文件位于 public/ 根目录，由 includes/bootstrap.php 加载。
 * 直接访问本文件不会输出任何内容；请勿把填写了真实密钥的版本提交到公开仓库。
 */

if (!defined('ARCAEA_APP')) {
    http_response_code(404);
    exit;
}

return [

    /* ============================ 站点 ============================ */

    'site_name'    => 'Arcaea Server',
    'site_subtitle' => 'NIGHTCORD CONSOLE',
    'timezone'     => 'Asia/Shanghai',

    /*
     * 站点对外地址（可选），例如 https://arc.example.com。
     * 密码重置邮件里的链接优先使用它；留空时按当前请求的协议 / 主机自动推断。
     */
    'site_url' => '',

    /*
     * 成绩 rating 计算中的 CLEAR_BONUS，需与 Python config.py 的 CLEAR_BONUS 一致。
     */
    'score_clear_bonus' => 0.2,

    /*
     * PTT 计算权重，需与 Python core/config_manager.py 的
     * BEST10_WEIGHT / BEST50_WEIGHT 保持一致。
     * 当前 Python 默认值：best10 = 1/60，best50 = 1/60。
     */
    'ptt_best10_weight' => 1 / 60,
    'ptt_best50_weight' => 1 / 60,

    /*
     * 登录会话：默认保持 30 天，避免关闭浏览器或 PHP 回收会话后频繁重新登录。
     * session_lifetime 单位为秒；session_save_path 留空时使用系统临时目录下的
     * arcaea_web_sessions，避免和其它 PHP 程序共享 GC。
     */
    'session_name'      => 'arcaea_web',
    'session_lifetime'  => 60 * 60 * 24 * 30,
    'session_save_path' => '',

    /*
     * 会话存储方式：files（本地文件，推荐）或 redis。
     * 宝塔等面板常把 php.ini 的 session.save_handler 设为 redis，
     * 服务器没有可用 Redis 时会报 "Redis connection not available"，
     * 因此这里显式声明，Redis 不可用时会自动回退到本地文件。
     */
    'session_save_handler' => 'files',

    /* session_save_handler 为 redis 时使用；prefix 用于隔离本站会话键 */
    'session_redis' => [
        'host'     => '127.0.0.1',
        'port'     => 6379,
        'auth'     => '',
        'database' => 0,
        'prefix'   => 'arcaea_web:',
        'timeout'  => 1.0,
    ],

    /* ============================ 数据库 ============================ */

    /*
     * MySQL 8.0 连接（与 Python 服务端共用同一个数据库）。
     * 数据库、表结构以及旧版 SQLite 数据迁移都由 Python 服务端启动时自动完成，
     * 这里只需要填写连接信息。
     */
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'arcaea',
        'user'     => 'arcaea',
        'password' => '',
        'charset'  => 'utf8mb4',
        // Unix socket 路径（可选，Windows 留空）
        'socket'   => '',
    ],

    /* ============================ 邮件 ============================ */

    /*
     * Resend.com 配置（https://resend.com）
     * 注册页面的邮箱验证码通过 Resend 发送。
     */
    'resend' => [
        'enabled' => true,
        'api_key' => '',
        'from'    => 'admin@xiaoxinww.xin',
        'api_url' => 'https://api.resend.com/emails',
    ],

    /* 注册时初始的 Memories（记忆源点），需与 Python 服务器 config.py 一致 */
    'default_memories' => 10000,

    /* ============================ 封禁申诉 ============================ */

    /*
     * 玩家提交封禁申诉后，通知邮件的收件人列表。
     * 留空（[]）时自动发给所有管理员账号（user_role）绑定的邮箱。
     */
    'ban_appeal' => [
        'notify_emails' => [],
    ],

    /*
     * 用户未在网页端设置对应全解开关时的默认值，需与 Python config.py 的
     * FULL_UNLOCK_DEFAULT 一致。false 表示默认不解锁。
     * 网页端提供四个独立开关：搭档、世界歌曲、世界场景、在线横幅。
     */
    'full_unlock_default' => false,

    /* 邮箱验证码有效期（秒） */
    'code_ttl' => 600,

    /* 验证码重发冷却时间（秒） */
    'code_resend_cooldown' => 60,

    /* 同一 IP 每天最多发送验证码次数 */
    'code_daily_limit' => 20,

    /* ============================ 密码重置 ============================ */

    /* 重置链接有效期（秒） */
    'password_reset_ttl' => 1800,

    /* 同一账号的重置邮件冷却时间（秒） */
    'password_reset_cooldown' => 300,

    /* 同一账号 24 小时内最多申请重置密码的次数（实际发出的邮件数） */
    'password_reset_daily_limit' => 2,

    /* 同一浏览器两次请求之间的最小间隔（秒） */
    'password_reset_resend_cooldown' => 60,

    /* ============================ Google reCAPTCHA v2 ============================ */

    /*
     * 人机验证。启用后登录、注册、找回密码、封禁申诉页面会出现
     * reCAPTCHA v2 复选框（「我不是机器人」），高风险时由 Google 弹出图片挑战，
     * 并在服务端校验 token。
     *
     * 注意：这里填写的是 reCAPTCHA v2 的密钥。如果后台创建的是 v3 密钥，
     * 复选框不会渲染，需要重新创建 v2（复选框）类型的密钥。
     */
    'recaptcha' => [
        'enabled'    => true,
        'site_key'   => '',
        'secret_key' => '',
        // 服务器 / 用户所在网络无法访问 google.com 时使用 recaptcha.net 镜像。
        // 如果网络可以直连 Google，也可以换回：
        //   https://www.google.com/recaptcha/api.js
        //   https://www.google.com/recaptcha/api/siteverify
        'script_url' => 'https://recaptcha.net/recaptcha/api.js',
        'verify_url' => 'https://recaptcha.net/recaptcha/api/siteverify',
    ],

    /* ============================ 潜力值段位 ============================ */

    /*
     * 潜力值段位，范围与 Arcaea Wiki「潜力值」页面一致。
     * 按 PTT 从高到低匹配，取第一个满足 rating_ptt >= min 的段位；
     * label 直接展示潜力值范围，页面背景色随段位变化。
     * 12.000 起一颗星（摘星），12.500 起两颗星（双星），13.000 起三颗星（三星）。
     * 三个 12.000+ 段位共用黑色系配色，以星数区分。
     */
    'ptt_frames' => [
        ['key' => 'black3', 'label' => '13.000及以上',   'min' => 13.00],
        ['key' => 'black2', 'label' => '12.500—12.999', 'min' => 12.50],
        ['key' => 'black1', 'label' => '12.000—12.499', 'min' => 12.00],
        ['key' => 'red',    'label' => '11.000—11.999', 'min' => 11.00],
        ['key' => 'purple', 'label' => '10.000—10.999', 'min' => 10.00],
        ['key' => 'blue',   'label' => '7.000—9.999',   'min' => 7.00],
        ['key' => 'green',  'label' => '3.500—6.999',   'min' => 3.50],
        ['key' => 'grey',   'label' => '0.000—3.499',   'min' => 0.00],
    ],

    /* 隐藏潜力值时显示的文字 */
    'ptt_hidden_label' => '潜力值隐藏',

    /* ============================ 世界排名（#框） ============================ */

    /*
     * #框 名次与 Python 服务器 UserInfo.global_rank 保持一致：
     * 按 world_rank_score 从高到低计算，同分同名次。
     * 这里的开关与上限需要和 Python config.py 的
     * ENABLE_WORLD_RANK / WORLD_RANK_MAX 保持一致。
     * world_rank_max 设为 0 时，页面上不再显示 #框名次。
     */
    'world_rank_enabled' => true,
    'world_rank_max'     => 200,

    /* 排行榜每页人数 */
    'ranking_page_size' => 20,

    /* #框榜单每页人数 */
    'frame_page_size' => 24,
];

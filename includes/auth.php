<?php
declare(strict_types=1);

/**
 * 会话、登录、注册与管理员判定
 *
 * 与 Python 服务器（core/user.py、server/auth.py）保持同一套规则：
 * - 密码：SHA-256（hex 小写）
 * - 好友码：9 位纯数字，随机生成且全局唯一
 * - user_id：max(user_id) + 1；空表从 2000001 开始
 * - 封禁：password = '' 为永久封禁；ban_flag 格式 "天数:封禁结束毫秒时间戳"
 * - 注册同时写入初始角色 user_char 与全解锁 user_char_full
 */

require_once __DIR__ . '/bootstrap.php';

/* ============================ 当前用户 ============================ */

/** 密码散列：与 Python hashlib.sha256(password).hexdigest() 完全一致 */
function hash_password(string $password): string
{
    return hash('sha256', $password);
}

/**
 * 封禁提示：临时封禁（ban_flag）或永久封禁（password = ''）。
 * 未封禁返回 null。需要传入包含 ban_flag / password 的 user 行。
 */
function user_ban_message(array $user): ?string
{
    // 有封禁模块时优先使用增强文案（含登录风控的「疑似账号出借」提示与解封时间）
    if (function_exists('ban_display_message')) {
        $enhanced = ban_display_message($user);
        if ($enhanced !== null) {
            return $enhanced;
        }
    }

    $now = (int)round(microtime(true) * 1000);

    if (!empty($user['ban_flag'])) {
        $parts = explode(':', (string)$user['ban_flag']);
        if (isset($parts[1]) && (int)$parts[1] > $now) {
            $remainSec = (int)ceil(((int)$parts[1] - $now) / 1000);
            return '账号暂时封禁，剩余 ' . format_duration($remainSec);
        }
    }

    if (array_key_exists('password', $user) && (string)$user['password'] === '') {
        return '账号已被封禁';
    }

    return null;
}

/** 当前登录用户（每次从数据库读取最新数据）；未登录或被封禁返回 null */
function current_user(): ?array
{
    app_session_start();

    $uid = $_SESSION['uid'] ?? null;
    if ($uid === null || !is_numeric($uid)) {
        return null;
    }

    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, user_code, rating_ptt, email, join_date, ban_flag,
                    password, ticket, is_hide_rating
             FROM user WHERE user_id = :id'
        );
        $stmt->execute([':id' => (int)$uid]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if ($row === false) {
        return null;
    }

    $ban = user_ban_message($row);
    if ($ban !== null) {
        // 封禁后立即踢掉已经登录的网站会话，
        // 同时保留 ban_uid 让用户可以进入解封申诉页（banned.php）。
        // 此时用户此前已通过登录验证，视为已证明身份。
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['flash'] = [['type' => 'error', 'msg' => $ban]];
        $_SESSION['ban_uid'] = (int)$row['user_id'];
        $_SESSION['ban_uid_proven'] = true;
        return null;
    }

    return $row;
}

/** 未登录则跳转到登录页 */
function require_login(): void
{
    if (current_user() === null) {
        redirect(url('login.php'));
    }
}

/* ============================ 管理员 ============================ */

function is_admin_user(int $userId): bool
{
    try {
        $stmt = app_db()->prepare('SELECT 1 FROM user_role WHERE user_id = :user_id');
        $stmt->execute([':user_id' => $userId]);
        return $stmt->fetch() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

/** 当前用户是否是管理员（供布局使用） */
function is_current_admin(): bool
{
    $user = current_user();
    if ($user === null) {
        return false;
    }
    return is_admin_user((int)$user['user_id']);
}

/** 未登录或不是管理员则跳转 */
function require_admin(): void
{
    $user = current_user();
    if ($user === null) {
        redirect(url('login.php'));
    }
    if (!is_admin_user((int)$user['user_id'])) {
        flash_set('error', '你没有访问管理后台的权限');
        redirect(url('index.php'));
    }
}

/* ============================ 用户设置 ============================ */

/** 分项全解开关：feature => user_kvdata kv_key */
function full_unlock_features(): array
{
    return [
        'character'     => 'full_unlock_character',
        'world_song'    => 'full_unlock_world_song',
        'world_unlock'  => 'full_unlock_world_unlock',
        'online_banner' => 'full_unlock_online_banner',
    ];
}

/**
 * 用户某个分项是否开启全解。
 * 未单独设置时回退到旧版单开关 settings/full_unlock，再取配置默认值。
 */
function user_full_unlock(int $userId, string $feature): bool
{
    $default = (bool)(app_config()['full_unlock_default'] ?? false);
    $features = full_unlock_features();
    if (!isset($features[$feature])) {
        return $default;
    }

    try {
        $stmt = app_db()->prepare(
            'SELECT kv_key, value FROM user_kvdata
             WHERE user_id = :id AND class = :class AND idx = 0
               AND kv_key IN (:key, :legacy)'
        );
        $stmt->execute([
            ':id'     => $userId,
            ':class'  => 'settings',
            ':key'    => $features[$feature],
            ':legacy' => 'full_unlock',
        ]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(string)$row['kv_key']] = $row['value'];
        }
    } catch (Throwable $e) {
        return $default;
    }

    if (array_key_exists($features[$feature], $rows)) {
        return (int)$rows[$features[$feature]] !== 0;
    }
    if (array_key_exists('full_unlock', $rows)) {
        return (int)$rows['full_unlock'] !== 0;
    }
    return $default;
}

/** 写入用户分项全解开关，Python 服务器在下次请求时读取 */
function user_set_full_unlock(int $userId, string $feature, bool $enabled): void
{
    $features = full_unlock_features();
    if (!isset($features[$feature])) {
        throw new InvalidArgumentException('未知的全解项：' . $feature);
    }

    app_db()->prepare(
        'REPLACE INTO user_kvdata (user_id, class, kv_key, idx, value)
         VALUES (:id, :class, :key, 0, :value)'
    )->execute([
        ':id'    => $userId,
        ':class' => 'settings',
        ':key'   => $features[$feature],
        ':value' => $enabled ? 1 : 0,
    ]);
}

/** 删除旧版单开关（四个分项都写入后调用） */
function remove_legacy_full_unlock(int $userId): void
{
    app_db()->prepare(
        'DELETE FROM user_kvdata
         WHERE user_id = :id AND class = :class AND kv_key = :key'
    )->execute([
        ':id'    => $userId,
        ':class' => 'settings',
        ':key'   => 'full_unlock',
    ]);
}

/* ============================ QQ 头像 ============================ */

/** 从 QQ 邮箱中提取 QQ 号；不是 QQ 邮箱返回空字符串 */
function qq_from_email(string $email): string
{
    $email = trim($email);
    if (!preg_match('/^([1-9][0-9]{4,11})@qq\.com$/i', $email, $m)) {
        return '';
    }
    return $m[1];
}

/** 所有可用的 QQ 号：user_id => qq（显式绑定优先，其次是 QQ 邮箱推导） */
function user_qq_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }

    $map = [];
    try {
        $rows = app_db()->query(
            "SELECT user_id, value FROM user_kvdata WHERE class = 'profile' AND kv_key = 'qq'"
        )->fetchAll();
    } catch (Throwable $e) {
        return $map;
    }

    foreach ($rows as $row) {
        $qq = trim((string)$row['value']);
        if ($qq !== '') {
            $map[(int)$row['user_id']] = $qq;
        }
    }

    // 没有显式绑定 QQ 的账号，如果注册邮箱是 QQ 号@qq.com，就直接用邮箱里的 QQ 号
    try {
        $rows = app_db()->query(
            "SELECT user_id, email FROM user WHERE LOWER(email) LIKE '%@qq.com'"
        )->fetchAll();
    } catch (Throwable $e) {
        return $map;
    }

    foreach ($rows as $row) {
        $userId = (int)$row['user_id'];
        if (isset($map[$userId])) {
            continue;
        }
        $qq = qq_from_email((string)($row['email'] ?? ''));
        if ($qq !== '') {
            $map[$userId] = $qq;
        }
    }

    return $map;
}

/** 某个用户最终使用的 QQ 号（包含邮箱推导），没有返回空字符串 */
function user_qq(int $userId): string
{
    return user_qq_map()[$userId] ?? '';
}

/** 某个用户显式绑定的 QQ 号（不包含邮箱推导） */
function user_qq_bound(int $userId): string
{
    try {
        $stmt = app_db()->prepare(
            "SELECT value FROM user_kvdata
             WHERE user_id = :id AND class = 'profile' AND kv_key = 'qq' AND idx = 0
             LIMIT 1"
        );
        $stmt->execute([':id' => $userId]);
        $value = $stmt->fetchColumn();
        return $value === false ? '' : trim((string)$value);
    } catch (Throwable $e) {
        return '';
    }
}

/** 绑定 / 解绑 QQ 号（空字符串表示解绑） */
function user_set_qq(int $userId, string $qq): void
{
    $qq = trim($qq);
    if ($qq === '') {
        app_db()->prepare(
            "DELETE FROM user_kvdata WHERE user_id = :id AND class = 'profile' AND kv_key = 'qq'"
        )->execute([':id' => $userId]);
        return;
    }

    app_db()->prepare(
        "REPLACE INTO user_kvdata (user_id, class, kv_key, idx, value)
         VALUES (:id, 'profile', 'qq', 0, :value)"
    )->execute([':id' => $userId, ':value' => $qq]);
}

function qq_avatar_url(string $qq): string
{
    return 'https://q.qlogo.cn/headimg_dl?dst_uin=' . rawurlencode($qq) . '&spec=140';
}

/**
 * 输出头像：绑定了 QQ 时显示 QQ 头像，否则显示名字首字。
 * 图片加载失败会自动移除，露出下面的首字备用。
 */
function render_avatar(?string $name, string $qq = '', string $class = 'avatar'): void
{
    $name = (string)$name;
    if ($qq === '') {
        echo '<span class="' . e($class) . '">' . e(first_char($name)) . '</span>';
        return;
    }

    echo '<span class="' . e($class) . ' avatar-qq">';
    echo '<span class="avatar-letter">' . e(first_char($name)) . '</span>';
    echo '<img src="' . e(qq_avatar_url($qq)) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">';
    echo '</span>';
}

/** 输出 #框画廊里的搭档头像（圆形大图） */
function render_frame_avatar(?string $name, string $qq = ''): void
{
    $name = (string)$name;
    if ($qq === '') {
        echo '<span class="frame-portrait-avatar">' . e(first_char($name)) . '</span>';
        return;
    }

    echo '<span class="frame-portrait-avatar has-qq">';
    echo '<span class="avatar-letter">' . e(first_char($name)) . '</span>';
    echo '<img src="' . e(qq_avatar_url($qq)) . '" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">';
    echo '</span>';
}

/* ============================ 好友码 ============================ */

/**
 * 修改自己的好友码：9 位数字（000000000 - 999999999），且全局唯一。
 *
 * @return array{0: bool, 1: string} [是否成功, 提示信息]
 */
function user_set_code(int $userId, string $code): array
{
    $code = trim($code);

    if (!preg_match('/^[0-9]{9}$/', $code)) {
        return [false, '好友码必须是 9 位数字（000000000 - 999999999）'];
    }

    try {
        $db = app_db();

        $stmt = $db->prepare('SELECT user_id FROM user WHERE user_code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $row = $stmt->fetch();

        if ($row !== false) {
            if ((int)$row['user_id'] === $userId) {
                return [true, '好友码没有变化'];
            }
            return [false, '该好友码已被其他玩家使用'];
        }

        $db->prepare('UPDATE user SET user_code = :code WHERE user_id = :id')
            ->execute([':code' => $code, ':id' => $userId]);
    } catch (Throwable $e) {
        return [false, '好友码保存失败，请稍后重试'];
    }

    return [true, '好友码已更新为 ' . $code];
}

/* ============================ 登录 ============================ */

/**
 * 登录校验，规则与 Python 服务器 server/auth.py + core/user.py 一致。
 * 本前端只做会话登录，不会向 login 表写入 token。
 *
 * @return array{0: bool, 1: ?string} [是否成功, 错误信息]
 */
function user_login(string $name, string $password): array
{
    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, password, ban_flag, user_code, rating_ptt, email
             FROM user WHERE name = :name'
        );
        $stmt->execute([':name' => $name]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return [false, '数据库不可用，请确认 Python 服务器已完成数据库初始化'];
    }

    if ($user === false) {
        return [false, '用户名不存在'];
    }

    // 临时封禁或永久封禁均禁止登录网站
    $ban = user_ban_message($user);
    if ($ban !== null) {
        // 被封禁的账号：保留一个「申诉会话」，登录页会引导用户前往解封申诉页。
        // 临时封禁（密码还在）且密码输入正确时直接视为已证明身份；
        // 永久封禁（密码已清空）需要在申诉页再用绑定邮箱验证。
        $passwordOk = (string)$user['password'] !== ''
            && hash_equals((string)$user['password'], hash_password($password));

        app_session_start();
        if ($passwordOk) {
            $_SESSION['ban_uid'] = (int)$user['user_id'];
            $_SESSION['ban_uid_proven'] = true;
        } elseif (empty($_SESSION['ban_uid']) || (int)$_SESSION['ban_uid'] !== (int)$user['user_id']) {
            $_SESSION['ban_uid'] = (int)$user['user_id'];
            unset($_SESSION['ban_uid_proven']);
        }
        return [false, $ban];
    }

    if (!hash_equals((string)$user['password'], hash_password($password))) {
        return [false, '用户名或密码错误'];
    }

    app_session_start();
    $_SESSION['uid'] = (int)$user['user_id'];
    session_regenerate_id(true);

    return [true, null];
}

/* ============================ 注册 ============================ */

/** 邮箱格式校验，返回错误信息；合法返回 null */
function validate_email_address(string $email): ?string
{
    $emailLen = function_exists('mb_strlen') ? mb_strlen($email) : strlen($email);
    if ($emailLen < 4 || $emailLen > 64 || !str_contains($email, '@') || !str_contains($email, '.')) {
        return '邮箱格式不正确';
    }

    return null;
}

/** 密码长度（按字符计）；没有 mbstring 时按 UTF-8 码点计数 */
function password_length(string $password): int
{
    if (function_exists('mb_strlen')) {
        return mb_strlen($password, 'UTF-8');
    }

    $count = preg_match_all('/./us', $password, $matches);
    return $count === false ? strlen($password) : $count;
}

/** 参数校验，返回错误信息；合法返回 null */
function validate_register_input(string $name, string $password, string $email): ?string
{
    $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
    if ($nameLen < 3 || $nameLen > 16) {
        return '用户名长度需为 3-16 个字符';
    }

    $pwdLen = password_length($password);
    if ($pwdLen < 8 || $pwdLen > 32) {
        return '密码长度需为 8-32 个字符';
    }

    return validate_email_address($email);
}

/** 生成一个未被占用的 9 位数字好友码；冲突 1000 次后返回 null */
function user_generate_code(PDO $db): ?string
{
    for ($i = 0; $i <= 1000; $i++) {
        $code = '';
        for ($j = 0; $j < 9; $j++) {
            $code .= (string)random_int(0, 9);
        }
        $stmt = $db->prepare('SELECT 1 FROM user WHERE user_code = :code');
        $stmt->execute([':code' => $code]);
        if (!$stmt->fetch()) {
            return $code;
        }
    }
    return null;
}

/**
 * 在调用方的事务内写入新账号的 user 行与初始角色。
 * 调用方负责生成 user_id / 好友码并完成唯一性校验。
 */
function user_insert_new_account(
    PDO $db,
    int $userId,
    string $name,
    string $password,
    string $email,
    string $userCode,
    int $defaultMemories
): void {
    $now = (int)round(microtime(true) * 1000);

    $stmt = $db->prepare(
        'INSERT INTO user
            (user_id, name, password, join_date, user_code, rating_ptt,
             character_id, is_skill_sealed, is_char_uncapped, is_char_uncapped_override,
             is_hide_rating, favorite_character, max_stamina_notification_enabled,
             current_map, ticket, prog_boost, email, is_allow_marketing_email)
         VALUES
            (:user_id, :name, :password, :join_date, :user_code, 0, 0, 0, 0, 0, 0,
             -1, 0, \'\', :memories, 0, :email, 0)'
    );
    $stmt->execute([
        ':user_id'   => $userId,
        ':name'      => $name,
        ':password'  => hash_password($password),
        ':join_date' => $now,
        ':user_code' => $userCode,
        ':memories'  => $defaultMemories,
        ':email'     => $email,
    ]);

    // 初始角色：角色 0（Hikari）与 1（Tairitsu）
    $stmt = $db->prepare(
        'INSERT INTO user_char
            (user_id, character_id, level, exp, is_uncapped, is_uncapped_override, skill_flag)
         VALUES (:user_id, :cid, 1, 0, 0, 0, 0)'
    );
    foreach ([0, 1] as $cid) {
        $stmt->execute([':user_id' => $userId, ':cid' => $cid]);
    }

    // user_char_full：全解锁所有角色
    $charRows = $db->query('SELECT character_id, max_level, is_uncapped FROM characters')->fetchAll();
    $stmt = $db->prepare(
        'REPLACE INTO user_char_full
            (user_id, character_id, level, exp, is_uncapped, is_uncapped_override, skill_flag)
         VALUES (:user_id, :cid, :level, :exp, :uncap, 0, 0)'
    );
    foreach ($charRows as $ch) {
        $maxLevel = (int)$ch['max_level'];
        $stmt->execute([
            ':user_id' => $userId,
            ':cid'     => $ch['character_id'],
            ':level'   => $maxLevel,
            ':exp'     => $maxLevel === 30 ? 25000 : 10000,
            ':uncap'   => (int)$ch['is_uncapped'],
        ]);
    }
}

/**
 * 取得与 Python 注册流程共用的 MySQL 命名锁。
 * 10 秒内未取得（或发生错误）返回 false，调用方不应进入注册临界区。
 */
function user_acquire_registration_lock(PDO $db): bool
{
    $result = $db->query("SELECT GET_LOCK('arcaea_db_critical_section', 10)")->fetchColumn();
    return (string)$result === '1';
}

/** 释放注册命名锁（只能在确认持锁后调用） */
function user_release_registration_lock(PDO $db): void
{
    try {
        $db->query("SELECT RELEASE_LOCK('arcaea_db_critical_section')")->fetchColumn();
    } catch (Throwable $ignore) {
    }
}

/**
 * 创建账号，逻辑与 Python 服务器 core/user.py UserRegister.register() 保持一致。
 *
 * @param callable(PDO $db, int $userId): array|null $claimInvite 返回 [bool, ?string]
 * @return array{0: bool, 1: ?string} [是否成功, 错误信息]
 */
function user_register(string $name, string $password, string $email, ?callable $claimInvite = null): array
{
    $invalid = validate_register_input($name, $password, $email);
    if ($invalid !== null) {
        return [false, $invalid];
    }

    $config = app_config();
    $defaultMemories = (int)($config['default_memories'] ?? 0);

    $db = app_db();

    $locked = false;
    try {
        // 与 Python 端的注册临界区使用同一把 MySQL 命名锁
        if (!user_acquire_registration_lock($db)) {
            return [false, '系统繁忙，请稍后重试'];
        }
        $locked = true;

        $db->beginTransaction();

        $stmt = $db->prepare('SELECT 1 FROM user WHERE name = :name');
        $stmt->execute([':name' => $name]);
        if ($stmt->fetch()) {
            $db->rollBack();
            return [false, '用户名已被使用'];
        }

        $stmt = $db->prepare('SELECT 1 FROM user WHERE email = :email');
        $stmt->execute([':email' => $email]);
        if ($stmt->fetch()) {
            $db->rollBack();
            return [false, '该邮箱已被注册'];
        }

        // 新 user_id：max + 1，空表从 2000001 开始
        $maxId = (int)$db->query('SELECT MAX(user_id) FROM user')->fetchColumn();
        $userId = $maxId > 0 ? $maxId + 1 : 2000001;

        // 生成 9 位数字好友码
        $userCode = user_generate_code($db);
        if ($userCode === null) {
            $db->rollBack();
            return [false, '暂时无法生成好友码，请稍后重试'];
        }

        user_insert_new_account($db, $userId, $name, $password, $email, $userCode, $defaultMemories);

        if ($claimInvite !== null) {
            [$ok, $err] = $claimInvite($db, $userId);
            if (!$ok) {
                $db->rollBack();
                return [false, $err];
            }
        }

        $db->commit();

        app_session_start();
        $_SESSION['uid'] = $userId;
        session_regenerate_id(true);

        return [true, null];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '注册失败，请稍后重试'];
    } finally {
        if ($locked) {
            user_release_registration_lock($db);
        }
    }
}

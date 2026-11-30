<?php
declare(strict_types=1);

/**
 * 密码重置
 *
 * 重置令牌只以 SHA-256 散列形式保存在 web_password_reset 表中，
 * 单次使用、默认 30 分钟过期；重置成功后同时清除游戏端的 login token。
 * 同一账号 24 小时内最多发出 password_reset_daily_limit（默认 2）封重置邮件。
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mailer.php';

const PASSWORD_RESET_GENERIC_MESSAGE = '如果该邮箱已注册，我们已发送密码重置邮件，请查收（也请检查垃圾箱）。';

function password_reset_table_init(): void
{
    // 表结构由 Python 服务端统一创建（database/init/tables.sql）
}

/**
 * 申请密码重置邮件。
 *
 * 无论邮箱是否存在、账号是否被封禁，都会返回同一句提示，避免账号枚举；
 * 同一账号 24 小时内最多发出 password_reset_daily_limit（默认 2）封重置邮件，
 * 超出后返回明确的上限提示（此时必然对应已注册邮箱，仅有轻微枚举信号，
 * 且每次探测需通过 reCAPTCHA 与发信冷却，风险可接受）。
 *
 * @return array{0: bool, 1: string} [是否成功, 提示信息]
 */
function password_reset_request(string $email): array
{
    $email = trim($email);
    $emailLen = function_exists('mb_strlen') ? mb_strlen($email) : strlen($email);
    if ($emailLen < 4 || $emailLen > 64 || !str_contains($email, '@') || !str_contains($email, '.')) {
        return [false, '邮箱格式不正确'];
    }

    try {
        password_reset_table_init();
        $db = app_db();

        $stmt = $db->prepare(
            'SELECT user_id, name, email, password, ban_flag
             FROM user WHERE lower(email) = lower(:email)
             ORDER BY user_id LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return [false, '数据库不可用，请确认 Python 服务器已初始化数据库'];
    }

    if ($user === false) {
        return [true, PASSWORD_RESET_GENERIC_MESSAGE];
    }

    // 被封禁的账号不发送重置邮件
    if (user_ban_message($user) !== null) {
        return [true, PASSWORD_RESET_GENERIC_MESSAGE];
    }

    $config = app_config();
    $ttl = max(300, (int)($config['password_reset_ttl'] ?? 1800));
    $cooldown = max(0, (int)($config['password_reset_cooldown'] ?? 300));
    $dailyLimit = (int)($config['password_reset_daily_limit'] ?? 2) ?: 2;
    $now = time();
    $userId = (int)$user['user_id'];

    try {
        // 统计 24 小时内实际发出的重置邮件次数（发送失败的记录会被删除，不计入）
        $stmt = $db->prepare(
            'SELECT COUNT(*) FROM web_password_reset
             WHERE user_id = :id AND created_at >= :cutoff'
        );
        $stmt->execute([':id' => $userId, ':cutoff' => $now - 86400]);
        if ((int)$stmt->fetchColumn() >= $dailyLimit) {
            return [false, '该账号 24 小时内申请重置密码已达上限（' . $dailyLimit . ' 次），请明天再试或联系管理员'];
        }

        // 同一账号短时间内重复申请时，保持静默，不重复发信
        $stmt = $db->prepare(
            'SELECT created_at FROM web_password_reset
             WHERE user_id = :id AND used_at IS NULL
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $last = $stmt->fetchColumn();
        if ($last !== false && $now - (int)$last < $cooldown) {
            return [true, PASSWORD_RESET_GENERIC_MESSAGE];
        }

        // 清理一天前的过期 / 已用记录
        // 注意：MySQL 原生预处理不允许同名占位符出现两次，这里必须用两个参数
        $db->prepare(
            'DELETE FROM web_password_reset
             WHERE expires_at < :expired_before
                OR (used_at IS NOT NULL AND used_at < :used_before)'
        )->execute([
            ':expired_before' => $now - 86400,
            ':used_before'    => $now - 86400,
        ]);

        // 新令牌签发后，旧令牌立即失效
        $db->prepare(
            'UPDATE web_password_reset SET used_at = :now
             WHERE user_id = :id AND used_at IS NULL'
        )->execute([':now' => $now, ':id' => $userId]);

        $token = bin2hex(random_bytes(32));
        $db->prepare(
            'INSERT INTO web_password_reset (user_id, token_hash, created_at, expires_at, used_at)
             VALUES (:user_id, :token_hash, :created_at, :expires_at, NULL)'
        )->execute([
            ':user_id'    => $userId,
            ':token_hash' => hash('sha256', $token),
            ':created_at' => $now,
            ':expires_at' => $now + $ttl,
        ]);
    } catch (Throwable $e) {
        return [false, '重置请求保存失败，请稍后重试'];
    }

    $link = app_absolute_url('reset-password.php?token=' . rawurlencode($token));
    $html = resend_password_reset_html((string)$user['name'], $link, $ttl);
    [$ok, $err] = resend_send($email, 'Arcaea Server 密码重置', $html);

    if (!$ok) {
        try {
            app_db()->prepare('DELETE FROM web_password_reset WHERE token_hash = :hash')
                ->execute([':hash' => hash('sha256', $token)]);
        } catch (Throwable $e) {
            // 清理失败不影响错误提示
        }
        return [false, '重置邮件发送失败，请稍后重试或联系管理员'];
    }

    return [true, PASSWORD_RESET_GENERIC_MESSAGE];
}

/** 按明文令牌查出有效的重置记录；无效 / 过期 / 已使用返回 null */
function password_reset_find(string $token): ?array
{
    $token = trim($token);
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }

    try {
        password_reset_table_init();
        $stmt = app_db()->prepare(
            'SELECT r.id, r.user_id, r.created_at, r.expires_at,
                    u.name, u.email, u.password, u.ban_flag
             FROM web_password_reset r
             JOIN user u ON u.user_id = r.user_id
             WHERE r.token_hash = :hash AND r.used_at IS NULL AND r.expires_at >= :now
             LIMIT 1'
        );
        $stmt->execute([':hash' => hash('sha256', $token), ':now' => time()]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * 使用重置令牌修改密码。
 *
 * @return array{0: bool, 1: string|int} 成功时为 [true, user_id]，失败时为 [false, 错误信息]
 */
function password_reset_complete(string $token, string $password): array
{
    $row = password_reset_find($token);
    if ($row === null) {
        return [false, '重置链接无效或已过期，请重新申请'];
    }

    $ban = user_ban_message($row);
    if ($ban !== null) {
        return [false, '该账号已被封禁，无法重置密码'];
    }

    $pwdLen = password_length($password);
    if ($pwdLen < 8 || $pwdLen > 32) {
        return [false, '密码长度需为 8-32 个字符'];
    }

    $userId = (int)$row['user_id'];
    $now = time();
    $db = app_db();

    try {
        $db->beginTransaction();

        // 以 used_at IS NULL 作为一次性令牌的并发保护
        $stmt = $db->prepare(
            'UPDATE web_password_reset SET used_at = :now
             WHERE id = :id AND used_at IS NULL'
        );
        $stmt->execute([':now' => $now, ':id' => (int)$row['id']]);
        if ($stmt->rowCount() !== 1) {
            $db->rollBack();
            return [false, '重置链接已失效，请重新申请'];
        }

        $db->prepare('UPDATE user SET password = :password WHERE user_id = :id')
            ->execute([':password' => hash_password($password), ':id' => $userId]);

        // 其他未使用的重置令牌一并作废
        $db->prepare(
            'UPDATE web_password_reset SET used_at = :now
             WHERE user_id = :id AND used_at IS NULL'
        )->execute([':now' => $now, ':id' => $userId]);

        // 让游戏端已有的登录 token 失效，需要使用新密码重新登录
        try {
            $db->prepare('DELETE FROM login WHERE user_id = :id')->execute([':id' => $userId]);
        } catch (Throwable $e) {
            // login 表缺失时忽略
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '密码重置失败，请稍后重试'];
    }

    return [true, $userId];
}

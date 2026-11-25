<?php
declare(strict_types=1);

/**
 * 封禁与申诉
 *
 * - web_ban_record  封禁记录（原因 / 类型 / 操作人 / 起止时间）
 * - web_ban_appeal  封禁申诉（每个账号只能提交一次，UNIQUE(user_id)）
 *
 * 封禁状态本身仍沿用原有规则（与 Python 服务器一致）：
 * - password = '' 为永久封禁
 * - ban_flag = "天数:封禁结束毫秒时间戳" 为临时封禁
 * 这里只追加「原因 / 记录 / 申诉」的元数据，不改变游戏端判定。
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';

/* ============================ 表初始化 ============================ */

function ban_table_init(): void
{
    // 表结构由 Python 服务端统一创建（database/init/tables.sql）
}

/* ============================ 封禁状态 ============================ */

/**
 * 解析某个用户行的封禁状态。
 * 需要传入包含 password / ban_flag 的行。
 *
 * @return array{banned: bool, permanent: bool, until_ms: int, days: int}
 */
function ban_user_row_info(array $user): array
{
    $now = (int)round(microtime(true) * 1000);

    $banFlag = (string)($user['ban_flag'] ?? '');
    $days = 0;
    $untilMs = 0;
    if ($banFlag !== '') {
        $parts = explode(':', $banFlag);
        $days = (int)($parts[0] ?? 0);
        $untilMs = (int)($parts[1] ?? 0);
    }
    $temporaryActive = $untilMs > $now;

    // password 列不存在时（比如只查了部分字段）按未封禁处理
    $passwordKeyExists = array_key_exists('password', $user);
    $permanent = $passwordKeyExists && (string)$user['password'] === '';

    return [
        'banned'    => $temporaryActive || $permanent,
        'permanent' => $permanent && !$temporaryActive,
        'until_ms'  => $temporaryActive ? $untilMs : 0,
        'days'      => $days,
    ];
}

/**
 * 面向被封用户的提示文案（user_ban_message 的增强版）。
 *
 * - 登录风控（疑似账号出借）封禁：
 *   「疑似出现账号出借情况，按要求已被封禁，解封时间：<time>，如有异议可提交申诉」
 * - 永久封禁：「账号已被封禁」
 * - 其他临时封禁：「账号暂时封禁，剩余 x」
 */
function ban_display_message(array $user): ?string
{
    $info = ban_user_row_info($user);
    if (!$info['banned']) {
        return null;
    }

    if ($info['permanent']) {
        return '账号已被封禁';
    }

    // 行里可能没有 user_id（如申诉列表只带 ban_flag / password），此时跳过来源查询
    $record = isset($user['user_id']) ? ban_record_active((int)$user['user_id']) : null;
    if ($record !== null && (string)($record['ban_source'] ?? '') === 'auto_lending') {
        $unbanText = date('Y-m-d H:i', intdiv($info['until_ms'], 1000));
        return '疑似出现账号出借情况，按要求已被封禁，解封时间：'
            . $unbanText . '，如有异议可提交申诉';
    }

    $remainSec = (int)ceil(($info['until_ms'] - (int)round(microtime(true) * 1000)) / 1000);
    return '账号暂时封禁，剩余 ' . format_duration(max(1, $remainSec));
}

/** 当前生效的封禁记录（取最近一条 is_active = 1 的） */
function ban_record_active(int $userId): ?array
{
    try {
        ban_table_init();
        $stmt = app_db()->prepare(
            'SELECT * FROM web_ban_record
             WHERE user_id = :id AND is_active = 1
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

/** 批量取一组用户的当前封禁记录：user_id => record */
function ban_record_map(array $userIds): array
{
    $userIds = array_values(array_unique(array_map('intval', $userIds)));
    if ($userIds === []) {
        return [];
    }

    try {
        ban_table_init();
        $placeholders = [];
        $params = [];
        foreach ($userIds as $i => $id) {
            $key = ':u' . $i;
            $placeholders[] = $key;
            $params[$key] = $id;
        }

        $stmt = app_db()->prepare(
            'SELECT * FROM web_ban_record
             WHERE is_active = 1 AND user_id IN (' . implode(',', $placeholders) . ')
             ORDER BY id DESC'
        );
        $stmt->execute($params);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $uid = (int)$row['user_id'];
            if (!isset($map[$uid])) { // 每个 uid 只保留最新一条
                $map[$uid] = $row;
            }
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

/* ============================ 封禁 / 解封 ============================ */

/**
 * 封禁账号。
 *
 * @param int    $userId   目标用户
 * @param string $reason   封禁原因（展示给被封用户，留空则显示「未填写」）
 * @param int    $days     0 = 永久；>0 = 临时封禁天数（1/3/7/30）
 * @param int    $bannedBy 操作管理员 user_id
 * @param string $source   封禁来源：manual（手动）/ auto_lending（登录风控·疑似账号出借）
 * @return array{0: bool, 1: string} [是否成功, 提示信息]
 */
function ban_apply(int $userId, string $reason, int $days, int $bannedBy, string $source = 'manual'): array
{
    $reason = trim($reason);
    if (function_exists('mb_strlen') ? mb_strlen($reason) > 200 : strlen($reason) > 200) {
        return [false, '封禁原因过长（最多 200 字）'];
    }
    if ($days < 0 || $days > 3650) {
        return [false, '封禁天数不合法'];
    }

    $now = (int)round(microtime(true) * 1000);
    $db = app_db();

    try {
        // 临时封禁对已永久封禁（password = ''）的账号没有意义，直接拒绝
        if ($days > 0) {
            $stmt = $db->prepare('SELECT password FROM user WHERE user_id = :id');
            $stmt->execute([':id' => $userId]);
            $row = $stmt->fetch();
            if ($row === false) {
                return [false, '该用户不存在'];
            }
            if ((string)$row['password'] === '') {
                return [false, '该账号已是永久封禁，无需重复操作'];
            }
        }

        $db->beginTransaction();

        if ($days === 0) {
            // 永久封禁：清空密码（与原有规则一致），同时清掉旧的临时封禁标记，
            // 避免提示上仍显示「暂时封禁剩余 x」。
            $db->prepare("UPDATE user SET password = '', ban_flag = '' WHERE user_id = :id")
                ->execute([':id' => $userId]);
            $banType = 'permanent';
            $expiresAt = 0;
        } else {
            // 临时封禁：保留密码，写 ban_flag；到期后游戏端自动恢复登录
            $expiresAt = $now + $days * 86400000;
            $db->prepare('UPDATE user SET ban_flag = :flag WHERE user_id = :id')
                ->execute([':flag' => $days . ':' . $expiresAt, ':id' => $userId]);
            $banType = 'temporary';
        }

        // 游戏端与网站端已登录状态全部失效
        foreach (['login', 'api_login'] as $table) {
            try {
                $db->prepare('DELETE FROM `' . $table . '` WHERE user_id = :id')
                    ->execute([':id' => $userId]);
            } catch (Throwable $e) {
                // 表不存在时忽略
            }
        }

        $db->prepare(
            'UPDATE web_ban_record SET is_active = 0 WHERE user_id = :id AND is_active = 1'
        )->execute([':id' => $userId]);

        $db->prepare(
            'INSERT INTO web_ban_record
                (user_id, reason, ban_type, duration_days, banned_by, banned_at, expires_at, is_active, ban_source)
             VALUES
                (:user_id, :reason, :ban_type, :days, :banned_by, :banned_at, :expires_at, 1, :ban_source)'
        )->execute([
            ':user_id'   => $userId,
            ':reason'    => $reason,
            ':ban_type'  => $banType,
            ':days'      => $days,
            ':banned_by' => $bannedBy ?: null,
            ':banned_at' => $now,
            ':expires_at' => $expiresAt,
            ':ban_source' => $source !== '' ? $source : 'manual',
        ]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '封禁失败，请稍后重试'];
    }

    return [true, $days === 0 ? '账号已永久封禁' : '账号已临时封禁 ' . $days . ' 天'];
}

/**
 * 生成不包含易混淆字符的随机密码。
 */
function ban_random_password(int $length = 10): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $max = strlen($alphabet) - 1;
    $password = '';
    for ($i = 0; $i < max(8, $length); $i++) {
        $password .= $alphabet[random_int(0, $max)];
    }
    return $password;
}

/**
 * 解除封禁。
 *
 * - 清空 ban_flag，停用封禁记录
 * - 永久封禁（password = ''）时自动生成临时密码并返回，管理员需转告或邮件通知玩家
 *
 * @return array{0: bool, 1: string, 2: ?string} [是否成功, 提示信息, 新密码(仅永久封禁时)]
 */
function ban_lift(int $userId, int $liftedBy): array
{
    $db = app_db();

    try {
        $stmt = $db->prepare('SELECT user_id, password, ban_flag FROM user WHERE user_id = :id');
        $stmt->execute([':id' => $userId]);
        $user = $stmt->fetch();
        if ($user === false) {
            return [false, '该用户不存在', null];
        }
    } catch (Throwable $e) {
        return [false, '数据库不可用', null];
    }

    $newPassword = null;

    try {
        $db->beginTransaction();

        if ((string)$user['password'] === '') {
            // 永久封禁清空过密码，解封时生成临时密码
            $newPassword = ban_random_password();
            $db->prepare('UPDATE user SET password = :password, ban_flag = \'\' WHERE user_id = :id')
                ->execute([':password' => hash_password($newPassword), ':id' => $userId]);
        } else {
            $db->prepare("UPDATE user SET ban_flag = '' WHERE user_id = :id")
                ->execute([':id' => $userId]);
        }

        $now = (int)round(microtime(true) * 1000);
        $db->prepare(
            'UPDATE web_ban_record
             SET is_active = 0
             WHERE user_id = :id AND is_active = 1'
        )->execute([':id' => $userId]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '解封失败，请稍后重试', null];
    }

    return [true, $newPassword !== null ? '已解封，已生成临时密码' : '已解封', $newPassword];
}

/* ============================ 申诉 ============================ */

/**
 * 某个用户的申诉记录；没有返回 null。
 */
function ban_appeal_find_by_user(int $userId): ?array
{
    try {
        ban_table_init();
        $stmt = app_db()->prepare(
            'SELECT * FROM web_ban_appeal WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * 提交申诉（每个账号只能提交一次）。
 *
 * @return array{0: bool, 1: string, 2: ?int} [是否成功, 提示信息, 申诉 id]
 */
function ban_appeal_create(int $userId, int $banRecordId, string $content, string $contact, string $ip): array
{
    $content = trim($content);
    $contact = trim($contact);

    $contentLen = function_exists('mb_strlen') ? mb_strlen($content) : strlen($content);
    if ($contentLen < 10 || $contentLen > 600) {
        return [false, '申诉内容需为 10-600 个字符', null];
    }
    $contactLen = function_exists('mb_strlen') ? mb_strlen($contact) : strlen($contact);
    if ($contactLen > 100) {
        return [false, '联系方式过长（最多 100 字）', null];
    }

    try {
        ban_table_init();
        app_db()->prepare(
            'INSERT INTO web_ban_appeal
                (user_id, ban_record_id, content, contact, status, created_at, created_ip)
             VALUES
                (:user_id, :ban_record_id, :content, :contact, \'pending\', :created_at, :ip)'
        )->execute([
            ':user_id'       => $userId,
            ':ban_record_id' => $banRecordId ?: null,
            ':content'       => $content,
            ':contact'       => $contact,
            ':created_at'    => (int)round(microtime(true) * 1000),
            ':ip'            => substr($ip, 0, 64),
        ]);
    } catch (PDOException $e) {
        // UNIQUE(user_id) 冲突 = 已经提交过申诉
        if ((int)($e->getCode() ?? 0) === 23000 || str_contains((string)$e->getMessage(), 'UNIQUE')) {
            return [false, '该账号已经提交过申诉，只能申诉一次', null];
        }
        return [false, '申诉提交失败，请稍后重试', null];
    } catch (Throwable $e) {
        return [false, '申诉提交失败，请稍后重试', null];
    }

    $id = (int)app_db()->lastInsertId();
    return [true, '申诉已提交', $id];
}

/**
 * 申诉详情（带用户与封禁记录信息）。
 */
function ban_appeal_get(int $appealId): ?array
{
    try {
        ban_table_init();
        $stmt = app_db()->prepare(
            'SELECT a.*, u.name, u.user_code, u.email, u.ban_flag, u.password,
                    r.reason AS ban_reason, r.ban_type, r.duration_days,
                    r.banned_at AS record_banned_at, r.expires_at AS record_expires_at
             FROM web_ban_appeal a
             LEFT JOIN user u ON u.user_id = a.user_id
             LEFT JOIN web_ban_record r ON r.id = a.ban_record_id
             WHERE a.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $appealId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

/** 申诉总数 / 按状态统计 */
function ban_appeal_count(?string $status = null): int
{
    try {
        ban_table_init();
        if ($status !== null && $status !== '') {
            $stmt = app_db()->prepare(
                'SELECT COUNT(*) FROM web_ban_appeal WHERE status = :status'
            );
            $stmt->execute([':status' => $status]);
        } else {
            $stmt = app_db()->query('SELECT COUNT(*) FROM web_ban_appeal');
        }
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** 待处理申诉数 */
function ban_appeal_pending_count(): int
{
    return ban_appeal_count('pending');
}

/**
 * 申诉列表（带用户信息）。
 *
 * @return list<array<string, mixed>>
 */
function ban_appeal_list(?string $status = null, int $limit = 20, int $offset = 0): array
{
    try {
        ban_table_init();

        $where = '';
        $params = [];
        if ($status !== null && $status !== '') {
            $where = 'WHERE a.status = :status';
            $params[':status'] = $status;
        }

        $stmt = app_db()->prepare(
            'SELECT a.*, u.name, u.user_code, u.email, u.ban_flag, u.password,
                    r.reason AS ban_reason, r.ban_type, r.duration_days,
                    r.banned_at AS record_banned_at, r.expires_at AS record_expires_at
             FROM web_ban_appeal a
             LEFT JOIN user u ON u.user_id = a.user_id
             LEFT JOIN web_ban_record r ON r.id = a.ban_record_id
             ' . $where . '
             ORDER BY CASE a.status WHEN \'pending\' THEN 0 ELSE 1 END, a.created_at DESC, a.id DESC
             LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * 更新申诉状态（通过 / 驳回）。
 */
function ban_appeal_set_status(int $appealId, string $status, int $handledBy, string $adminNote = ''): bool
{
    if (!in_array($status, ['accepted', 'rejected'], true)) {
        return false;
    }

    try {
        ban_table_init();
        $stmt = app_db()->prepare(
            'UPDATE web_ban_appeal
             SET status = :status, handled_at = :handled_at, handled_by = :handled_by, admin_note = :note
             WHERE id = :id AND status = \'pending\''
        );
        $stmt->execute([
            ':status'     => $status,
            ':handled_at' => (int)round(microtime(true) * 1000),
            ':handled_by' => $handledBy ?: null,
            ':note'       => trim($adminNote),
            ':id'         => $appealId,
        ]);
        return $stmt->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/** 记录申诉通知邮件已发送时间 */
function ban_appeal_mark_notified(int $appealId): void
{
    try {
        ban_table_init();
        app_db()->prepare(
            'UPDATE web_ban_appeal SET notified_at = :t WHERE id = :id'
        )->execute([':t' => (int)round(microtime(true) * 1000), ':id' => $appealId]);
    } catch (Throwable $e) {
        // 邮件记录失败不影响主流程
    }
}

/** 管理员删除申诉记录（解封后重新给机会等场景） */
function ban_appeal_delete(int $appealId): bool
{
    try {
        ban_table_init();
        $stmt = app_db()->prepare('DELETE FROM web_ban_appeal WHERE id = :id');
        $stmt->execute([':id' => $appealId]);
        return $stmt->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

/* ============================ 管理员通知邮箱 ============================ */

/**
 * 申诉通知收件人：优先 config.php 的 ban_appeal.notify_emails，
 * 未配置时回退为所有管理员账号绑定的邮箱。
 *
 * @return list<string>
 */
function ban_admin_notify_emails(): array
{
    $emails = [];
    $conf = app_config()['ban_appeal'] ?? null;
    if (is_array($conf)) {
        foreach ((array)($conf['notify_emails'] ?? []) as $email) {
            $email = trim((string)$email);
            if ($email !== '' && str_contains($email, '@')) {
                $emails[strtolower($email)] = $email;
            }
        }
    }

    if ($emails === []) {
        try {
            $rows = app_db()->query(
                "SELECT DISTINCT u.email FROM user_role r
                 JOIN user u ON u.user_id = r.user_id
                 WHERE u.email IS NOT NULL AND u.email != ''"
            )->fetchAll(PDO::FETCH_COLUMN);
            foreach ($rows as $email) {
                $email = trim((string)$email);
                if ($email !== '' && str_contains($email, '@')) {
                    $emails[strtolower($email)] = $email;
                }
            }
        } catch (Throwable $e) {
            // 数据库异常时返回已有配置
        }
    }

    return array_values($emails);
}

/** 对外的管理员联系邮箱（申诉页兜底提示用）；没有返回空字符串 */
function ban_admin_contact_email(): string
{
    $emails = ban_admin_notify_emails();
    return $emails[0] ?? '';
}

/* ============================ 申诉会话 ============================ */

/**
 * 从会话中恢复「正在查看自己封禁状态」的用户。
 *
 * 会话由 auth.php / login.php 在检测到封禁时写入 ban_uid。
 * 用户已解封时自动清理会话并返回 null。
 *
 * @return array{user: array, proven: bool}|null
 */
function ban_session_state(): ?array
{
    app_session_start();

    $uid = $_SESSION['ban_uid'] ?? null;
    if ($uid === null || !is_numeric($uid)) {
        return null;
    }

    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, user_code, email, ban_flag, password, join_date
             FROM user WHERE user_id = :id'
        );
        $stmt->execute([':id' => (int)$uid]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if ($user === false) {
        unset($_SESSION['ban_uid'], $_SESSION['ban_uid_proven']);
        return null;
    }

    if (user_ban_message($user) === null) {
        // 已解封：清理申诉会话，回登录页
        unset($_SESSION['ban_uid'], $_SESSION['ban_uid_proven']);
        return null;
    }

    return [
        'user'   => $user,
        'proven' => !empty($_SESSION['ban_uid_proven']),
    ];
}

/**
 * 通过「用户名 + 绑定邮箱」验证被封账号的身份（永久封禁后密码已清空，
 * 无法用密码证明，绑定邮箱是仅存的私有凭证）。
 */
function ban_verify_identity_by_email(string $name, string $email): ?array
{
    $name = trim($name);
    $email = trim($email);
    if ($name === '' || $email === '') {
        return null;
    }

    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, user_code, email, ban_flag, password, join_date
             FROM user WHERE name = :name'
        );
        $stmt->execute([':name' => $name]);
        $user = $stmt->fetch();
    } catch (Throwable $e) {
        return null;
    }

    if ($user === false || user_ban_message($user) === null) {
        return null;
    }

    $boundEmail = strtolower(trim((string)($user['email'] ?? '')));
    if ($boundEmail === '' || strtolower($email) !== $boundEmail) {
        return null;
    }

    app_session_start();
    $_SESSION['ban_uid'] = (int)$user['user_id'];
    $_SESSION['ban_uid_proven'] = true;

    return $user;
}

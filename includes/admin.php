<?php
declare(strict_types=1);

/**
 * 管理后台数据层
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/ban.php';

/* ============================ 统计 ============================ */

function admin_stats(): array
{
    $db = app_db();
    $stats = [
        'users_total'   => 0,
        'users_ranked'  => 0,
        'admins_total'  => 0,
        'invites_total' => 0,
        'invites_unused' => 0,
        'invites_used'  => 0,
        'max_ptt'       => 0.0,
        'avg_ptt'       => 0.0,
    ];

    try {
        $stats['users_total'] = (int)$db->query('SELECT COUNT(*) FROM user')->fetchColumn();
        $stats['users_ranked'] = (int)$db->query(
            'SELECT COUNT(*) FROM user
             WHERE COALESCE(is_hide_rating, 0) = 0 AND rating_ptt > 0'
        )->fetchColumn();
        $stats['admins_total'] = (int)$db->query('SELECT COUNT(*) FROM user_role')->fetchColumn();

        $row = $db->query(
            'SELECT MAX(rating_ptt) AS max_ptt,
                    AVG(CASE WHEN rating_ptt > 0 THEN rating_ptt END) AS avg_ptt
             FROM user WHERE COALESCE(is_hide_rating, 0) = 0'
        )->fetch();
        $stats['max_ptt'] = (float)($row['max_ptt'] ?? 0);
        $stats['avg_ptt'] = (float)($row['avg_ptt'] ?? 0);

        $stats['invites_total'] = (int)$db->query('SELECT COUNT(*) FROM invite_code')->fetchColumn();
        $stats['invites_unused'] = (int)$db->query(
            'SELECT COUNT(*) FROM invite_code WHERE used_by IS NULL'
        )->fetchColumn();
        $stats['invites_used'] = $stats['invites_total'] - $stats['invites_unused'];

        $stats['appeals_pending'] = 0;
        try {
            $stats['appeals_pending'] = (int)$db->query(
                "SELECT COUNT(*) FROM web_ban_appeal WHERE status = 'pending'"
            )->fetchColumn();
        } catch (Throwable $e2) {
            // 申诉表尚未创建时忽略
        }
    } catch (Throwable $e) {
        // 数据库尚未完成初始化时保留默认值
    }

    return $stats;
}

/* ============================ 用户列表 ============================ */

/**
 * @return array{0: string, 1: array<string, mixed>} [WHERE 片段, 参数]
 */
function admin_user_search_sql(string $search): array
{
    $search = trim($search);
    if ($search === '') {
        return ['', []];
    }

    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
    $like = '%' . $escaped . '%';

    return [
        " AND (u.name LIKE :q1 ESCAPE '!'
               OR u.user_code LIKE :q2 ESCAPE '!'
               OR CAST(u.user_id AS CHAR) LIKE :q3 ESCAPE '!')",
        [':q1' => $like, ':q2' => $like, ':q3' => $like],
    ];
}

function admin_user_count(string $search = ''): int
{
    [$where, $params] = admin_user_search_sql($search);
    $stmt = app_db()->prepare('SELECT COUNT(*) FROM user u WHERE 1 = 1' . $where);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

/** @return list<array<string, mixed>> */
function admin_user_list(string $search = '', int $limit = 20, int $offset = 0): array
{
    [$where, $params] = admin_user_search_sql($search);

    $sql = 'SELECT u.user_id, u.name, u.user_code, u.rating_ptt, u.join_date, u.ban_flag,
                   u.password, u.email, u.ticket, u.is_hide_rating,
                   EXISTS(SELECT 1 FROM user_role r WHERE r.user_id = u.user_id) AS is_admin
            FROM user u
            WHERE 1 = 1' . $where . '
            ORDER BY u.user_id DESC
            LIMIT :limit OFFSET :offset';

    $stmt = app_db()->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    $now = (int)round(microtime(true) * 1000);
    foreach ($rows as &$row) {
        $row['rating_ptt'] = (float)$row['rating_ptt'];
        $row['frame'] = ptt_frame_of($row['rating_ptt']);

        $banUntil = 0;
        if (!empty($row['ban_flag'])) {
            $parts = explode(':', (string)$row['ban_flag']);
            $banUntil = isset($parts[1]) ? (int)$parts[1] : 0;
        }
        $row['is_banned'] = empty($row['password']) || $banUntil > $now;
        $row['is_admin'] = (int)$row['is_admin'] === 1;
    }
    unset($row);

    return $rows;
}

/* ============================ 创建账号 ============================ */

/**
 * 管理员创建账号。
 *
 * 与注册使用同一套 user_id / 好友码 / 初始角色规则，但：
 * - 不要求邮箱验证码，邮箱可以留空（留空后无法自助找回密码）
 * - 不修改当前管理员的登录状态
 * - 密码留空时自动生成，并在返回信息中给出一次
 *
 * @param array<string, mixed> $input name / password / email
 * @param callable(PDO, int): array|null $claimInvite 返回 [bool, ?string]
 * @return array{0: bool, 1: string} [是否成功, 提示信息]
 */
function admin_create_user(array $input, ?callable $claimInvite = null): array
{
    $name = trim((string)($input['name'] ?? ''));
    $password = (string)($input['password'] ?? '');
    $email = trim((string)($input['email'] ?? ''));

    $nameLen = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
    if ($nameLen < 3 || $nameLen > 16) {
        return [false, '用户名长度需为 3-16 个字符'];
    }

    $generatedPassword = false;
    if ($password === '') {
        $password = ban_random_password();
        $generatedPassword = true;
    } else {
        $pwdLen = password_length($password);
        if ($pwdLen < 8 || $pwdLen > 32) {
            return [false, '密码长度需为 8-32 个字符'];
        }
    }

    if ($email !== '') {
        $emailError = validate_email_address($email);
        if ($emailError !== null) {
            return [false, $emailError];
        }
    }

    $defaultMemories = (int)(app_config()['default_memories'] ?? 0);

    $db = app_db();
    $locked = false;

    try {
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

        if ($email !== '') {
            $stmt = $db->prepare('SELECT 1 FROM user WHERE email = :email');
            $stmt->execute([':email' => $email]);
            if ($stmt->fetch()) {
                $db->rollBack();
                return [false, '该邮箱已被注册'];
            }
        }

        $userCode = user_generate_code($db);
        if ($userCode === null) {
            $db->rollBack();
            return [false, '暂时无法生成好友码，请稍后重试'];
        }

        $maxId = (int)$db->query('SELECT MAX(user_id) FROM user')->fetchColumn();
        $userId = $maxId > 0 ? $maxId + 1 : 2000001;

        user_insert_new_account($db, $userId, $name, $password, $email, $userCode, $defaultMemories);

        if ($claimInvite !== null) {
            [$ok, $err] = $claimInvite($db, $userId);
            if (!$ok) {
                $db->rollBack();
                return [false, (string)($err ?? '邀请码无效')];
            }
        }

        $db->commit();

        $message = '已创建用户「' . $name . '」（UID ' . $userId . '，好友码 ' . $userCode . '）';
        if ($generatedPassword) {
            $message .= '，初始密码：' . $password;
        }
        return [true, $message];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '创建失败，请稍后重试'];
    } finally {
        if ($locked) {
            user_release_registration_lock($db);
        }
    }
}

/* ============================ 删除账号 ============================ */

/**
 * 删除一个账号：主库所有关联表 + 日志库 + 释放邀请码。
 *
 * @param string $identifier user_id / 用户名 / 好友码
 * @return array{0: bool, 1: string}
 */
function admin_delete_user(string $identifier): array
{
    $identifier = trim($identifier);
    if ($identifier === '') {
        return [false, '请输入要删除的 user_id / 用户名 / 好友码'];
    }

    $db = app_db();

    if (ctype_digit($identifier)) {
        $stmt = $db->prepare('SELECT user_id FROM user WHERE user_id = :id');
        $stmt->execute([':id' => (int)$identifier]);
    } else {
        // MySQL 原生预处理不允许同名占位符出现两次，拆成两个参数
        $stmt = $db->prepare(
            'SELECT user_id FROM user WHERE name = :name OR user_code = :user_code'
        );
        $stmt->execute([':name' => $identifier, ':user_code' => $identifier]);
    }

    $row = $stmt->fetch();
    if ($row === false) {
        return [false, '该用户不存在'];
    }

    $userId = (int)$row['user_id'];

    $me = current_user();
    if ($me !== null && (int)$me['user_id'] === $userId) {
        return [false, '不能删除当前登录的管理员账号'];
    }

    try {
        $db->beginTransaction();

        $existingTables = $db->query(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()"
        )->fetchAll(PDO::FETCH_COLUMN);

        $mainTables = [
            'user', 'login', 'best_score', 'user_char', 'user_char_full',
            'recent30', 'user_world', 'songplay_token', 'user_item',
            'user_save', 'user_present', 'user_redeem', 'user_course',
            'user_mission', 'user_kvdata', 'user_role', 'api_login',
            'web_notification_read', 'web_password_reset',
            'web_ban_record', 'web_ban_appeal',
        ];

        foreach ($mainTables as $table) {
            if (!in_array($table, $existingTables, true)) {
                continue;
            }
            $stmt = $db->prepare('DELETE FROM `' . $table . '` WHERE user_id = :id');
            $stmt->execute([':id' => $userId]);
        }

        if (in_array('friend', $existingTables, true)) {
            // MySQL 原生预处理不允许同名占位符出现两次，拆成两个参数
            $stmt = $db->prepare(
                'DELETE FROM friend WHERE user_id_me = :me OR user_id_other = :other'
            );
            $stmt->execute([':me' => $userId, ':other' => $userId]);
        }

        if (in_array('invite_code', $existingTables, true)) {
            $stmt = $db->prepare(
                'UPDATE invite_code SET used_by = NULL, used_at = NULL WHERE used_by = :id'
            );
            $stmt->execute([':id' => $userId]);
        }

        if (in_array('web_notification', $existingTables, true)) {
            $stmt = $db->prepare(
                'UPDATE web_notification SET created_by = NULL WHERE created_by = :id'
            );
            $stmt->execute([':id' => $userId]);
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '删除失败：' . $e->getMessage()];
    }

    $logPdo = app_log_db();
    if ($logPdo !== null) {
        foreach (['log_user_score', 'log_user_rating', 'log_user_rating_history'] as $table) {
            try {
                $stmt = $logPdo->prepare('DELETE FROM ' . $table . ' WHERE user_id = :id');
                $stmt->execute([':id' => $userId]);
            } catch (Throwable $e) {
                // 日志库缺表时忽略
            }
        }
    }

    return [true, '账号（user_id=' . $userId . '）及其全部数据已删除'];
}

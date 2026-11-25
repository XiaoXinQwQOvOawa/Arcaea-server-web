<?php
declare(strict_types=1);

/**
 * 管理后台数据层
 */

require_once __DIR__ . '/bootstrap.php';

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

<?php
declare(strict_types=1);

/**
 * 网站通知（管理员公告）
 *
 * web_notification        管理员发布的通知
 * web_notification_read   每个用户已读记录
 *
 * 通知只在网站右上角展示，不影响游戏内通知。
 */

require_once __DIR__ . '/bootstrap.php';

function notification_table_init(): void
{
    // 表结构由 Python 服务端统一创建（database/init/tables.sql）
}

/**
 * 某个用户可见的通知列表（含已读状态）。
 *
 * @return list<array<string, mixed>>
 */
function notification_list_for_user(int $userId, int $limit = 10): array
{
    try {
        notification_table_init();

        $stmt = app_db()->prepare(
            'SELECT n.id, n.title, n.body, n.created_at,
                    CASE WHEN r.user_id IS NULL THEN 0 ELSE 1 END AS is_read
             FROM web_notification n
             LEFT JOIN web_notification_read r
                    ON r.notification_id = n.id AND r.user_id = :user_id
             WHERE n.is_active = 1
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT :limit'
        );
        $stmt->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function notification_unread_count(int $userId): int
{
    try {
        notification_table_init();

        $stmt = app_db()->prepare(
            'SELECT COUNT(*)
             FROM web_notification n
             LEFT JOIN web_notification_read r
                    ON r.notification_id = n.id AND r.user_id = :user_id
             WHERE n.is_active = 1 AND r.user_id IS NULL'
        );
        $stmt->execute([':user_id' => $userId]);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** 标记通知为已读；$notificationId 为 null 时标记全部 */
function notification_mark_read(int $userId, ?int $notificationId = null): int
{
    try {
        notification_table_init();
        $now = (int)round(microtime(true) * 1000);

        if ($notificationId !== null) {
            $stmt = app_db()->prepare(
                'INSERT IGNORE INTO web_notification_read (notification_id, user_id, read_at)
                 SELECT id, :user_id, :read_at FROM web_notification
                 WHERE id = :id AND is_active = 1'
            );
            $stmt->execute([
                ':user_id' => $userId,
                ':read_at' => $now,
                ':id'      => $notificationId,
            ]);
        } else {
            $stmt = app_db()->prepare(
                'INSERT IGNORE INTO web_notification_read (notification_id, user_id, read_at)
                 SELECT id, :user_id, :read_at FROM web_notification WHERE is_active = 1'
            );
            $stmt->execute([':user_id' => $userId, ':read_at' => $now]);
        }

        return $stmt->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * 发布通知。
 *
 * @return array{0: bool, 1: string} [是否成功, 提示信息]
 */
function notification_create(string $title, string $body, int $createdBy): array
{
    $title = trim($title);
    $body = trim($body);

    $titleLen = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
    $bodyLen = function_exists('mb_strlen') ? mb_strlen($body) : strlen($body);

    if ($titleLen < 1 || $titleLen > 60) {
        return [false, '通知标题需为 1-60 个字符'];
    }
    if ($bodyLen < 1 || $bodyLen > 1000) {
        return [false, '通知内容需为 1-1000 个字符'];
    }

    try {
        notification_table_init();
        app_db()->prepare(
            'INSERT INTO web_notification (title, body, created_by, created_at, is_active)
             VALUES (:title, :body, :created_by, :created_at, 1)'
        )->execute([
            ':title'      => $title,
            ':body'       => $body,
            ':created_by' => $createdBy,
            ':created_at' => (int)round(microtime(true) * 1000),
        ]);
    } catch (Throwable $e) {
        return [false, '通知发布失败，请稍后重试'];
    }

    return [true, '通知已发布'];
}

/** 删除通知及其已读记录 */
function notification_delete(int $notificationId): bool
{
    try {
        notification_table_init();
        $db = app_db();
        $db->beginTransaction();
        $db->prepare('DELETE FROM web_notification_read WHERE notification_id = :id')
            ->execute([':id' => $notificationId]);
        $db->prepare('DELETE FROM web_notification WHERE id = :id')
            ->execute([':id' => $notificationId]);
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

/** 启用 / 停用通知 */
function notification_set_active(int $notificationId, bool $active): bool
{
    try {
        notification_table_init();
        $stmt = app_db()->prepare('UPDATE web_notification SET is_active = :active WHERE id = :id');
        $stmt->execute([':active' => $active ? 1 : 0, ':id' => $notificationId]);
        return $stmt->rowCount() === 1;
    } catch (Throwable $e) {
        return false;
    }
}

function notification_admin_count(): int
{
    try {
        notification_table_init();
        return (int)app_db()->query('SELECT COUNT(*) FROM web_notification')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

function notification_active_count(): int
{
    try {
        notification_table_init();
        return (int)app_db()->query('SELECT COUNT(*) FROM web_notification WHERE is_active = 1')->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** @return list<array<string, mixed>> */
function notification_admin_list(int $limit = 20, int $offset = 0): array
{
    try {
        notification_table_init();

        $stmt = app_db()->prepare(
            'SELECT n.id, n.title, n.body, n.created_by, n.created_at, n.is_active,
                    u.name AS creator_name,
                    (SELECT COUNT(*) FROM web_notification_read r
                     WHERE r.notification_id = n.id) AS read_count
             FROM web_notification n
             LEFT JOIN user u ON u.user_id = n.created_by
             ORDER BY n.created_at DESC, n.id DESC
             LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

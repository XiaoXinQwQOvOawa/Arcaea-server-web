<?php
declare(strict_types=1);

/**
 * AJAX 接口：标记网站通知为已读
 *
 * POST csrf=...&id=<可选通知 ID>
 * 响应：{"ok": true, "unread": 0}
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification.php';

header('Content-Type: application/json; charset=utf-8');

function notify_json_out(bool $ok, string $message, array $extra = []): never
{
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    notify_json_out(false, '请求方式错误');
}

$user = current_user();
if ($user === null) {
    http_response_code(401);
    notify_json_out(false, '请先登录');
}

if (!csrf_check()) {
    http_response_code(403);
    notify_json_out(false, '会话已过期，请刷新页面后重试');
}

$id = isset($_POST['id']) && is_numeric($_POST['id']) ? (int)$_POST['id'] : null;
notification_mark_read((int)$user['user_id'], $id);

notify_json_out(true, '已标记为已读', [
    'unread' => notification_unread_count((int)$user['user_id']),
]);

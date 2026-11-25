<?php
declare(strict_types=1);

/**
 * AJAX 接口：导入官服 st3 / un 数据到当前用户的 user_save
 *
 * 原始文件只在浏览器本地解析，本接口只接收解析后的 JSON。
 * POST JSON: {csrf, action: preview|commit, scores: [], clearlamps: [], unlocklist: [], overwrite: []}
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/import_save.php';

header('Content-Type: application/json; charset=utf-8');

function import_json_out(bool $ok, string $message, array $extra = [], int $status = 200): never
{
    http_response_code($status);
    echo json_encode(array_merge(['ok' => $ok, 'message' => $message], $extra), JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    import_json_out(false, '请求方式错误', [], 405);
}

$user = current_user();
if ($user === null) {
    import_json_out(false, '请先登录', [], 401);
}

$raw = file_get_contents('php://input');
if ($raw === false || $raw === '') {
    import_json_out(false, '请求内容为空', [], 400);
}
if (strlen($raw) > 20 * 1024 * 1024) {
    import_json_out(false, '提交的数据过大', [], 413);
}

$payload = json_decode($raw, true);
if (!is_array($payload)) {
    import_json_out(false, '请求数据格式错误', [], 400);
}

$csrf = (string)($payload['csrf'] ?? '');
if (!hash_equals(csrf_token(), $csrf)) {
    import_json_out(false, '会话已过期，请刷新页面后重试', [], 403);
}

$action = (string)($payload['action'] ?? '');
$userId = (int)$user['user_id'];

try {
    if ($action === 'preview') {
        $result = import_save_preview($userId, $payload);
        import_json_out(true, '冲突检查完成', $result);
    }

    if ($action === 'commit') {
        $result = import_save_commit($userId, $payload);

        // 导入提交完成后统一执行「云存档同步到成绩」
        require_once __DIR__ . '/../includes/admin_players.php';
        $result['sync'] = admin_sync_user_saves($userId);

        import_json_out(true, '导入完成', $result);
    }

    import_json_out(false, '未知操作', [], 400);
} catch (ImportSaveException $e) {
    import_json_out(false, $e->getMessage(), [], 400);
} catch (Throwable $e) {
    error_log('import_save failed: ' . $e->getMessage());
    import_json_out(false, '服务器处理失败，请稍后重试', [], 500);
}

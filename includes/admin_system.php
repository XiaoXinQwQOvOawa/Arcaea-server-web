<?php
declare(strict_types=1);

/**
 * 管理后台 · 系统工具
 *
 * 缓存刷新请求写入与 Python 服务共用的 MySQL config 表。
 * Python 服务读取标记后执行原有刷新逻辑，不再调用游戏 HTTP API。
 */

require_once __DIR__ . '/bootstrap.php';

const ADMIN_CACHE_REFRESH_IDS = [
    'songhash' => 'admin_cache_refresh_songhash',
    'bundle'   => 'admin_cache_refresh_bundle',
    'worldmap' => 'admin_cache_refresh_worldmap',
];

/**
 * 把缓存刷新请求直接写入数据库。
 *
 * @param string $task songhash | bundle | worldmap
 * @return array{0: bool, 1: string}
 */
function admin_queue_cache_refresh(string $task): array
{
    $configId = ADMIN_CACHE_REFRESH_IDS[$task] ?? null;
    if ($configId === null) {
        return [false, '未知的刷新任务'];
    }

    try {
        $stmt = app_db()->prepare(
            'REPLACE INTO config (id, value) VALUES (:id, :value)'
        );
        $stmt->execute([
            ':id'    => $configId,
            ':value' => sprintf('%.6F:%s', microtime(true), bin2hex(random_bytes(6))),
        ]);
    } catch (Throwable $e) {
        return [false, '写入数据库失败：' . $e->getMessage()];
    }

    return [true, '刷新请求已写入数据库，将在后续游戏请求前生效'];
}

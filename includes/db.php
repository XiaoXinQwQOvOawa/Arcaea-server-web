<?php
declare(strict_types=1);

/**
 * MySQL 8.0 数据库连接（PDO）
 *
 * 与 Python 服务端共用同一个数据库：
 * - 主表沿用原名
 * - 日志表使用 log_ 前缀
 * - 删除归档表使用 deleted_ 前缀
 *
 * 数据库和表结构由 Python 服务端启动时自动创建，PHP 端只负责连接。
 */

function app_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = app_config();
    $db = is_array($config['db'] ?? null) ? $config['db'] : [];

    $host = trim((string)($db['host'] ?? '127.0.0.1')) ?: '127.0.0.1';
    $port = (int)($db['port'] ?? 3306) ?: 3306;
    $database = trim((string)($db['database'] ?? ''));
    $user = (string)($db['user'] ?? '');
    $password = (string)($db['password'] ?? '');
    $charset = trim((string)($db['charset'] ?? 'utf8mb4')) ?: 'utf8mb4';
    $socket = trim((string)($db['socket'] ?? ''));

    if ($database === '') {
        throw new RuntimeException(
            '未配置 MySQL 数据库：请在 public/config.php 的 db.database 中填写数据库名。'
        );
    }

    if ($socket !== '') {
        $dsn = 'mysql:unix_socket=' . $socket . ';dbname=' . $database . ';charset=' . $charset;
    } else {
        $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';charset=' . $charset;
    }

    $pdo = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        // 使用真正的预处理语句，LIMIT 等占位符行为与 MySQL 一致
        PDO::ATTR_EMULATE_PREPARES   => false,
        // UPDATE 的 rowCount() 返回匹配行数，保持与 SQLite 时代一致的判断逻辑
        PDO::MYSQL_ATTR_FOUND_ROWS   => true,
    ]);

    return $pdo;
}

/**
 * 日志库连接。
 *
 * 迁移到 MySQL 后日志表与主库在同一个数据库中（log_ 前缀），
 * 因此直接复用主连接。保留该函数是为了兼容现有调用方。
 */
function app_log_db(): ?PDO
{
    try {
        return app_db();
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * 读取某个用户的 PTT 历史，按时间正序返回 [[毫秒时间戳, PTT], ...]。
 */
function load_ptt_history(int $userId, int $limit = 20000): array
{
    $logPdo = app_log_db();
    if ($logPdo === null) {
        return [];
    }

    try {
        $stmt = $logPdo->prepare(
            'SELECT time, rating_ptt FROM log_user_rating_history
             WHERE user_id = :id ORDER BY id DESC LIMIT :limit'
        );
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $history = [];
        foreach ($stmt->fetchAll() as $row) {
            $ts = (int)$row['time'];
            $value = (float)$row['rating_ptt'];
            if ($ts > 0 && is_finite($value)) {
                $history[] = [$ts, $value];
            }
        }

        return array_reverse($history);
    } catch (Throwable $e) {
        return [];
    }
}

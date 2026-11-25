<?php
declare(strict_types=1);

/**
 * 邀请码
 *
 * 邀请码表 invite_code 已写入游戏数据库 schema（database/init/tables.sql），
 * 由 Python 服务端统一创建。
 * 注册时在同一个事务内校验并占用邀请码。
 */

require_once __DIR__ . '/bootstrap.php';

/* ============================ 表 ============================ */

function invite_table_init(): void
{
    // 表结构由 Python 服务端统一创建（database/init/tables.sql）
}

/* ============================ 生成 / 删除 ============================ */

/** 生成单个邀请码：12 位大写字母数字（去掉易混淆字符 0/O/1/I） */
function invite_generate_one(): string
{
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $max = strlen($chars) - 1;
    $code = '';
    for ($i = 0; $i < 12; $i++) {
        $code .= $chars[random_int(0, $max)];
    }
    return $code;
}

/**
 * 批量生成邀请码。
 *
 * @return array{0: bool, 1: ?string} [是否成功, 提示信息]
 */
function invite_batch_generate(int $count, int $createdBy, string $note = ''): array
{
    if ($count < 1 || $count > 500) {
        return [false, '生成数量需在 1-500 之间'];
    }

    $note = trim($note);
    $noteLen = function_exists('mb_strlen') ? mb_strlen($note, 'UTF-8') : strlen($note);
    if ($noteLen > 50) {
        $note = function_exists('mb_substr')
            ? mb_substr($note, 0, 50, 'UTF-8')
            : substr($note, 0, 50);
    }

    invite_table_init();

    $db = app_db();
    $now = (int)round(microtime(true) * 1000);

    try {
        $db->beginTransaction();
        $stmt = $db->prepare(
            'INSERT IGNORE INTO invite_code (code, created_at, created_by, used_by, used_at, note)
             VALUES (:code, :created_at, :created_by, NULL, NULL, :note)'
        );

        $created = 0;
        $attempts = 0;
        while ($created < $count && $attempts < $count * 20 + 50) {
            $attempts++;
            $stmt->execute([
                ':code'       => invite_generate_one(),
                ':created_at' => $now,
                ':created_by' => $createdBy,
                ':note'       => $note,
            ]);
            if ($stmt->rowCount() === 1) {
                $created++;
            }
        }

        $db->commit();
        if ($created === 0) {
            return [false, '生成失败，请重试'];
        }
        return [true, "成功生成 {$created} 个邀请码"];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '生成失败，请稍后重试'];
    }
}

/**
 * 删除邀请码（可多个 code，逗号分隔）。
 *
 * @return array{0: bool, 1: ?string}
 */
function invite_batch_delete(string $codesRaw): array
{
    $codes = array_values(array_filter(array_map('trim', explode(',', $codesRaw)), function ($c) {
        return $c !== '';
    }));
    if (!$codes) {
        return [false, '请填写要删除的邀请码'];
    }
    if (count($codes) > 500) {
        return [false, '一次最多删除 500 个邀请码'];
    }

    invite_table_init();

    $db = app_db();
    try {
        $db->beginTransaction();
        $stmt = $db->prepare('DELETE FROM invite_code WHERE code = :code');
        $deleted = 0;
        foreach ($codes as $c) {
            $stmt->execute([':code' => $c]);
            $deleted += $stmt->rowCount();
        }
        $db->commit();
        return [true, "已删除 {$deleted} 个邀请码"];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '删除失败，请稍后重试'];
    }
}

/* ============================ 查询 ============================ */

/** 邀请码列表（关联使用者用户名），支持状态筛选与分页。status: all / unused / used */
function invite_list(string $status = 'all', int $limit = -1, int $offset = 0): array
{
    invite_table_init();

    $sql = 'SELECT c.code, c.created_at, c.created_by, c.used_by, c.used_at, c.note,
                   u.name AS used_by_name
            FROM invite_code c
            LEFT JOIN user u ON u.user_id = c.used_by';

    if ($status === 'unused') {
        $sql .= ' WHERE c.used_by IS NULL';
    } elseif ($status === 'used') {
        $sql .= ' WHERE c.used_by IS NOT NULL';
    }

    $sql .= ' ORDER BY c.created_at DESC, c.code';

    if ($limit >= 0) {
        $sql .= ' LIMIT :limit OFFSET :offset';
    }

    $stmt = app_db()->prepare($sql);
    if ($limit >= 0) {
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    }
    $stmt->execute();

    return $stmt->fetchAll();
}

function invite_count(string $status = 'all'): int
{
    invite_table_init();

    $sql = 'SELECT COUNT(*) FROM invite_code';
    if ($status === 'unused') {
        $sql .= ' WHERE used_by IS NULL';
    } elseif ($status === 'used') {
        $sql .= ' WHERE used_by IS NOT NULL';
    }

    return (int)app_db()->query($sql)->fetchColumn();
}

/**
 * 校验并占用邀请码（在注册事务内调用，使用同一个 PDO）。
 * 返回 [true, null] 或 [false, 错误信息]。
 */
function invite_claim(PDO $db, string $code, int $newUserId): array
{
    invite_table_init();

    $stmt = $db->prepare('SELECT code, used_by FROM invite_code WHERE code = :code');
    $stmt->execute([':code' => $code]);
    $row = $stmt->fetch();

    if ($row === false) {
        return [false, '邀请码不存在'];
    }
    if ($row['used_by'] !== null) {
        return [false, '邀请码已被使用'];
    }

    $stmt = $db->prepare(
        'UPDATE invite_code SET used_by = :user_id, used_at = :used_at
         WHERE code = :code AND used_by IS NULL'
    );
    $stmt->execute([
        ':user_id' => $newUserId,
        ':used_at' => (int)round(microtime(true) * 1000),
        ':code'    => $code,
    ]);

    if ($stmt->rowCount() !== 1) {
        return [false, '邀请码已被占用，请刷新后重试'];
    }

    return [true, null];
}

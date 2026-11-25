<?php
declare(strict_types=1);

/**
 * 删除成绩（自助）
 *
 * 用户从自己的成绩列表中选中一条删除，服务器同步移除：
 * - best_score：排行榜 / 单曲最佳成绩
 * - user_save：云存档中的 scores 与 clearlamps 记录
 * - recent30：最近 30 条游玩记录
 * - user：当"最近游玩"字段指向该谱面时重置
 *
 * 删除完成后执行与「导入数据」提交时一致的云存档同步
 * （admin_sync_user_saves：把 user_save 覆盖回 best_score，并重算
 * PTT 与世界排名分），因此删完后的数据处理逻辑和导入时完全一致。
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/admin_players.php';

/* ============================ 工具 ============================ */

/**
 * 解析 user_save 中的 {"": [...]} 数据段。
 * 格式异常时返回 null（调用方跳过云存档修改，避免损坏存档）。
 *
 * @return list<array<string, mixed>>|null
 */
function delete_score_decode_section(?string $raw): ?array
{
    if ($raw === null || trim($raw) === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !array_key_exists('', $decoded) || !is_array($decoded[''])) {
        return null;
    }

    $list = [];
    foreach ($decoded[''] as $item) {
        if (is_array($item)) {
            $list[] = $item;
        }
    }
    return $list;
}

/** 与 import_save_json 相同的格式写回数据段 */
function delete_score_encode_section(array $list): string
{
    $json = json_encode(['' => array_values($list)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return $json === false ? '{"":[]}' : $json;
}

/**
 * 成绩时间格式化。游戏端游玩记录是秒级时间戳，部分导入的存档
 * 会把毫秒写进 time_played，这里统一识别后展示。
 */
function delete_score_format_time(int|string|null $value): string
{
    if ($value === null || (string)$value === '' || !is_numeric((string)$value)) {
        return '—';
    }

    $ts = (int)$value;
    if ($ts > 100000000000) {
        $ts = intdiv($ts, 1000); // 毫秒时间戳
    }
    if ($ts <= 0) {
        return '—';
    }

    return date('Y-m-d H:i', $ts);
}

/* ============================ 成绩列表 ============================ */

/**
 * 当前用户的全部成绩：合并 best_score（排行榜）与 user_save（云存档）。
 *
 * 云存档里有、但还没有同步到 best_score 的成绩（例如只在客户端游玩过）
 * 也会列出，这样删除时能一并从云存档移除。
 *
 * @return list<array<string, mixed>>
 */
function delete_score_user_list(int $userId): array
{
    $db = app_db();

    $best = [];
    try {
        $stmt = $db->prepare(
            'SELECT b.song_id, b.difficulty, b.score, b.clear_type, b.rating, b.time_played,
                    c.name AS song_name
             FROM best_score b
             LEFT JOIN chart c ON c.song_id = b.song_id
             WHERE b.user_id = :id'
        );
        $stmt->execute([':id' => $userId]);
        foreach ($stmt->fetchAll() as $row) {
            $best[(string)$row['song_id'] . '|' . (int)$row['difficulty']] = $row;
        }
    } catch (Throwable $e) {
        $best = [];
    }

    $saveScores = [];
    $lamps = [];
    try {
        $stmt = $db->prepare('SELECT scores_data, clearlamps_data FROM user_save WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $saveRow = $stmt->fetch();

        if ($saveRow !== false) {
            $scores = delete_score_decode_section((string)($saveRow['scores_data'] ?? ''));
            if ($scores !== null) {
                foreach ($scores as $item) {
                    $songId = trim((string)($item['song_id'] ?? ''));
                    $difficulty = (int)($item['difficulty'] ?? -1);
                    if ($songId === '' || $difficulty < 0 || $difficulty > 4) {
                        continue;
                    }
                    $saveScores[$songId . '|' . $difficulty] = $item;
                }
            }

            $lampList = delete_score_decode_section((string)($saveRow['clearlamps_data'] ?? ''));
            if ($lampList !== null) {
                foreach ($lampList as $item) {
                    $songId = trim((string)($item['song_id'] ?? ''));
                    $difficulty = (int)($item['difficulty'] ?? -1);
                    if ($songId === '' || $difficulty < 0 || $difficulty > 4) {
                        continue;
                    }
                    $lamps[$songId . '|' . $difficulty] = (int)($item['clear_type'] ?? 0);
                }
            }
        }
    } catch (Throwable $e) {
        $saveScores = [];
        $lamps = [];
    }

    $keys = array_unique(array_merge(array_keys($best), array_keys($saveScores)));
    $consts = admin_chart_consts();
    $bonus = admin_score_clear_bonus();

    $rows = [];
    foreach ($keys as $key) {
        $separator = strrpos($key, '|');
        if ($separator === false) {
            continue;
        }
        $songId = substr($key, 0, $separator);
        $difficulty = (int)substr($key, $separator + 1);

        $b = $best[$key] ?? null;
        $s = $saveScores[$key] ?? null;
        $lamp = $lamps[$key] ?? null;

        if ($b !== null) {
            $score = (int)$b['score'];
            $clear = (int)$b['clear_type'];
            $rating = (float)$b['rating'];
            $time = (int)$b['time_played'];
        } else {
            // 只在云存档中的成绩：按与云存档同步相同的公式计算展示用 rating
            $score = (int)($s['score'] ?? 0);
            $const = $consts[$songId][$difficulty] ?? -1;
            $defnum = $const > 0 ? $const / 10 : 0;
            $rating = max(0, admin_calc_rating($defnum, $score, $lamp ?? 0, $bonus));
            $clear = $lamp; // 没有记录通关状态时展示为 —
            $time = (int)($s['time_played'] ?? 0);
        }

        $songName = $b !== null ? trim((string)($b['song_name'] ?? '')) : '';

        $rows[] = [
            'song_id'     => $songId,
            'song_name'   => $songName,
            'difficulty'  => $difficulty,
            'score'       => $score,
            'clear_type'  => $clear,
            'rating'      => $rating,
            'time_played' => $time,
            'in_best'     => $b !== null,
            'in_save'     => $s !== null,
        ];
    }

    usort($rows, static function (array $a, array $b): int {
        return [$b['rating'], $b['time_played']] <=> [$a['rating'], $a['time_played']];
    });

    return $rows;
}

/* ============================ 删除 ============================ */

/**
 * 删除当前用户的一条成绩，并执行与导入完成时一致的云存档同步。
 *
 * @return array{ok: bool, message: string, info: array<string, mixed>}
 */
function delete_score_remove(int $userId, string $songId, int $difficulty): array
{
    $songId = trim($songId);
    $length = function_exists('mb_strlen') ? mb_strlen($songId) : strlen($songId);
    if ($songId === '' || $length > 200 || $difficulty < 0 || $difficulty > 4) {
        return ['ok' => false, 'message' => '成绩参数不合法', 'info' => []];
    }

    $db = app_db();
    $info = [
        'song_id'            => $songId,
        'difficulty'         => $difficulty,
        'best_deleted'       => 0,
        'recent_deleted'     => 0,
        'save_score_removed' => false,
        'save_lamp_removed'  => false,
        'recent_reset'       => false,
        'save_exists'        => false,
        'sync'               => null,
    ];

    try {
        $db->beginTransaction();

        /* 1. 云存档 user_save：移除该谱面的 scores 与 clearlamps 记录 */
        $stmt = $db->prepare('SELECT scores_data, clearlamps_data FROM user_save WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $saveRow = $stmt->fetch();
        $saveExists = $saveRow !== false;
        $info['save_exists'] = $saveExists;

        if ($saveExists) {
            $scores = delete_score_decode_section((string)($saveRow['scores_data'] ?? ''));
            if ($scores !== null) {
                $kept = array_values(array_filter($scores, static function (array $item) use ($songId, $difficulty): bool {
                    return !(trim((string)($item['song_id'] ?? '')) === $songId
                        && (int)($item['difficulty'] ?? -1) === $difficulty);
                }));
                if (count($kept) !== count($scores)) {
                    $db->prepare('UPDATE user_save SET scores_data = :data WHERE user_id = :id')
                        ->execute([':data' => delete_score_encode_section($kept), ':id' => $userId]);
                    $info['save_score_removed'] = true;
                }
            }

            // Clear 记录一并移除，否则客户端同步云存档后仍会显示通关标志
            $lamps = delete_score_decode_section((string)($saveRow['clearlamps_data'] ?? ''));
            if ($lamps !== null) {
                $keptLamps = array_values(array_filter($lamps, static function (array $item) use ($songId, $difficulty): bool {
                    return !(trim((string)($item['song_id'] ?? '')) === $songId
                        && (int)($item['difficulty'] ?? -1) === $difficulty);
                }));
                if (count($keptLamps) !== count($lamps)) {
                    $db->prepare('UPDATE user_save SET clearlamps_data = :data WHERE user_id = :id')
                        ->execute([':data' => delete_score_encode_section($keptLamps), ':id' => $userId]);
                    $info['save_lamp_removed'] = true;
                }
            }
        }

        /* 2. best_score：排行榜 / 单曲最佳 */
        $stmt = $db->prepare('DELETE FROM best_score WHERE user_id = :uid AND song_id = :sid AND difficulty = :diff');
        $stmt->execute([':uid' => $userId, ':sid' => $songId, ':diff' => $difficulty]);
        $info['best_deleted'] = $stmt->rowCount();

        /* 3. recent30：最近游玩记录 */
        $stmt = $db->prepare('DELETE FROM recent30 WHERE user_id = :uid AND song_id = :sid AND difficulty = :diff');
        $stmt->execute([':uid' => $userId, ':sid' => $songId, ':diff' => $difficulty]);
        $info['recent_deleted'] = $stmt->rowCount();

        /* 4. 「最近游玩」展示字段指向该谱面时重置 */
        $stmt = $db->prepare('SELECT song_id, difficulty FROM user WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $userRow = $stmt->fetch();
        if ($userRow !== false
            && (string)$userRow['song_id'] === $songId
            && (int)$userRow['difficulty'] === $difficulty) {
            $db->prepare(
                "UPDATE user SET song_id = '', difficulty = 0, score = 0, shiny_perfect_count = 0,
                        perfect_count = 0, near_count = 0, miss_count = 0, health = 0, modifier = 0,
                        clear_type = 0, rating = 0, time_played = 0
                 WHERE user_id = :id"
            )->execute([':id' => $userId]);
            $info['recent_reset'] = true;
        }

        if (!$info['save_score_removed'] && $info['best_deleted'] === 0 && $info['recent_deleted'] === 0) {
            $db->rollBack();
            return ['ok' => false, 'message' => '没有找到这条成绩，可能已被删除', 'info' => $info];
        }

        $db->commit();
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        error_log('delete_score_remove failed: ' . $e->getMessage());
        return ['ok' => false, 'message' => '删除失败，请稍后重试', 'info' => $info];
    }

    /* 5. 与「导入数据」提交后一致：云存档同步到成绩，重算 PTT 与世界排名分 */
    try {
        if ($saveExists) {
            $info['sync'] = admin_sync_user_saves($userId);
        } else {
            // 没有云存档时 admin_sync_user_saves 不会重算，这里直接重算
            admin_update_user_ptt($userId);
            admin_update_user_world_rank_score($userId);
        }
    } catch (Throwable $e) {
        error_log('delete_score sync failed: ' . $e->getMessage());
    }

    return ['ok' => true, 'message' => '成绩已删除', 'info' => $info];
}

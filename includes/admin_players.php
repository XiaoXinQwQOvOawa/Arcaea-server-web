<?php
declare(strict_types=1);

/**
 * 管理后台 · 玩家 / 成绩 / 云存档工具
 *
 * 由旧版 Flask web 管理页迁移而来。所有函数都直接读写主数据库。
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/auth.php';

/* ============================ 基础查询 ============================ */

function admin_user_find(string $name, string $code): ?array
{
    $name = trim($name);
    $code = trim($code);
    if ($name === '' && $code === '') {
        return null;
    }

    try {
        if ($code !== '') {
            $stmt = app_db()->prepare('SELECT * FROM user WHERE user_code = :code LIMIT 1');
            $stmt->execute([':code' => $code]);
        } else {
            $stmt = app_db()->prepare('SELECT * FROM user WHERE name = :name LIMIT 1');
            $stmt->execute([':name' => $name]);
        }
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

function admin_user_by_id(int $userId): ?array
{
    try {
        $stmt = app_db()->prepare('SELECT * FROM user WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        return null;
    }
}

/** @return list<array<string, mixed>> */
function admin_user_scores(int $userId, ?int $limit = null): array
{
    try {
        $sql = 'SELECT * FROM best_score WHERE user_id = :id ORDER BY rating DESC, time_played DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT :limit';
        }
        $stmt = app_db()->prepare($sql);
        $stmt->bindValue(':id', $userId, PDO::PARAM_INT);
        if ($limit !== null) {
            $stmt->bindValue(':limit', max(0, $limit), PDO::PARAM_INT);
        }
        $stmt->execute();

        $rows = $stmt->fetchAll();
        $rank = 0;
        foreach ($rows as &$row) {
            $rank++;
            $row['rank'] = $rank;
            foreach (['difficulty', 'score', 'shiny_perfect_count', 'perfect_count', 'near_count',
                         'miss_count', 'health', 'modifier', 'time_played', 'best_clear_type',
                         'clear_type'] as $key) {
                $row[$key] = (int)($row[$key] ?? 0);
            }
            $row['rating'] = (float)($row['rating'] ?? 0);
            $row['score_v2'] = (float)($row['score_v2'] ?? 0);
        }
        unset($row);

        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return list<array<string, mixed>> */
function admin_user_recent30(int $userId): array
{
    try {
        $stmt = app_db()->prepare(
            "SELECT * FROM recent30
             WHERE user_id = :id AND song_id != ''
             ORDER BY time_played DESC"
        );
        $stmt->execute([':id' => $userId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['difficulty'] = (int)($row['difficulty'] ?? 0);
            $row['score'] = (int)($row['score'] ?? 0);
            $row['time_played'] = (int)($row['time_played'] ?? 0);
            $row['rating'] = (float)($row['rating'] ?? 0);
            $row['clear_type'] = (int)($row['clear_type'] ?? 0);
        }
        unset($row);

        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * 单个玩家的 PTT 详情（与旧版 web 的 singleplayerptt 一致）。
 *
 * @return array{best: list<array>, recent: list<array>, best_ptt: float, recent_ptt: float}
 */
function admin_user_ptt_details(array $user): array
{
    $userId = (int)$user['user_id'];
    $best = admin_user_scores($userId, 30);

    $bestSum = 0.0;
    foreach ($best as $score) {
        $bestSum += (float)$score['rating'];
    }
    $bestPtt = $bestSum / 30;

    $recent = admin_user_recent30($userId);
    $maxBySong = [];
    foreach ($recent as $score) {
        $key = $score['song_id'] . '|' . $score['difficulty'];
        $rating = (float)$score['rating'];
        if (!isset($maxBySong[$key]) || $maxBySong[$key] < $rating) {
            $maxBySong[$key] = $rating;
        }
    }
    $values = array_values($maxBySong);
    rsort($values, SORT_NUMERIC);
    $recentPtt = array_sum(array_slice($values, 0, 10)) / 10;

    return [
        'best'       => $best,
        'recent'     => $recent,
        'best_ptt'   => $bestPtt,
        'recent_ptt' => $recentPtt,
    ];
}

function admin_players_count(string $search = ''): int
{
    try {
        $sql = 'SELECT COUNT(*) FROM user';
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $sql .= ' WHERE name LIKE :q OR user_code LIKE :q';
            $params[':q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        }
        $stmt = app_db()->prepare($sql);
        $stmt->execute($params);
        return (int)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/** @return list<array<string, mixed>> */
function admin_players_list(string $search = '', int $limit = 30, int $offset = 0): array
{
    try {
        $sql = 'SELECT user_id, name, user_code, join_date, rating_ptt, ticket, ban_flag, password,
                       song_id, difficulty, score, shiny_perfect_count, perfect_count,
                       near_count, miss_count, time_played, clear_type, rating
                FROM user';
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $sql .= ' WHERE name LIKE :q OR user_code LIKE :q';
            $params[':q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        }
        $sql .= ' ORDER BY rating_ptt DESC, user_id ASC LIMIT :limit OFFSET :offset';

        $stmt = app_db()->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
        $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) {
            $row['rating_ptt'] = (float)($row['rating_ptt'] ?? 0);
            $row['ticket'] = (int)($row['ticket'] ?? 0);
            $row['difficulty'] = (int)($row['difficulty'] ?? 0);
            $row['score'] = (int)($row['score'] ?? 0);
            $row['clear_type'] = (int)($row['clear_type'] ?? 0);
            $row['rating'] = (float)($row['rating'] ?? 0);
            $row['ban_message'] = user_ban_message($row);
        }
        unset($row);

        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/* ============================ 玩家修改 ============================ */

function admin_update_user_memories(?int $userId, int $ticket): int
{
    $db = app_db();
    if ($userId === null) {
        $stmt = $db->prepare('UPDATE user SET ticket = :ticket');
        $stmt->execute([':ticket' => $ticket]);
        return $stmt->rowCount();
    }

    $stmt = $db->prepare('UPDATE user SET ticket = :ticket WHERE user_id = :id');
    $stmt->execute([':ticket' => $ticket, ':id' => $userId]);
    return $stmt->rowCount();
}

function admin_update_user_password(int $userId, string $password): bool
{
    try {
        $db = app_db();
        $db->beginTransaction();
        $db->prepare('UPDATE user SET password = :password WHERE user_id = :id')
            ->execute([':password' => hash_password($password), ':id' => $userId]);
        // 修改密码后让游戏端已有 token 失效
        try {
            $db->prepare('DELETE FROM login WHERE user_id = :id')->execute([':id' => $userId]);
        } catch (Throwable $e) {
            // login 表缺失时忽略
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

function admin_ban_user(int $userId): bool
{
    try {
        $db = app_db();
        $db->beginTransaction();
        $db->prepare("UPDATE user SET password = '' WHERE user_id = :id")->execute([':id' => $userId]);
        try {
            $db->prepare('DELETE FROM login WHERE user_id = :id')->execute([':id' => $userId]);
        } catch (Throwable $e) {
            // 忽略
        }
        $db->commit();
        return true;
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return false;
    }
}

/** 解锁 / 封锁用户的单曲与曲包（userId 为 null 表示全部用户） */
function admin_set_user_items(?int $userId, bool $unlock): int
{
    try {
        $db = app_db();
        if ($unlock) {
            if ($userId === null) {
                $sql = "INSERT IGNORE INTO user_item (user_id, item_id, type, amount)
                        SELECT u.user_id, i.item_id, i.type, 1
                        FROM user u CROSS JOIN item i
                        WHERE i.type IN ('single', 'pack')";
                return $db->exec($sql);
            }

            $stmt = $db->prepare(
                "INSERT IGNORE INTO user_item (user_id, item_id, type, amount)
                 SELECT :id, item_id, type, 1 FROM item WHERE type IN ('single', 'pack')"
            );
            $stmt->execute([':id' => $userId]);
            return $stmt->rowCount();
        }

        if ($userId === null) {
            return $db->exec("DELETE FROM user_item WHERE type IN ('single', 'pack')");
        }
        $stmt = $db->prepare("DELETE FROM user_item WHERE user_id = :id AND type IN ('single', 'pack')");
        $stmt->execute([':id' => $userId]);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/** 删除某个用户的 best_score / recent30，并归档到同库 deleted_ 表 */
function admin_delete_user_scores(int $userId): array
{
    $db = app_db();
    $archived = false;

    try {
        $db->beginTransaction();

        // 归档表与主表在同一个数据库中，列顺序一致
        $db->prepare('INSERT INTO deleted_best_score SELECT * FROM best_score WHERE user_id = :id')
            ->execute([':id' => $userId]);
        $db->prepare('INSERT INTO deleted_recent30 SELECT * FROM recent30 WHERE user_id = :id')
            ->execute([':id' => $userId]);
        $archived = true;

        $db->prepare(
            "UPDATE user SET rating_ptt = 0, song_id = '', difficulty = 0, score = 0,
                    shiny_perfect_count = 0, perfect_count = 0, near_count = 0, miss_count = 0,
                    health = 0, time_played = 0, rating = 0, world_rank_score = 0
             WHERE user_id = :id"
        )->execute([':id' => $userId]);

        $db->prepare('DELETE FROM best_score WHERE user_id = :id')->execute([':id' => $userId]);
        $db->prepare('DELETE FROM recent30 WHERE user_id = :id')->execute([':id' => $userId]);

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return [false, false];
    }

    return [true, $archived];
}

/** 按歌曲 / 难度 / 玩家删除 best_score（至少一个条件） */
function admin_delete_scores(?string $songId, ?int $difficulty, ?int $userId): int
{
    $where = [];
    $params = [];
    if ($songId !== null && $songId !== '') {
        $where[] = 'song_id = :song_id';
        $params[':song_id'] = $songId;
    }
    if ($difficulty !== null && $difficulty >= 0) {
        $where[] = 'difficulty = :difficulty';
        $params[':difficulty'] = $difficulty;
    }
    if ($userId !== null) {
        $where[] = 'user_id = :user_id';
        $params[':user_id'] = $userId;
    }
    if ($where === []) {
        return 0;
    }

    try {
        $stmt = app_db()->prepare('DELETE FROM best_score WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return $stmt->rowCount();
    } catch (Throwable $e) {
        return 0;
    }
}

/* ============================ 评分计算 ============================ */

function admin_score_clear_bonus(): float
{
    return (float)(app_config()['score_clear_bonus'] ?? 0.2);
}

function admin_calc_rating(float $defnum, int $score, int $clearType, float $clearBonus): float
{
    if ($defnum <= 0) {
        return -1.0;
    }

    if ($score >= 10000000) {
        $ptt = $defnum + 2;
    } elseif ($score < 9800000) {
        $ptt = max($defnum + ($score - 9500000) / 300000, 0);
    } else {
        $ptt = $defnum + 1 + ($score - 9800000) / 200000;
    }

    if ($clearBonus > 0 && $clearType !== 0) {
        $ptt += $clearBonus;
    }

    return $ptt;
}

function admin_calc_score_v2(float $defnum, int $shiny, int $perfect, int $near, int $miss): float
{
    if ($defnum <= 0) {
        return 0.0;
    }

    $all = $perfect + $near + $miss;
    if ($all === 0) {
        return 0.0;
    }

    $shinyRatio = $shiny / $all;
    $scoreRatio = ($perfect + $near / 2) / $all + $shiny / 10000000;
    $accRating = max(0, min($shinyRatio - 0.9, 0.095)) / 9.5 * 25;
    $scoreRating = max(0, min($scoreRatio - 0.99, 0.01)) * 75;

    return $defnum * ($accRating + $scoreRating);
}

/** @return array<string, list<int>> song_id => [pst, prs, ftr, byd, etr] (const * 10) */
function admin_chart_consts(): array
{
    $map = [];
    try {
        foreach (app_db()->query('SELECT song_id, rating_pst, rating_prs, rating_ftr, rating_byn, rating_etr FROM chart') as $row) {
            $map[(string)$row['song_id']] = [
                (int)($row['rating_pst'] ?? -1),
                (int)($row['rating_prs'] ?? -1),
                (int)($row['rating_ftr'] ?? -1),
                (int)($row['rating_byn'] ?? -1),
                (int)($row['rating_etr'] ?? -1),
            ];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $map;
}

/**
 * 刷新所有成绩的 rating / score_v2，以及 recent30 的 rating。
 *
 * @return array{scores: int, recent: int}
 */
function admin_refresh_all_score_ratings(): array
{
    $db = app_db();
    $consts = admin_chart_consts();
    $bonus = admin_score_clear_bonus();
    $scores = 0;
    $recent = 0;

    try {
        $db->beginTransaction();

        $db->exec(
            'UPDATE best_score SET rating = 0, score_v2 = 0
             WHERE song_id NOT IN (SELECT song_id FROM chart)'
        );

        $updateScore = $db->prepare(
            'UPDATE best_score SET rating = :rating, score_v2 = :score_v2
             WHERE user_id = :uid AND song_id = :song_id AND difficulty = :difficulty'
        );
        foreach ($db->query(
            'SELECT user_id, song_id, difficulty, score, shiny_perfect_count, perfect_count,
                    near_count, miss_count, clear_type
             FROM best_score'
        ) as $row) {
            $songId = (string)$row['song_id'];
            $difficulty = (int)$row['difficulty'];
            $const = $consts[$songId][$difficulty] ?? -1;
            $defnum = $const > 0 ? $const / 10 : 0;
            $rating = max(0, admin_calc_rating($defnum, (int)$row['score'], (int)$row['clear_type'], $bonus));
            $scoreV2 = admin_calc_score_v2(
                $defnum,
                (int)$row['shiny_perfect_count'],
                (int)$row['perfect_count'],
                (int)$row['near_count'],
                (int)$row['miss_count']
            );
            $updateScore->execute([
                ':rating'     => $rating,
                ':score_v2'   => $scoreV2,
                ':uid'        => (int)$row['user_id'],
                ':song_id'    => $songId,
                ':difficulty' => $difficulty,
            ]);
            $scores++;
        }

        $updateRecent = $db->prepare('UPDATE recent30 SET rating = :rating WHERE user_id = :uid AND r_index = :idx');
        foreach ($db->query('SELECT user_id, r_index, song_id, difficulty, score, clear_type FROM recent30') as $row) {
            $songId = (string)$row['song_id'];
            $difficulty = (int)$row['difficulty'];
            $const = $consts[$songId][$difficulty] ?? -10;
            $defnum = $const > 0 ? $const / 10 : 0;
            $rating = max(0, admin_calc_rating($defnum, (int)$row['score'], (int)$row['clear_type'], $bonus));
            $updateRecent->execute([
                ':rating' => $rating,
                ':uid'    => (int)$row['user_id'],
                ':idx'    => (int)$row['r_index'],
            ]);
            $recent++;
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return ['scores' => 0, 'recent' => 0];
    }

    return ['scores' => $scores, 'recent' => $recent];
}

/* ============================ PTT / 世界排名重算 ============================ */

/**
 * PTT 权重，需与 Python core/config_manager.py 的
 * BEST10_WEIGHT / BEST50_WEIGHT 保持一致。
 *
 * @return array{best10: float, best50: float}
 */
function admin_ptt_weights(): array
{
    $config = app_config();
    return [
        'best10' => (float)($config['ptt_best10_weight'] ?? 1 / 60),
        'best50' => (float)($config['ptt_best50_weight'] ?? 1 / 60),
    ];
}

/**
 * 按 Python core/score.py 的 Potential.value 计算用户 PTT：
 * BEST10_WEIGHT * best10 + BEST50_WEIGHT * best50。
 */
function admin_calc_user_ptt(int $userId): float
{
    try {
        $stmt = app_db()->prepare(
            'SELECT rating FROM best_score WHERE user_id = :id ORDER BY rating DESC LIMIT 50'
        );
        $stmt->execute([':id' => $userId]);
        $ratings = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return 0.0;
    }

    $values = [];
    foreach ($ratings as $rating) {
        $values[] = (float)$rating;
    }

    $weights = admin_ptt_weights();
    $ptt = $weights['best10'] * array_sum(array_slice($values, 0, 10))
        + $weights['best50'] * array_sum($values);

    return max(0.0, $ptt);
}

/**
 * 将 PTT 变化写入日志库，写入方式与 Python 的
 * Score.record_rating_ptt / record_rating_ptt_history 一致。
 */
function admin_record_ptt_history(int $userId, float $ptt): void
{
    $logDb = app_log_db();
    if ($logDb === null) {
        return;
    }

    try {
        $now = (int)round(microtime(true) * 1000);
        $epsilon = 1e-9;

        $stmt = $logDb->prepare(
            'SELECT rating_ptt FROM log_user_rating_history WHERE user_id = :id ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $last = $stmt->fetchColumn();
        if ($last === false || abs((float)$last - $ptt) > $epsilon) {
            $logDb->prepare(
                'INSERT INTO log_user_rating_history(user_id, time, rating_ptt) VALUES(?, ?, ?)'
            )->execute([$userId, $now, $ptt]);
        }

        $today = strtotime('today');
        if ($today === false) {
            return;
        }
        $stmt = $logDb->prepare(
            'SELECT rating_ptt FROM log_user_rating WHERE user_id = :id AND time = :time'
        );
        $stmt->execute([':id' => $userId, ':time' => $today]);
        $daily = $stmt->fetchColumn();
        $daily = $daily === false ? 0.0 : (float)$daily;

        if (abs($daily - $ptt) > $epsilon) {
            $logDb->prepare(
                'REPLACE INTO log_user_rating(user_id, time, rating_ptt) VALUES(?, ?, ?)'
            )->execute([$userId, $today, $ptt]);
        }
    } catch (Throwable $e) {
        // 日志库不可写时不影响主流程
    }
}

/** 重算并写入 user.rating_ptt，返回新的 PTT */
function admin_update_user_ptt(int $userId): float
{
    $ptt = admin_calc_user_ptt($userId);

    try {
        app_db()
            ->prepare('UPDATE user SET rating_ptt = :ptt WHERE user_id = :id')
            ->execute([':ptt' => $ptt, ':id' => $userId]);
    } catch (Throwable $e) {
        return $ptt;
    }

    admin_record_ptt_history($userId, $ptt);
    return $ptt;
}

/**
 * 按 Python UserInfo.update_global_rank 重算 world_rank_score。
 * 没有任何带定数的 FTR / BYD / ETR 成绩时保持原值（与 Python 一致）。
 */
function admin_update_user_world_rank_score(int $userId): void
{
    try {
        // MySQL 原生预处理不允许同名占位符复用，三个子查询各用独立参数名
        $stmt = app_db()->prepare(
            'SELECT
                (SELECT SUM(b.score_v2) FROM best_score b
                   JOIN chart c ON c.song_id = b.song_id
                  WHERE b.user_id = :ftr_id AND b.difficulty = 2 AND c.rating_ftr > 0) AS ftr,
                (SELECT SUM(b.score_v2) FROM best_score b
                   JOIN chart c ON c.song_id = b.song_id
                  WHERE b.user_id = :byn_id AND b.difficulty = 3 AND c.rating_byn > 0) AS byn,
                (SELECT SUM(b.score_v2) FROM best_score b
                   JOIN chart c ON c.song_id = b.song_id
                  WHERE b.user_id = :etr_id AND b.difficulty = 4 AND c.rating_etr > 0) AS etr'
        );
        $stmt->execute([
            ':ftr_id' => $userId,
            ':byn_id' => $userId,
            ':etr_id' => $userId,
        ]);
        $row = $stmt->fetch();
    } catch (Throwable $e) {
        return;
    }

    if ($row === false) {
        return;
    }

    $total = 0.0;
    $hasValue = false;
    foreach (['ftr', 'byn', 'etr'] as $key) {
        if ($row[$key] !== null) {
            $hasValue = true;
            $total += (float)$row[$key];
        }
    }
    if (!$hasValue) {
        return;
    }

    try {
        app_db()
            ->prepare('UPDATE user SET world_rank_score = :score WHERE user_id = :id')
            ->execute([':score' => $total, ':id' => $userId]);
    } catch (Throwable $e) {
        // 世界排名分写入失败时保留原值
    }
}

/* ============================ 云存档同步 ============================ */

/**
 * 将 user_save 中的云存档覆盖到 best_score，并重算 PTT / 世界排名分。
 *
 * @return array{users: int, scores: int, ptt_updated: int}
 */
function admin_sync_user_saves(?int $userId): array
{
    $db = app_db();
    $consts = admin_chart_consts();
    $bonus = admin_score_clear_bonus();
    $userCount = 0;
    $scoreCount = 0;

    try {
        $sql = 'SELECT user_id, scores_data, clearlamps_data FROM user_save';
        $params = [];
        if ($userId !== null) {
            $sql .= ' WHERE user_id = :id';
            $params[':id'] = $userId;
        }
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $saves = $stmt->fetchAll();

        $insert = $db->prepare(
            'REPLACE INTO best_score
                (user_id, song_id, difficulty, score, shiny_perfect_count, perfect_count,
                 near_count, miss_count, health, modifier, time_played, best_clear_type,
                 clear_type, rating, score_v2)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $db->beginTransaction();
        foreach ($saves as $save) {
            $uid = (int)$save['user_id'];
            $scoresJson = json_decode((string)$save['scores_data'], true);
            $lampsJson = json_decode((string)$save['clearlamps_data'], true);

            $scoresData = is_array($scoresJson) && isset($scoresJson['']) && is_array($scoresJson[''])
                ? $scoresJson[''] : [];
            $lampsData = is_array($lampsJson) && isset($lampsJson['']) && is_array($lampsJson[''])
                ? $lampsJson[''] : [];

            $clearState = [];
            foreach ($lampsData as $lamp) {
                if (!is_array($lamp)) {
                    continue;
                }
                $key = (string)($lamp['song_id'] ?? '') . '|' . (int)($lamp['difficulty'] ?? 0);
                $clearState[$key] = (int)($lamp['clear_type'] ?? 0);
            }

            foreach ($scoresData as $score) {
                if (!is_array($score)) {
                    continue;
                }
                $songId = (string)($score['song_id'] ?? '');
                if ($songId === '') {
                    continue;
                }
                $difficulty = (int)($score['difficulty'] ?? 0);
                if ($difficulty < 0 || $difficulty > 4) {
                    continue;
                }

                $clearType = $clearState[$songId . '|' . $difficulty] ?? 0;
                $const = $consts[$songId][$difficulty] ?? -1;
                $defnum = $const > 0 ? $const / 10 : 0;

                $rating = max(0, admin_calc_rating($defnum, (int)($score['score'] ?? 0), $clearType, $bonus));
                $scoreV2 = admin_calc_score_v2(
                    $defnum,
                    (int)($score['shiny_perfect_count'] ?? 0),
                    (int)($score['perfect_count'] ?? 0),
                    (int)($score['near_count'] ?? 0),
                    (int)($score['miss_count'] ?? 0)
                );

                $insert->execute([
                    $uid,
                    $songId,
                    $difficulty,
                    (int)($score['score'] ?? 0),
                    (int)($score['shiny_perfect_count'] ?? 0),
                    (int)($score['perfect_count'] ?? 0),
                    (int)($score['near_count'] ?? 0),
                    (int)($score['miss_count'] ?? 0),
                    (int)($score['health'] ?? 0),
                    (int)($score['modifier'] ?? 0),
                    (int)($score['time_played'] ?? 0),
                    $clearType,
                    $clearType,
                    $rating,
                    $scoreV2,
                ]);
                $scoreCount++;
            }
            $userCount++;
        }

        $db->commit();

        $pttUpdated = 0;
        foreach ($saves as $save) {
            $uid = (int)$save['user_id'];
            admin_update_user_ptt($uid);
            admin_update_user_world_rank_score($uid);
            $pttUpdated++;
        }

        return ['users' => $userCount, 'scores' => $scoreCount, 'ptt_updated' => $pttUpdated];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['users' => 0, 'scores' => 0, 'ptt_updated' => 0];
    }
}

/* ============================ 展示辅助 ============================ */

function admin_difficulty_label(int $difficulty): string
{
    return match ($difficulty) {
        0 => 'PST',
        1 => 'PRS',
        2 => 'FTR',
        3 => 'BYD',
        4 => 'ETR',
        default => '?',
    };
}

function admin_difficulty_class(int $difficulty): string
{
    return match ($difficulty) {
        0 => 'is-pst',
        1 => 'is-prs',
        2 => 'is-ftr',
        3 => 'is-byd',
        4 => 'is-etr',
        default => '',
    };
}

function admin_clear_label(int $clearType): string
{
    return match ($clearType) {
        3 => 'Pure Memory',
        2 => 'Full Recall',
        5 => 'Hard Clear',
        1 => 'Normal Clear',
        4 => 'Easy Clear',
        default => 'Track Lost',
    };
}

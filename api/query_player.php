<?php
declare(strict_types=1);

/**
 * 公开查分接口
 *
 * GET  /api/query_player.php?user_code=123456789&name=玩家名
 * POST 表单或 JSON：{"user_code": "123456789", "name": "玩家名"}
 *
 * 好友码优先；没有好友码或好友码未命中时按用户名精确查询。
 * 返回账号信息、PTT 概览、全部 best_score 与 recent30。
 * 可选参数：limit（0 = 全部，默认 0）、offset（默认 0）。
 */

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

function query_json_out(bool $ok, string $message, array $extra = [], int $status = 200): never
{
    http_response_code($status);
    echo json_encode(
        array_merge(['ok' => $ok, 'message' => $message], $extra),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

function query_difficulty_label(int $difficulty): string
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

function query_clear_label(int $clearType): string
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

function query_float_round(mixed $value, int $precision = 6): float
{
    return round((float)$value, $precision);
}

/** 谱面定数，未定数或未知难度返回 0 */
function query_chart_constant(array $row, int $difficulty): float
{
    $key = match ($difficulty) {
        0 => 'rating_pst',
        1 => 'rating_prs',
        2 => 'rating_ftr',
        3 => 'rating_byn',
        4 => 'rating_etr',
        default => null,
    };
    if ($key === null) {
        return 0.0;
    }

    $const = (int)($row[$key] ?? -1);
    return $const > 0 ? $const / 10 : 0.0;
}

/** 读取请求参数，兼容 GET、form POST 与 JSON POST */
function query_input(): array
{
    $input = $_GET;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        if (is_string($raw) && trim($raw) !== '') {
            $json = json_decode($raw, true);
            if (is_array($json)) {
                $input = array_merge($input, $json);
            }
        }
        $input = array_merge($input, $_POST);
    }

    return $input;
}

/** #框名次，规则与 Python UserInfo.global_rank / 网页 world_user_rank 一致 */
function query_world_rank(PDO $db, array $user, bool $hidden): ?int
{
    if ($hidden || !(bool)(app_config()['world_rank_enabled'] ?? true)) {
        return null;
    }

    $score = (float)($user['world_rank_score'] ?? 0);
    $max = max(0, (int)(app_config()['world_rank_max'] ?? 200));
    if ($score <= 0 || $max <= 0) {
        return null;
    }

    $stmt = $db->prepare('SELECT COUNT(*) FROM user WHERE world_rank_score > :score');
    $stmt->execute([':score' => $score]);
    $rank = (int)$stmt->fetchColumn() + 1;

    return $rank <= $max ? $rank : null;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    query_json_out(false, '请求方式错误', [], 405);
}

$input = query_input();

$code = trim((string)($input['user_code'] ?? $input['code'] ?? ''));
$name = trim((string)($input['name'] ?? $input['username'] ?? ''));

if (function_exists('mb_substr')) {
    $name = mb_substr($name, 0, 200, 'UTF-8');
} else {
    $name = substr($name, 0, 200);
}

if ($code === '' && $name === '') {
    query_json_out(false, '请提供好友码（user_code）或用户名（name）', [], 400);
}
if ($code !== '' && !preg_match('/^\d{1,10}$/', $code)) {
    query_json_out(false, '好友码格式不正确', [], 400);
}

$limitRaw = $input['limit'] ?? 0;
$offsetRaw = $input['offset'] ?? 0;
$limit = is_numeric($limitRaw) ? (int)$limitRaw : 0;
$offset = is_numeric($offsetRaw) ? (int)$offsetRaw : 0;
$limit = max(0, min($limit, 5000));
$offset = max(0, $offset);

try {
    $db = app_db();
} catch (Throwable $e) {
    query_json_out(false, '数据库不可用，请确认 Python 服务器已初始化数据库', [], 500);
}

$user = null;
try {
    if ($code !== '') {
        $stmt = $db->prepare('SELECT * FROM user WHERE user_code = :code LIMIT 1');
        $stmt->execute([':code' => $code]);
        $user = $stmt->fetch();
    }
    if (($user === false || $user === null) && $name !== '') {
        $stmt = $db->prepare('SELECT * FROM user WHERE name = :name LIMIT 1');
        $stmt->execute([':name' => $name]);
        $user = $stmt->fetch();
    }
} catch (Throwable $e) {
    query_json_out(false, '查询失败，请稍后重试', [], 500);
}

if (!is_array($user)) {
    query_json_out(false, '玩家不存在', [], 404);
}

$userId = (int)$user['user_id'];
$hidden = (int)($user['is_hide_rating'] ?? 0) === 1;

$banUntil = 0;
if (!empty($user['ban_flag'])) {
    $parts = explode(':', (string)$user['ban_flag']);
    $banUntil = isset($parts[1]) ? (int)$parts[1] : 0;
}
$isBanned = empty($user['password']) || $banUntil > (int)round(microtime(true) * 1000);

/* ============================ 成绩 ============================ */

try {
    $stmt = $db->prepare(
        'SELECT b.song_id, b.difficulty, b.score, b.shiny_perfect_count, b.perfect_count,
                b.near_count, b.miss_count, b.health, b.modifier, b.time_played,
                b.best_clear_type, b.clear_type, b.rating, b.score_v2,
                c.name AS song_name, c.rating_pst, c.rating_prs, c.rating_ftr,
                c.rating_byn, c.rating_etr
         FROM best_score b
         LEFT JOIN chart c ON c.song_id = b.song_id
         WHERE b.user_id = :id
         ORDER BY b.rating DESC, b.time_played DESC'
    );
    $stmt->execute([':id' => $userId]);
    $bestRows = $stmt->fetchAll();
} catch (Throwable $e) {
    query_json_out(false, '读取成绩失败，请稍后重试', [], 500);
}

$bestScores = [];
$bestRatings = [];
foreach ($bestRows as $row) {
    $difficulty = (int)($row['difficulty'] ?? 0);
    $defnum = query_chart_constant($row, $difficulty);
    $rating = query_float_round($row['rating'] ?? 0);
    $bestRatings[] = $rating;

    $clearType = (int)($row['clear_type'] ?? 0);
    $bestClearType = (int)($row['best_clear_type'] ?? 0);
    $songName = trim((string)($row['song_name'] ?? ''));

    $bestScores[] = [
        'rank'                => count($bestScores) + 1,
        'song_id'             => (string)$row['song_id'],
        'song_name'           => $songName !== '' ? $songName : null,
        'difficulty'          => $difficulty,
        'difficulty_label'    => query_difficulty_label($difficulty),
        'constant'            => $defnum > 0 ? round($defnum, 1) : null,
        'score'               => (int)$row['score'],
        'rating'              => $rating,
        'score_v2'            => query_float_round($row['score_v2'] ?? 0),
        'shiny_perfect_count' => (int)$row['shiny_perfect_count'],
        'perfect_count'       => (int)$row['perfect_count'],
        'near_count'          => (int)$row['near_count'],
        'miss_count'          => (int)$row['miss_count'],
        'health'              => (int)$row['health'],
        'modifier'            => (int)$row['modifier'],
        'time_played'         => (int)$row['time_played'],
        'clear_type'          => $clearType,
        'clear_label'         => query_clear_label($clearType),
        'best_clear_type'     => $bestClearType,
        'best_clear_label'    => query_clear_label($bestClearType),
    ];
}

try {
    $stmt = $db->prepare(
        "SELECT r.song_id, r.difficulty, r.score, r.shiny_perfect_count, r.perfect_count,
                r.near_count, r.miss_count, r.health, r.modifier, r.time_played,
                r.clear_type, r.rating,
                c.name AS song_name, c.rating_pst, c.rating_prs, c.rating_ftr,
                c.rating_byn, c.rating_etr
         FROM recent30 r
         LEFT JOIN chart c ON c.song_id = r.song_id
         WHERE r.user_id = :id AND r.song_id != ''
         ORDER BY r.time_played DESC"
    );
    $stmt->execute([':id' => $userId]);
    $recentRows = $stmt->fetchAll();
} catch (Throwable $e) {
    $recentRows = [];
}

$recentScores = [];
foreach ($recentRows as $row) {
    $difficulty = (int)($row['difficulty'] ?? 0);
    $defnum = query_chart_constant($row, $difficulty);
    $clearType = (int)($row['clear_type'] ?? 0);
    $songName = trim((string)($row['song_name'] ?? ''));

    $recentScores[] = [
        'song_id'             => (string)$row['song_id'],
        'song_name'           => $songName !== '' ? $songName : null,
        'difficulty'          => $difficulty,
        'difficulty_label'    => query_difficulty_label($difficulty),
        'constant'            => $defnum > 0 ? round($defnum, 1) : null,
        'score'               => (int)$row['score'],
        'rating'              => query_float_round($row['rating'] ?? 0),
        'shiny_perfect_count' => (int)$row['shiny_perfect_count'],
        'perfect_count'       => (int)$row['perfect_count'],
        'near_count'          => (int)$row['near_count'],
        'miss_count'          => (int)$row['miss_count'],
        'health'              => (int)$row['health'],
        'modifier'            => (int)$row['modifier'],
        'time_played'         => (int)$row['time_played'],
        'clear_type'          => $clearType,
        'clear_label'         => query_clear_label($clearType),
    ];
}

/* ============================ 概览 ============================ */

$bestCount = count($bestRatings);
$best10Sum = array_sum(array_slice($bestRatings, 0, 10));
$best30Sum = array_sum(array_slice($bestRatings, 0, 30));
$best50Sum = array_sum(array_slice($bestRatings, 0, 50));

$recentMax = [];
foreach ($recentScores as $score) {
    $key = $score['song_id'] . '|' . $score['difficulty'];
    if (!isset($recentMax[$key]) || $recentMax[$key] < $score['rating']) {
        $recentMax[$key] = $score['rating'];
    }
}
$recentValues = array_values($recentMax);
rsort($recentValues, SORT_NUMERIC);
$recent10Sum = array_sum(array_slice($recentValues, 0, 10));

$pageScores = $limit > 0 ? array_slice($bestScores, $offset, $limit) : array_slice($bestScores, $offset);

$worldRank = query_world_rank($db, $user, $hidden);

query_json_out(true, '查询成功', [
    'user' => [
        'user_id'                   => $userId,
        'name'                      => (string)$user['name'],
        'user_code'                 => (string)$user['user_code'],
        'rating_ptt'                => $hidden ? null : query_float_round($user['rating_ptt'] ?? 0, 3),
        'is_hide_rating'            => $hidden,
        'join_date'                 => (int)($user['join_date'] ?? 0),
        'character_id'              => (int)($user['character_id'] ?? 0),
        'favorite_character'        => (int)($user['favorite_character'] ?? 0),
        'is_skill_sealed'           => (int)($user['is_skill_sealed'] ?? 0),
        'is_char_uncapped'          => (int)($user['is_char_uncapped'] ?? 0),
        'is_char_uncapped_override' => (int)($user['is_char_uncapped_override'] ?? 0),
        'is_banned'                 => $isBanned,
        'ban_until'                 => $banUntil,
        'world_rank'                => $worldRank,
        'world_rank_score'          => $hidden ? null : query_float_round($user['world_rank_score'] ?? 0),
    ],
    'summary' => [
        'best_count'    => $bestCount,
        'best10_avg'    => query_float_round($best10Sum / 10),
        'best30_avg'    => query_float_round($best30Sum / 30),
        'best50_avg'    => query_float_round($best50Sum / 50),
        'recent10_avg'  => query_float_round($recent10Sum / 10),
    ],
    'best_scores'   => $pageScores,
    'recent_scores' => $recentScores,
]);

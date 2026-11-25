<?php
declare(strict_types=1);

/**
 * PTT 排行榜 / #框排行榜数据层
 *
 * #框 指 Arcaea 游戏内头像旁边的世界排名编号（#1、#2 …）。
 * 名次与 Python 服务器 UserInfo.global_rank 保持一致：
 * 按 world_rank_score 从高到低计算，同分同名次，超过 world_rank_max 不显示。
 * PTT（rating_ptt）排行榜则是另一套按潜力值排序的榜单。
 */

require_once __DIR__ . '/bootstrap.php';

/* ============================ 潜力值段位 ============================ */

/** 全部潜力值段位（从高到低），并附带统计用的下一档边界 */
function ptt_frames(): array
{
    static $frames = null;
    if ($frames !== null) {
        return $frames;
    }

    $configured = app_config()['ptt_frames'] ?? [];
    if (!is_array($configured) || $configured === []) {
        $configured = [
            ['key' => 'grey', 'label' => '0.000—3.499', 'min' => 0.00],
        ];
    }

    usort($configured, function (array $a, array $b): int {
        return (float)$b['min'] <=> (float)$a['min'];
    });

    $frames = [];
    foreach ($configured as $index => $frame) {
        $frames[] = [
            'key'   => (string)$frame['key'],
            'label' => (string)$frame['label'],
            'min'   => (float)$frame['min'],
            'max'   => $index > 0 ? (float)$configured[$index - 1]['min'] : null,
        ];
    }

    return $frames;
}

/** 找到某个 PTT 对应的段位 */
function ptt_frame_of(float $ptt): array
{
    foreach (ptt_frames() as $frame) {
        if ($ptt >= $frame['min']) {
            return $frame;
        }
    }

    $frames = ptt_frames();
    return $frames[count($frames) - 1];
}

/** 某个段位门槛对应的星数：12.000 一颗，12.500 两颗，13.000 三颗 */
function ptt_stars_for_min(float $min): int
{
    if ($min >= 13.00) {
        return 3;
    }
    if ($min >= 12.50) {
        return 2;
    }
    if ($min >= 12.00) {
        return 1;
    }
    return 0;
}

/** 摘星 / 双星 / 三星 */
function ptt_stars(float $ptt): int
{
    return ptt_stars_for_min($ptt);
}

/** 段位展示文字：潜力值范围 + 星数 */
function ptt_frame_label(array $frame, bool $withStars = true): string
{
    $label = (string)($frame['label'] ?? '');
    if (!$withStars || !isset($frame['min']) || $frame['min'] === null) {
        return $label;
    }

    $stars = ptt_stars_for_min((float)$frame['min']);
    return $stars > 0 ? $label . ' ' . str_repeat('★', $stars) : $label;
}

/** 隐藏潜力值时的展示段位（不参与 PTT 匹配与筛选） */
function ptt_hidden_frame(): array
{
    return [
        'key'   => 'hidden',
        'label' => (string)(app_config()['ptt_hidden_label'] ?? '潜力值隐藏'),
        'min'   => null,
        'max'   => null,
    ];
}

function ptt_format(float $ptt): string
{
    return number_format($ptt, 3, '.', '');
}

function ptt_frame_query(string $key): ?array
{
    foreach (ptt_frames() as $frame) {
        if ($frame['key'] === $key) {
            return $frame;
        }
    }
    return null;
}

/**
 * 当前段位的进度信息。
 *
 * @return array{current: array, next: ?array, progress: float, remaining: float}
 */
function ptt_frame_progress(float $ptt): array
{
    $frames = ptt_frames();
    $current = ptt_frame_of($ptt);
    $index = 0;

    foreach ($frames as $i => $frame) {
        if ($frame['key'] === $current['key']) {
            $index = $i;
            break;
        }
    }

    $next = $index > 0 ? $frames[$index - 1] : null;

    if ($next === null) {
        return [
            'current'   => $current,
            'next'      => null,
            'progress'  => 1.0,
            'remaining' => 0.0,
        ];
    }

    $span = max(0.0001, $next['min'] - $current['min']);
    $progress = max(0.0, min(1.0, ($ptt - $current['min']) / $span));

    return [
        'current'   => $current,
        'next'      => $next,
        'progress'  => $progress,
        'remaining' => max(0.0, $next['min'] - $ptt),
    ];
}

/* ============================ 查询条件 ============================ */

/**
 * 排行榜排除被封禁用户（password = '' 永久封禁；
 * ban_flag "天数:到期毫秒" 临时封禁）。被封玩家不参与 PTT 榜与 #框榜，
 * 名次自动前移（原第二名变为第一），解封后自动恢复。
 */
function ranking_not_banned_sql(string $alias = 'u'): string
{
    $now = (int)round(microtime(true) * 1000);
    return " AND COALESCE({$alias}.password, '') != ''"
        . " AND ({$alias}.ban_flag IS NULL OR {$alias}.ban_flag = ''"
        . " OR CAST(substr({$alias}.ban_flag, instr({$alias}.ban_flag, ':') + 1) AS SIGNED) <= {$now})";
}

/** 用 ROW_NUMBER() 在过滤前算出全局名次（= #框），再按搜索 / 段位筛选 */
function ptt_ranked_subquery(): string
{
    return 'SELECT u.user_id, u.name, u.rating_ptt, u.join_date, u.ban_flag,
                   u.password, u.is_hide_rating,
                   ROW_NUMBER() OVER (
                       ORDER BY u.rating_ptt DESC, u.join_date ASC, u.user_id ASC
                   ) AS rank_no
            FROM user u
            WHERE COALESCE(u.is_hide_rating, 0) = 0 AND u.rating_ptt > 0'
        . ranking_not_banned_sql('u');
}

/**
 * 生成搜索 / 段位条件。
 *
 * @param array<string, mixed> $params
 */
function ptt_filter_sql(string $search, string $tier, array &$params): string
{
    $sql = '';

    $search = trim($search);
    if ($search !== '') {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $sql .= " AND ranked.name LIKE :q ESCAPE '!'";
        $params[':q'] = '%' . $escaped . '%';
    }

    if ($tier !== '' && $tier !== 'all') {
        $frame = ptt_frame_query($tier);
        if ($frame !== null) {
            $sql .= ' AND ranked.rating_ptt >= :tier_min';
            $params[':tier_min'] = $frame['min'];
            if ($frame['max'] !== null) {
                $sql .= ' AND ranked.rating_ptt < :tier_max';
                $params[':tier_max'] = $frame['max'];
            }
        }
    }

    return $sql;
}

/** 为排行榜行补充 PTT、段位、封禁状态等展示字段 */
function player_row_finish(array $row): array
{
    $row['rating_ptt'] = (float)$row['rating_ptt'];
    $row['frame'] = ptt_frame_of($row['rating_ptt']);
    $row['stars'] = ptt_stars($row['rating_ptt']);
    $row['rank_no'] = (int)($row['rank_no'] ?? 0);
    $row['world_rank_score'] = (float)($row['world_rank_score'] ?? 0);
    $row['is_hidden'] = (int)($row['is_hide_rating'] ?? 0) === 1;

    $banUntil = 0;
    if (!empty($row['ban_flag'])) {
        $parts = explode(':', (string)$row['ban_flag']);
        $banUntil = isset($parts[1]) ? (int)$parts[1] : 0;
    }
    $row['is_banned'] = empty($row['password']) || $banUntil > (int)round(microtime(true) * 1000);

    return $row;
}

/* ============================ 排行榜 ============================ */

function ptt_ranking_count(string $search = '', string $tier = 'all'): int
{
    $sql = 'SELECT COUNT(*) FROM user u
            WHERE COALESCE(u.is_hide_rating, 0) = 0 AND u.rating_ptt > 0'
        . ranking_not_banned_sql('u');

    $params = [];
    $search = trim($search);
    if ($search !== '') {
        $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
        $sql .= " AND u.name LIKE :q ESCAPE '!'";
        $params[':q'] = '%' . $escaped . '%';
    }

    if ($tier !== '' && $tier !== 'all') {
        $frame = ptt_frame_query($tier);
        if ($frame !== null) {
            $sql .= ' AND u.rating_ptt >= :tier_min';
            $params[':tier_min'] = $frame['min'];
            if ($frame['max'] !== null) {
                $sql .= ' AND u.rating_ptt < :tier_max';
                $params[':tier_max'] = $frame['max'];
            }
        }
    }

    $stmt = app_db()->prepare($sql);
    $stmt->execute($params);
    return (int)$stmt->fetchColumn();
}

/**
 * 取排行榜。
 *
 * @return list<array<string, mixed>>
 */
function ptt_ranking_fetch(int $limit = 20, int $offset = 0, string $search = '', string $tier = 'all'): array
{
    $params = [];
    $sql = 'SELECT * FROM (' . ptt_ranked_subquery() . ') AS ranked WHERE 1 = 1';
    $sql .= ptt_filter_sql($search, $tier, $params);
    $sql .= ' ORDER BY ranked.rank_no ASC LIMIT :limit OFFSET :offset';

    $stmt = app_db()->prepare($sql);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->bindValue(':limit', max(0, $limit), PDO::PARAM_INT);
    $stmt->bindValue(':offset', max(0, $offset), PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row = player_row_finish($row);
        $row['world_rank'] = world_user_rank((int)$row['user_id']);
    }
    unset($row);

    return $rows;
}

/**
 * 某个用户在全服 PTT 榜中的名次（与榜单 rank_no 同一算法）。
 * 隐藏潜力值或 PTT 为 0 时返回 null。
 */
function ptt_user_rank(int $userId): ?int
{
    static $cache = [];
    if (array_key_exists($userId, $cache)) {
        return $cache[$userId];
    }

    try {
        $stmt = app_db()->prepare(
            'SELECT rank_no FROM (' . ptt_ranked_subquery() . ') AS ranked WHERE ranked.user_id = :uid'
        );
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $rank = $stmt->fetchColumn();
    } catch (Throwable $e) {
        $rank = false;
    }

    return $cache[$userId] = $rank === false ? null : (int)$rank;
}

/* ============================ 世界排名（#框） ============================ */

function world_rank_enabled(): bool
{
    return (bool)(app_config()['world_rank_enabled'] ?? true);
}

function world_rank_max(): int
{
    return max(0, (int)(app_config()['world_rank_max'] ?? 200));
}

/**
 * 全部拥有 #框名次的玩家（包含隐藏 PTT 的玩家），按 world_rank_score 计算名次。
 *
 * 名次公式与 Python 服务器 UserInfo.global_rank 相同：
 * 名次 = 1 + world_rank_score 严格更高的玩家数，同分同名次。
 * 隐藏 PTT 的玩家仍然占用名次，只是不在页面上展示。
 *
 * @return list<array<string, mixed>>
 */
function world_ranked_users(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }

    $rows = [];
    $max = world_rank_max();
    if (!world_rank_enabled() || $max <= 0) {
        return $rows;
    }

    try {
        $list = app_db()->query(
            'SELECT user_id, name, rating_ptt, join_date, ban_flag, password,
                    is_hide_rating, world_rank_score
             FROM user
             WHERE world_rank_score > 0'
        )->fetchAll();
    } catch (Throwable $e) {
        return $rows;
    }

    // 被封禁的玩家不参与 #框榜：直接从名单中剔除，名次自动前移
    $nowMs = (int)round(microtime(true) * 1000);
    $list = array_values(array_filter($list, static function (array $row) use ($nowMs): bool {
        if ((string)($row['password'] ?? '') === '') {
            return false; // 永久封禁
        }
        $banFlag = (string)($row['ban_flag'] ?? '');
        if ($banFlag === '') {
            return true;
        }
        $parts = explode(':', $banFlag);
        $banUntil = (int)($parts[1] ?? 0);
        return $banUntil <= $nowMs; // 临时封禁已到期则保留
    }));

    usort($list, static function (array $a, array $b): int {
        $cmp = (float)$b['world_rank_score'] <=> (float)$a['world_rank_score'];
        if ($cmp !== 0) {
            return $cmp;
        }
        $cmp = (int)$a['join_date'] <=> (int)$b['join_date'];
        if ($cmp !== 0) {
            return $cmp;
        }
        return (int)$a['user_id'] <=> (int)$b['user_id'];
    });

    $rank = 0;
    $lastScore = null;
    foreach ($list as $index => $row) {
        $score = (float)$row['world_rank_score'];
        if ($lastScore === null || $score !== $lastScore) {
            $rank = $index + 1;
            $lastScore = $score;
        }
        if ($rank > $max) {
            break;
        }

        $row['rank_no'] = $rank;
        $rows[] = player_row_finish($row);
    }

    return $rows;
}

/** @return array<int, array{rank: int, hidden: bool}> user_id => 名次信息 */
function world_rank_map(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }

    $map = [];
    foreach (world_ranked_users() as $row) {
        $map[(int)$row['user_id']] = [
            'rank'   => (int)$row['rank_no'],
            'hidden' => (bool)$row['is_hidden'],
        ];
    }
    return $map;
}

/**
 * 某个用户的 #框名次。
 * 未获得世界排名、超过显示上限或隐藏 PTT 时返回 null。
 */
function world_user_rank(int $userId): ?int
{
    $map = world_rank_map();
    if (!isset($map[$userId]) || $map[$userId]['hidden']) {
        return null;
    }
    return $map[$userId]['rank'];
}

/**
 * #框榜列表（不展示隐藏 PTT 的玩家，但名次仍按全部玩家计算）。
 *
 * @return list<array<string, mixed>>
 */
function world_ranking_list(string $search = '', string $tier = 'all'): array
{
    $search = trim($search);
    $frame = ($tier !== '' && $tier !== 'all') ? ptt_frame_query($tier) : null;

    $out = [];
    foreach (world_ranked_users() as $row) {
        if (!empty($row['is_hidden'])) {
            continue;
        }
        if ($search !== '' && stripos((string)$row['name'], $search) === false) {
            continue;
        }
        if ($frame !== null) {
            $ptt = (float)$row['rating_ptt'];
            if ($ptt < $frame['min'] || ($frame['max'] !== null && $ptt >= $frame['max'])) {
                continue;
            }
        }
        $out[] = $row;
    }

    return $out;
}

function world_ranking_count(string $search = '', string $tier = 'all'): int
{
    return count(world_ranking_list($search, $tier));
}

/**
 * 取 #框榜。
 *
 * @return list<array<string, mixed>>
 */
function world_ranking_fetch(int $limit = 20, int $offset = 0, string $search = '', string $tier = 'all'): array
{
    return array_slice(world_ranking_list($search, $tier), max(0, $offset), max(0, $limit));
}

/** #框榜概览 + 各段位人数（只统计展示中的玩家） */
function world_ranking_stats(): array
{
    $stats = [
        'ranked_total' => 0,
        'frames'       => [],
    ];

    $distribution = [];
    foreach (ptt_frames() as $frame) {
        $distribution[$frame['key']] = 0;
    }

    foreach (world_ranked_users() as $row) {
        if (!empty($row['is_hidden'])) {
            continue;
        }
        $stats['ranked_total']++;
        $distribution[$row['frame']['key']]++;
    }

    foreach (ptt_frames() as $frame) {
        $stats['frames'][] = [
            'key'   => $frame['key'],
            'label' => $frame['label'],
            'min'   => $frame['min'],
            'max'   => $frame['max'],
            'count' => $distribution[$frame['key']] ?? 0,
        ];
    }

    return $stats;
}

/* ============================ 统计 ============================ */

/** 站点 PTT 概览 + 各段位人数 */
function ptt_stats(): array
{
    $stats = [
        'players_total' => 0,
        'ranked_total'  => 0,
        'hidden_total'  => 0,
        'max_ptt'       => 0.0,
        'avg_ptt'       => 0.0,
        'frames'        => [],
    ];

    $distribution = [];
    foreach (ptt_frames() as $frame) {
        $distribution[$frame['key']] = 0;
    }

    try {
        $rows = app_db()->query(
            'SELECT rating_ptt, is_hide_rating FROM user'
        )->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }

    $pttValues = [];
    foreach ($rows as $row) {
        $stats['players_total']++;

        if ((int)($row['is_hide_rating'] ?? 0) === 1) {
            $stats['hidden_total']++;
            continue;
        }

        $ptt = (float)$row['rating_ptt'];
        if ($ptt <= 0) {
            continue;
        }

        $pttValues[] = $ptt;
        $distribution[ptt_frame_of($ptt)['key']]++;
    }

    $stats['ranked_total'] = count($pttValues);
    if ($pttValues !== []) {
        $stats['max_ptt'] = max($pttValues);
        $stats['avg_ptt'] = array_sum($pttValues) / count($pttValues);
    }

    foreach (ptt_frames() as $frame) {
        $stats['frames'][] = [
            'key'   => $frame['key'],
            'label' => $frame['label'],
            'min'   => $frame['min'],
            'max'   => $frame['max'],
            'count' => $distribution[$frame['key']] ?? 0,
        ];
    }

    return $stats;
}

/** 最新注册的玩家（后台 / 首页用） */
function ptt_recent_players(int $limit = 6): array
{
    $stmt = app_db()->prepare(
        'SELECT user_id, name, rating_ptt, join_date, ban_flag
         FROM user ORDER BY join_date DESC, user_id DESC LIMIT :limit'
    );
    $stmt->bindValue(':limit', max(1, $limit), PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['rating_ptt'] = (float)$row['rating_ptt'];
        $row['frame'] = ptt_frame_of($row['rating_ptt']);
    }
    unset($row);

    return $rows;
}

/* ============================ 展示辅助 ============================ */

function ptt_rank_class(int $rank): string
{
    return match ($rank) {
        1 => 'is-top1',
        2 => 'is-top2',
        3 => 'is-top3',
        default => '',
    };
}

/** 输出潜力值牌子（HTML），背景色随段位变化 */
function render_ptt_plate(float $ptt, string $size = ''): void
{
    $frame = ptt_frame_of($ptt);
    $stars = ptt_stars($ptt);
    $sizeClass = $size !== '' ? ' ptt-plate-' . $size : '';

    echo '<span class="ptt-plate frame-' . e($frame['key']) . $sizeClass . '">';
    echo '<span class="ptt-value">' . e(ptt_format($ptt)) . '</span>';
    if ($stars > 0) {
        echo '<span class="ptt-stars" aria-label="' . $stars . ' 星">'
            . str_repeat('★', $stars) . '</span>';
    }
    echo '</span>';
}

/** 输出隐藏潜力值的牌子（HTML） */
function render_hidden_ptt_plate(string $size = ''): void
{
    $sizeClass = $size !== '' ? ' ptt-plate-' . $size : '';

    echo '<span class="ptt-plate frame-' . e(ptt_hidden_frame()['key']) . $sizeClass . ' is-hidden">';
    echo '<span class="ptt-value ptt-value-text">' . e(ptt_hidden_frame()['label']) . '</span>';
    echo '</span>';
}

/** 世界排名分数（world_rank_score）格式化 */
function world_score_format(float $score): string
{
    return number_format($score, 3, '.', '');
}

/** 输出世界排名分数（HTML） */
function render_world_score_plate(float $score, string $size = '', string $label = ''): void
{
    $sizeClass = $size !== '' ? ' ptt-plate-' . $size : '';

    echo '<span class="ptt-plate world-score-plate' . $sizeClass . '" title="世界排名分">';
    echo '<span class="ptt-value">' . e(world_score_format($score)) . '</span>';
    if ($label !== '') {
        echo '<span class="world-score-tag">' . e($label) . '</span>';
    }
    echo '</span>';
}

/** 输出 #框名次徽章（HTML） */
function render_rank_badge(?int $rank, string $size = ''): void
{
    if ($rank === null || $rank <= 0) {
        echo '<span class="rank-badge is-empty">—</span>';
        return;
    }

    $sizeClass = $size !== '' ? ' rank-badge-' . $size : '';
    echo '<span class="rank-badge ' . ptt_rank_class($rank) . $sizeClass . '">'
        . '<span class="rank-hash">#</span>' . $rank . '</span>';
}

<?php
declare(strict_types=1);

/**
 * 云存档导入
 *
 * 浏览器本地解析官服 st3（SQLite）与 un（plist / JSON），
 * 只把用户选中的数据提交到服务器，写入 user_save。
 */

require_once __DIR__ . '/bootstrap.php';

class ImportSaveException extends InvalidArgumentException
{
}

function import_save_empty(): string
{
    return '{"":[]}';
}

/** @return list<array<string, mixed>> */
function import_save_decode_section(string $raw, string $label): array
{
    $raw = trim($raw);
    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);
    if (!is_array($decoded) || !array_key_exists('', $decoded) || !is_array($decoded[''])) {
        throw new ImportSaveException('当前云存档的 ' . $label . ' 格式异常，无法安全合并');
    }

    $list = [];
    foreach ($decoded[''] as $item) {
        if (is_array($item)) {
            $list[] = $item;
        }
    }
    return $list;
}

/**
 * 读取并解析当前云存档。
 *
 * @return array{exists: bool, row: ?array, scores: list<array>, clearlamps: list<array>, unlocklist: list<array>}
 */
function import_save_load(int $userId): array
{
    $stmt = app_db()->prepare('SELECT * FROM user_save WHERE user_id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $row = $stmt->fetch();

    if ($row === false) {
        return [
            'exists'     => false,
            'row'        => null,
            'scores'     => [],
            'clearlamps' => [],
            'unlocklist' => [],
        ];
    }

    return [
        'exists'     => true,
        'row'        => $row,
        'scores'     => import_save_decode_section((string)($row['scores_data'] ?? ''), 'scores'),
        'clearlamps' => import_save_decode_section((string)($row['clearlamps_data'] ?? ''), 'clearlamps'),
        'unlocklist' => import_save_decode_section((string)($row['unlocklist_data'] ?? ''), 'unlocklist'),
    ];
}

function import_save_text(mixed $value, string $field, int $maxLength = 200): string
{
    if (!is_string($value)) {
        throw new ImportSaveException($field . ' 必须是字符串');
    }
    $value = trim($value);
    if ($value === '') {
        throw new ImportSaveException($field . ' 不能为空');
    }
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    if ($length > $maxLength) {
        throw new ImportSaveException($field . ' 过长');
    }
    return $value;
}

function import_save_int(mixed $value, string $field, int $min, int $max): int
{
    if (is_bool($value)) {
        $value = $value ? 1 : 0;
    }
    if (is_string($value) && preg_match('/^-?\d+$/', trim($value))) {
        $value = (int)$value;
    }
    if (!is_int($value) && !is_float($value)) {
        throw new ImportSaveException($field . ' 必须是整数');
    }

    $int = (int)$value;
    if ($int < $min || $int > $max) {
        throw new ImportSaveException($field . ' 超出允许范围');
    }
    return $int;
}

/** @return array<string, mixed> */
function import_save_score(mixed $item): array
{
    if (!is_array($item)) {
        throw new ImportSaveException('成绩数据格式错误');
    }

    $songId = import_save_text($item['song_id'] ?? null, '歌曲 ID');
    $difficulty = import_save_int($item['difficulty'] ?? null, '难度', 0, 4);
    $score = import_save_int($item['score'] ?? null, '分数', 0, 20000000);
    $shiny = import_save_int($item['shiny_perfect_count'] ?? null, 'Shiny PURE 数', 0, 1000000);
    $perfect = import_save_int($item['perfect_count'] ?? null, 'PURE 数', 0, 1000000);
    $near = import_save_int($item['near_count'] ?? null, 'FAR 数', 0, 1000000);
    $miss = import_save_int($item['miss_count'] ?? null, 'LOST 数', 0, 1000000);
    // health / modifier 是客户端标志值，Python 服务器不做范围限制；
    // 这里只要求是整数，避免官服存档中的特殊值被误判。
    $health = import_save_int($item['health'] ?? 0, 'Health', -9007199254740991, 9007199254740991);
    $modifier = import_save_int($item['modifier'] ?? 0, 'Modifier', -9007199254740991, 9007199254740991);
    $timePlayed = import_save_int($item['time_played'] ?? 0, '游玩时间', 0, 9007199254740991);

    if ($shiny > $perfect) {
        throw new ImportSaveException('Shiny PURE 数不能大于 PURE 数');
    }

    $notes = $perfect + $near + $miss;
    if ($notes <= 0) {
        throw new ImportSaveException('成绩物量不能为 0');
    }

    $expected = 10000000 / $notes * ($perfect + $near / 2) + $shiny;
    if (abs($expected - $score) >= 5) {
        throw new ImportSaveException('分数与物量不匹配（' . $songId . ' / ' . $difficulty . '）');
    }

    return [
        'song_id'             => $songId,
        'difficulty'          => $difficulty,
        'score'               => $score,
        'shiny_perfect_count' => $shiny,
        'perfect_count'       => $perfect,
        'near_count'          => $near,
        'miss_count'          => $miss,
        'health'              => $health,
        'modifier'            => $modifier,
        'time_played'         => $timePlayed,
    ];
}

/** @return array<string, mixed> */
function import_save_lamp(mixed $item): array
{
    if (!is_array($item)) {
        throw new ImportSaveException('Clear 数据格式错误');
    }

    return [
        'song_id'    => import_save_text($item['song_id'] ?? null, '歌曲 ID'),
        'difficulty' => import_save_int($item['difficulty'] ?? null, '难度', 0, 4),
        'clear_type' => import_save_int($item['clear_type'] ?? null, 'Clear 类型', 0, 6),
    ];
}

/** @return array<string, mixed> */
function import_save_unlock(mixed $item): array
{
    if (!is_array($item)) {
        throw new ImportSaveException('解锁进度格式错误');
    }

    return [
        'unlock_key' => import_save_text($item['unlock_key'] ?? null, '解锁键'),
        'complete'   => import_save_int($item['complete'] ?? null, '解锁进度', 0, 1000000),
    ];
}

function import_save_score_key(array $item): string
{
    return 'score:' . $item['song_id'] . '|' . $item['difficulty'];
}

function import_save_lamp_key(array $item): string
{
    return 'lamp:' . $item['song_id'] . '|' . $item['difficulty'];
}

function import_save_unlock_key(array $item): string
{
    return 'unlock:' . $item['unlock_key'];
}

/**
 * 校验并规范化客户端提交的三个数据段。
 *
 * @return array{scores: list<array>, clearlamps: list<array>, unlocklist: list<array>}
 */
function import_save_sections(array $payload): array
{
    $limits = ['scores' => 5000, 'clearlamps' => 2000, 'unlocklist' => 10000];
    $out = ['scores' => [], 'clearlamps' => [], 'unlocklist' => []];

    foreach ($limits as $type => $limit) {
        $raw = $payload[$type] ?? [];
        if (!is_array($raw)) {
            throw new ImportSaveException($type . ' 数据格式错误');
        }
        if (count($raw) > $limit) {
            throw new ImportSaveException($type . ' 数据条数超过限制');
        }

        $map = [];
        foreach ($raw as $item) {
            if ($type === 'scores') {
                $canonical = import_save_score($item);
                $key = import_save_score_key($canonical);
            } elseif ($type === 'clearlamps') {
                $canonical = import_save_lamp($item);
                $key = import_save_lamp_key($canonical);
            } else {
                $canonical = import_save_unlock($item);
                $key = import_save_unlock_key($canonical);
            }
            $map[$key] = $canonical;
        }
        $out[$type] = array_values($map);
    }

    return $out;
}

/**
 * 冲突预览：只读取数据库，不写入。
 *
 * @return array{ok: bool, conflicts: list<array<string,mixed>>, counts: array<string,int>}
 */
function import_save_preview(int $userId, array $payload): array
{
    $incoming = import_save_sections($payload);
    $current = import_save_load($userId);

    $conflicts = [];
    $specs = [
        'scores'     => ['score', 'import_save_score_key'],
        'clearlamps' => ['lamp', 'import_save_lamp_key'],
        'unlocklist' => ['unlock', 'import_save_unlock_key'],
    ];

    foreach ($specs as $type => [$conflictType, $keyFn]) {
        $currentMap = [];
        foreach ($current[$type] as $item) {
            $currentMap[$keyFn($item)] = $item;
        }

        foreach ($incoming[$type] as $item) {
            $key = $keyFn($item);
            if (!isset($currentMap[$key])) {
                continue;
            }
            $entry = [
                'type'      => $conflictType,
                'key'       => $key,
                'current'   => $currentMap[$key],
                'incoming'  => $item,
            ];
            if ($conflictType !== 'unlock') {
                $entry['song_id'] = $item['song_id'];
                $entry['difficulty'] = $item['difficulty'];
            } else {
                $entry['unlock_key'] = $item['unlock_key'];
            }
            $conflicts[] = $entry;
        }
    }

    return [
        'ok'        => true,
        'conflicts' => $conflicts,
        'counts'    => [
            'scores'     => count($incoming['scores']),
            'clearlamps' => count($incoming['clearlamps']),
            'unlocklist' => count($incoming['unlocklist']),
        ],
    ];
}

function import_save_json(array $list): string
{
    $json = json_encode(['' => array_values($list)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new ImportSaveException('存档数据编码失败');
    }
    return $json;
}

/** 生成一个 UUID v4，用作新的 install id */
function import_save_new_install_id(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
}

/**
 * 导入后微调 installid_data：把现有值中任意一位数字换成另一位数字，
 * 避免与官服原安装标识完全相同。没有可用值时生成新的 UUID。
 */
function import_save_perturb_install_id(?string $raw): string
{
    $value = '';
    if ($raw !== null && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['val']) && is_string($decoded['val'])) {
            $value = $decoded['val'];
        }
    }

    if ($value === '') {
        $value = import_save_new_install_id();
    } else {
        $position = -1;
        for ($i = strlen($value) - 1; $i >= 0; $i--) {
            if ($value[$i] >= '0' && $value[$i] <= '9') {
                $position = $i;
                break;
            }
        }

        if ($position >= 0) {
            $digit = $value[$position];
            $value[$position] = $digit === '9' ? '8' : (string)((int)$digit + 1);
        } else {
            // 理论上 UUID 一定包含数字；兜底时把最后一位替换成数字，保证值不同
            $value = substr($value, 0, -1) . '0';
        }
    }

    return json_encode(['val' => $value], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/**
 * 提交：重新读取数据库，按覆盖集合合并，然后写回 user_save。
 *
 * @return array{ok: bool, added: int, overwritten: int, skipped: int}
 */
function import_save_commit(int $userId, array $payload): array
{
    $incoming = import_save_sections($payload);

    $overwriteRaw = $payload['overwrite'] ?? [];
    if (!is_array($overwriteRaw)) {
        throw new ImportSaveException('覆盖选择格式错误');
    }
    $overwrite = [];
    foreach ($overwriteRaw as $key) {
        if (is_string($key) && $key !== '') {
            $overwrite[$key] = true;
        }
        if (count($overwrite) > 20000) {
            break;
        }
    }

    $db = app_db();
    $db->beginTransaction();

    try {
        $current = import_save_load($userId);
        $added = 0;
        $overwritten = 0;
        $skipped = 0;
        $changed = ['scores' => false, 'clearlamps' => false, 'unlocklist' => false];

        $specs = [
            'scores'     => 'import_save_score_key',
            'clearlamps' => 'import_save_lamp_key',
            'unlocklist' => 'import_save_unlock_key',
        ];

        $merged = [
            'scores'     => $current['scores'],
            'clearlamps' => $current['clearlamps'],
            'unlocklist' => $current['unlocklist'],
        ];

        foreach ($specs as $type => $keyFn) {
            if ($incoming[$type] === []) {
                continue;
            }

            $map = [];
            foreach ($current[$type] as $item) {
                $map[$keyFn($item)] = $item;
            }

            foreach ($incoming[$type] as $item) {
                $key = $keyFn($item);
                if (isset($map[$key])) {
                    if (isset($overwrite[$key])) {
                        $map[$key] = $item;
                        $overwritten++;
                        $changed[$type] = true;
                    } else {
                        $skipped++;
                    }
                } else {
                    $map[$key] = $item;
                    $added++;
                    $changed[$type] = true;
                }
            }

            if ($changed[$type]) {
                $merged[$type] = array_values($map);
            }
        }

        if (!$changed['scores'] && !$changed['clearlamps'] && !$changed['unlocklist']) {
            $db->rollBack();
            return ['ok' => true, 'added' => 0, 'overwritten' => 0, 'skipped' => $skipped];
        }

        $now = (int)round(microtime(true) * 1000);
        $installId = import_save_perturb_install_id(
            $current['exists'] ? (string)($current['row']['installid_data'] ?? '') : null
        );

        if (!$current['exists']) {
            $stmt = $db->prepare(
                'INSERT INTO user_save
                    (user_id, scores_data, clearlamps_data, clearedsongs_data, unlocklist_data,
                     installid_data, devicemodelname_data, story_data, createdAt, finalestate_data)
                 VALUES
                    (:user_id, :scores, :clearlamps, :clearedsongs, :unlocklist,
                     :installid, :devicemodel, :story, :created_at, :finalestate)'
            );
            $stmt->execute([
                ':user_id'      => $userId,
                ':scores'       => $changed['scores'] ? import_save_json($merged['scores']) : import_save_empty(),
                ':clearlamps'   => $changed['clearlamps'] ? import_save_json($merged['clearlamps']) : import_save_empty(),
                ':clearedsongs' => import_save_empty(),
                ':unlocklist'   => $changed['unlocklist'] ? import_save_json($merged['unlocklist']) : import_save_empty(),
                ':installid'    => $installId,
                ':devicemodel'  => '{"val":""}',
                ':story'        => import_save_empty(),
                ':created_at'   => $now,
                ':finalestate'  => '',
            ]);
        } else {
            $sets = [];
            $params = [':user_id' => $userId, ':created_at' => $now, ':installid' => $installId];
            if ($changed['scores']) {
                $sets[] = 'scores_data = :scores';
                $params[':scores'] = import_save_json($merged['scores']);
            }
            if ($changed['clearlamps']) {
                $sets[] = 'clearlamps_data = :clearlamps';
                $params[':clearlamps'] = import_save_json($merged['clearlamps']);
            }
            if ($changed['unlocklist']) {
                $sets[] = 'unlocklist_data = :unlocklist';
                $params[':unlocklist'] = import_save_json($merged['unlocklist']);
            }
            $sets[] = 'installid_data = :installid';
            $sets[] = 'createdAt = :created_at';

            $db->prepare('UPDATE user_save SET ' . implode(', ', $sets) . ' WHERE user_id = :user_id')
                ->execute($params);
        }

        $db->commit();
        return ['ok' => true, 'added' => $added, 'overwritten' => $overwritten, 'skipped' => $skipped];
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

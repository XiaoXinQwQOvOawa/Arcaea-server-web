<?php
declare(strict_types=1);

/**
 * 管理后台 · 歌曲 / 角色 / 物品 / 购买 / 奖励 / 兑换码
 *
 * 由旧版 Flask web 管理页迁移而来。
 */

require_once __DIR__ . '/bootstrap.php';

/* ============================ 歌曲 ============================ */

/** @return list<array<string, mixed>> */
function admin_chart_list(string $search = ''): array
{
    try {
        $sql = 'SELECT * FROM chart';
        $params = [];
        $search = trim($search);
        if ($search !== '') {
            $sql .= ' WHERE song_id LIKE :q OR name LIKE :q';
            $params[':q'] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        }
        $sql .= ' ORDER BY song_id';

        $stmt = app_db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        foreach ($rows as &$row) {
            foreach (['rating_pst', 'rating_prs', 'rating_ftr', 'rating_byn', 'rating_etr'] as $key) {
                $value = (int)($row[$key] ?? -1);
                $row[$key] = $value > 0 ? $value / 10 : null;
            }
        }
        unset($row);

        return $rows;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array{0: bool, 1: string} */
function admin_song_add(string $songId, string $name, array $ratings): array
{
    $songId = trim($songId);
    $name = trim($name);
    if ($songId === '' || $name === '') {
        return [false, '歌曲 ID 和名称不能为空'];
    }

    if (function_exists('mb_substr')) {
        $songId = mb_substr($songId, 0, 200);
        $name = mb_substr($name, 0, 200);
    } else {
        $songId = substr($songId, 0, 200);
        $name = substr($name, 0, 200);
    }

    $values = [];
    foreach (['rating_pst', 'rating_prs', 'rating_ftr', 'rating_byn', 'rating_etr'] as $key) {
        $raw = trim((string)($ratings[$key] ?? ''));
        if ($raw !== '' && is_numeric($raw) && (float)$raw >= 0) {
            $values[] = (int)((float)$raw * 10);
        } else {
            $values[] = -1;
        }
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM chart WHERE song_id = :sid');
        $stmt->execute([':sid' => $songId]);
        if ($stmt->fetch()) {
            return [false, '歌曲已存在'];
        }

        $db->prepare(
            'INSERT INTO chart (song_id, name, rating_pst, rating_prs, rating_ftr, rating_byn, rating_etr)
             VALUES (:sid, :name, :pst, :prs, :ftr, :byn, :etr)'
        )->execute([
            ':sid'  => $songId,
            ':name' => $name,
            ':pst'  => $values[0],
            ':prs'  => $values[1],
            ':ftr'  => $values[2],
            ':byn'  => $values[3],
            ':etr'  => $values[4],
        ]);
    } catch (Throwable $e) {
        return [false, '歌曲添加失败，请稍后重试'];
    }

    return [true, '歌曲添加成功'];
}

/** @return array{0: bool, 1: string} */
function admin_song_delete(string $songId): array
{
    $songId = trim($songId);
    if ($songId === '') {
        return [false, '请输入歌曲 ID'];
    }

    try {
        $stmt = app_db()->prepare('DELETE FROM chart WHERE song_id = :sid');
        $stmt->execute([':sid' => $songId]);
        return $stmt->rowCount() > 0 ? [true, '歌曲删除成功'] : [false, '歌曲不存在'];
    } catch (Throwable $e) {
        return [false, '歌曲删除失败，请稍后重试'];
    }
}

/**
 * 单谱面排行榜。
 *
 * @return array{0: ?array, 1: list<array>, 2: ?string} [歌曲, 成绩列表, 错误]
 */
function admin_chart_top(string $songQuery, int $difficulty): array
{
    $songQuery = trim($songQuery);
    if ($songQuery === '') {
        return [null, [], '请输入歌曲 ID'];
    }
    if ($difficulty < 0 || $difficulty > 4) {
        $difficulty = 0;
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT song_id, name FROM chart WHERE song_id LIKE :q LIMIT 1');
        $stmt->execute([':q' => '%' . str_replace(['%', '_'], ['\\%', '\\_'], $songQuery) . '%']);
        $song = $stmt->fetch();
        if ($song === false) {
            return [null, [], '没有找到这个歌曲'];
        }

        $stmt = $db->prepare(
            'SELECT b.*, u.name
             FROM best_score b
             LEFT JOIN user u ON u.user_id = b.user_id
             WHERE b.song_id = :sid AND b.difficulty = :difficulty
             ORDER BY b.score DESC, b.time_played DESC'
        );
        $stmt->execute([':sid' => $song['song_id'], ':difficulty' => $difficulty]);
        $rows = $stmt->fetchAll();

        $rank = 0;
        foreach ($rows as &$row) {
            $rank++;
            $row['rank'] = $rank;
            $row['score'] = (int)($row['score'] ?? 0);
            $row['perfect_count'] = (int)($row['perfect_count'] ?? 0);
            $row['shiny_perfect_count'] = (int)($row['shiny_perfect_count'] ?? 0);
            $row['near_count'] = (int)($row['near_count'] ?? 0);
            $row['miss_count'] = (int)($row['miss_count'] ?? 0);
            $row['best_clear_type'] = (int)($row['best_clear_type'] ?? 0);
            $row['clear_type'] = (int)($row['clear_type'] ?? 0);
            $row['time_played'] = (int)($row['time_played'] ?? 0);
        }
        unset($row);

        return [$song, $rows, null];
    } catch (Throwable $e) {
        return [null, [], '查询失败，请稍后重试'];
    }
}

/* ============================ 角色 ============================ */

/** @return list<string> */
function admin_skill_ids(): array
{
    return [
        'No_skill', 'audio_gcemptyhit_pack_groovecoaster', 'ayu_uncap', 'challenge_fullcombo_0gauge',
        'combo_100-frag_1', 'eto_uncap', 'frag_plus_10_pack_stellights', 'frag_plus_5_side_conflict',
        'frag_plus_5_side_light', 'frag_rng_ayu', 'frags_kou', 'frags_nami',
        'frags_nono', 'frags_ongeki', 'frags_ongeki_hard', 'frags_ongeki_slash',
        'frags_preferred_song', 'frags_yume', 'gauge_areus', 'gauge_chuni',
        'gauge_easy', 'gauge_easy|frag_plus_15_pst&prs', 'gauge_easy|note_mirror', 'gauge_exhaustion',
        'gauge_hard', 'gauge_hard|fail_frag_minus_100', 'gauge_hard|note_mirror', 'gauge_haruna',
        'gauge_ilith_summer', 'gauge_isabelle', 'gauge_overflow', 'gauge_pandora',
        'gauge_regulus', 'gauge_safe_10', 'gauge_saya', 'gauge_seele',
        'gauge_tempest', 'gaugestart_30|gaugegain_70', 'ilith_awakened_skill', 'kantandeshou',
        'luna_uncap', 'note_mirror', 'note_mirror|visual_hide_far', 'omatsuri_daynight',
        'scoreclear_aa|visual_scoregauge', 'shirabe_entry_fee', 'skill_acid', 'skill_aichan',
        'skill_amane', 'skill_chinatsu', 'skill_doroc_uncap', 'skill_elizabeth',
        'skill_eto_hoppe', 'skill_fatalis', 'skill_frag_doubled_after_earning_X', 'skill_hikari_clear',
        'skill_hikari_selene', 'skill_hikari_tairitsu_debut', 'skill_hikari_vanessa', 'skill_hp_slow_drain',
        'skill_hprate_based_on_hp', 'skill_ilith_halloween', 'skill_ilith_ivy', 'skill_insight_konzetsu',
        'skill_kanae_midsummer', 'skill_kanae_uncap', 'skill_kou_winter', 'skill_lagrange',
        'skill_lily', 'skill_lost_to_85', 'skill_luin', 'skill_luin_uncap',
        'skill_luna_ilot', 'skill_maya', 'skill_maya_uncap', 'skill_mika',
        'skill_milk', 'skill_mithra', 'skill_nai', 'skill_nami_sui',
        'skill_nami_twilight', 'skill_nell', 'skill_nonoka', 'skill_nonoka_uncap',
        'skill_reunion', 'skill_salt', 'skill_saya_konzetsu', 'skill_saya_uncap',
        'skill_selene', 'skill_shama', 'skill_shikoku', 'skill_stream_palette',
        'skill_tairitsu_fail', 'skill_toa', 'skill_tsumugi', 'skill_vita',
        'skill_vita_arc', 'sometimes(note_mirror|frag_plus_5)', 'visual_ghost_skynotes', 'visual_hide_hp',
        'visual_ink', 'visual_tomato_pack_tonesphere',
    ];
}

/** @return list<array<string, mixed>> */
function admin_character_list(): array
{
    try {
        return app_db()->query('SELECT * FROM characters ORDER BY character_id')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * 修改角色。
 *
 * @return array{0: bool, 1: string}
 */
function admin_character_edit(int $characterId, ?int $level, ?string $skillId, ?string $skillIdUncap): array
{
    if ($characterId < 0) {
        return [false, '角色 ID 不正确'];
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM characters WHERE character_id = :id');
        $stmt->execute([':id' => $characterId]);
        if (!$stmt->fetch()) {
            return [false, '角色不存在'];
        }

        $sets = [];
        $params = [':id' => $characterId];
        if ($level !== null) {
            $sets[] = 'max_level = :level';
            $params[':level'] = $level;
        }
        if ($skillId !== null) {
            $sets[] = 'skill_id = :skill_id';
            $params[':skill_id'] = $skillId === 'No_skill' ? '' : $skillId;
        }
        if ($skillIdUncap !== null) {
            $sets[] = 'skill_id_uncap = :skill_id_uncap';
            $params[':skill_id_uncap'] = $skillIdUncap === 'No_skill' ? '' : $skillIdUncap;
        }

        if ($sets === []) {
            return [false, '没有需要修改的内容'];
        }

        $db->prepare('UPDATE characters SET ' . implode(', ', $sets) . ' WHERE character_id = :id')
            ->execute($params);

        return [true, '角色修改成功'];
    } catch (Throwable $e) {
        return [false, '角色修改失败，请稍后重试'];
    }
}

/** 用 character 表重建所有用户的 user_char_full */
function admin_sync_user_char_full(): int
{
    $db = app_db();
    try {
        $db->beginTransaction();
        $db->exec('DELETE FROM user_char_full');
        $db->exec(
            "INSERT INTO user_char_full
                (user_id, character_id, level, exp, is_uncapped, is_uncapped_override, skill_flag)
             SELECT u.user_id, c.character_id, c.max_level,
                    CASE WHEN c.max_level = 30 THEN 25000 ELSE 10000 END,
                    c.is_uncapped, 0, 0
             FROM user u CROSS JOIN characters c"
        );
        $count = (int)$db->query('SELECT COUNT(*) FROM user_char_full')->fetchColumn();
        $db->commit();
        return $count;
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        return 0;
    }
}

/* ============================ 物品 ============================ */

/** @return list<array<string, mixed>> */
function admin_item_list(): array
{
    try {
        return app_db()->query('SELECT * FROM item ORDER BY type, item_id')->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array{0: bool, 1: string} */
function admin_item_add(string $itemId, string $type, bool $available): array
{
    $itemId = trim($itemId);
    $type = trim($type);
    if ($itemId === '' || $type === '') {
        return [false, '物品 ID 和类型不能为空'];
    }
    if (function_exists('mb_substr')) {
        $itemId = mb_substr($itemId, 0, 200);
        $type = mb_substr($type, 0, 50);
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM item WHERE item_id = :item_id AND type = :type');
        $stmt->execute([':item_id' => $itemId, ':type' => $type]);
        if ($stmt->fetch()) {
            return [false, '物品已存在'];
        }

        $db->prepare('INSERT INTO item (item_id, type, is_available) VALUES (:item_id, :type, :available)')
            ->execute([':item_id' => $itemId, ':type' => $type, ':available' => $available ? 1 : 0]);

        return [true, '物品添加成功'];
    } catch (Throwable $e) {
        return [false, '物品添加失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_item_delete(string $itemId, string $type): array
{
    $itemId = trim($itemId);
    $type = trim($type);
    if ($itemId === '' || $type === '') {
        return [false, '物品 ID 和类型不能为空'];
    }

    try {
        $stmt = app_db()->prepare('DELETE FROM item WHERE item_id = :item_id AND type = :type');
        $stmt->execute([':item_id' => $itemId, ':type' => $type]);
        return $stmt->rowCount() > 0 ? [true, '物品删除成功'] : [false, '物品不存在'];
    } catch (Throwable $e) {
        return [false, '物品删除失败，请稍后重试'];
    }
}

/* ============================ 购买 ============================ */

/** @return list<array<string, mixed>> */
function admin_purchase_list(): array
{
    try {
        $db = app_db();
        $purchases = $db->query('SELECT * FROM purchase ORDER BY purchase_name')->fetchAll();
        $itemsStmt = $db->prepare('SELECT * FROM purchase_item WHERE purchase_name = :name');

        foreach ($purchases as &$purchase) {
            $itemsStmt->execute([':name' => $purchase['purchase_name']]);
            $purchase['items'] = $itemsStmt->fetchAll();
        }
        unset($purchase);

        return $purchases;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array{0: bool, 1: string} */
function admin_purchase_add(
    string $name,
    ?int $price,
    ?int $origPrice,
    ?int $discountFrom,
    ?int $discountTo,
    string $discountReason
): array {
    $name = trim($name);
    if ($name === '') {
        return [false, '购买项目名称不能为空'];
    }
    if (function_exists('mb_substr')) {
        $name = mb_substr($name, 0, 200);
    }

    $reason = $discountReason === 'anni5tix' ? 'anni5tix' : '0';

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM purchase WHERE purchase_name = :name');
        $stmt->execute([':name' => $name]);
        if ($stmt->fetch()) {
            return [false, '购买项目已存在'];
        }

        $db->prepare(
            'INSERT INTO purchase (purchase_name, price, orig_price, discount_from, discount_to, discount_reason)
             VALUES (:name, :price, :orig_price, :discount_from, :discount_to, :reason)'
        )->execute([
            ':name'          => $name,
            ':price'         => $price,
            ':orig_price'    => $origPrice,
            ':discount_from' => $discountFrom ?? -1,
            ':discount_to'   => $discountTo ?? -1,
            ':reason'        => $reason,
        ]);

        return [true, '购买项目添加成功'];
    } catch (Throwable $e) {
        return [false, '购买项目添加失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_purchase_delete(string $name): array
{
    $name = trim($name);
    if ($name === '') {
        return [false, '请输入购买项目名称'];
    }

    try {
        $db = app_db();
        $db->beginTransaction();
        $stmt = $db->prepare('DELETE FROM purchase WHERE purchase_name = :name');
        $stmt->execute([':name' => $name]);
        $deleted = $stmt->rowCount();
        $db->prepare('DELETE FROM purchase_item WHERE purchase_name = :name')->execute([':name' => $name]);
        $db->commit();

        return $deleted > 0 ? [true, '购买项目删除成功'] : [false, '购买项目不存在'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '购买项目删除失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_purchase_item_add(string $name, string $itemId, string $type, int $amount): array
{
    $name = trim($name);
    $itemId = trim($itemId);
    $type = trim($type);
    if ($name === '' || $itemId === '' || $type === '') {
        return [false, '购买项目、物品 ID 和类型不能为空'];
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM purchase WHERE purchase_name = :name');
        $stmt->execute([':name' => $name]);
        if (!$stmt->fetch()) {
            return [false, '购买项目不存在'];
        }

        $stmt = $db->prepare('SELECT 1 FROM item WHERE item_id = :item_id AND type = :type');
        $stmt->execute([':item_id' => $itemId, ':type' => $type]);
        if (!$stmt->fetch()) {
            return [false, '物品不存在'];
        }

        $stmt = $db->prepare(
            'SELECT 1 FROM purchase_item WHERE purchase_name = :name AND item_id = :item_id AND type = :type'
        );
        $stmt->execute([':name' => $name, ':item_id' => $itemId, ':type' => $type]);
        if ($stmt->fetch()) {
            return [false, '该购买项目已经包含这个物品'];
        }

        $db->prepare(
            'INSERT INTO purchase_item (purchase_name, item_id, type, amount)
             VALUES (:name, :item_id, :type, :amount)'
        )->execute([
            ':name'    => $name,
            ':item_id' => $itemId,
            ':type'    => $type,
            ':amount'  => $amount,
        ]);

        return [true, '购买项目物品添加成功'];
    } catch (Throwable $e) {
        return [false, '添加失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_purchase_item_delete(string $name, string $itemId, string $type): array
{
    try {
        $stmt = app_db()->prepare(
            'DELETE FROM purchase_item WHERE purchase_name = :name AND item_id = :item_id AND type = :type'
        );
        $stmt->execute([':name' => $name, ':item_id' => $itemId, ':type' => $type]);
        return $stmt->rowCount() > 0 ? [true, '购买项目物品删除成功'] : [false, '购买项目物品不存在'];
    } catch (Throwable $e) {
        return [false, '删除失败，请稍后重试'];
    }
}

/* ============================ 奖励 ============================ */

/** @return list<array<string, mixed>> */
function admin_present_list(): array
{
    try {
        $db = app_db();
        $presents = $db->query('SELECT * FROM present ORDER BY present_id')->fetchAll();
        $itemsStmt = $db->prepare('SELECT * FROM present_item WHERE present_id = :id');

        foreach ($presents as &$present) {
            $itemsStmt->execute([':id' => $present['present_id']]);
            $present['items'] = $itemsStmt->fetchAll();
        }
        unset($present);

        return $presents;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return array{0: bool, 1: string} */
function admin_present_add(
    string $presentId,
    int $expireTs,
    string $description,
    string $itemId,
    string $type,
    int $amount
): array {
    $presentId = trim($presentId);
    $description = trim($description);
    $itemId = trim($itemId);
    $type = trim($type);

    if ($presentId === '' || $description === '' || $itemId === '' || $type === '') {
        return [false, '奖励 ID、描述、物品 ID 和类型不能为空'];
    }
    if ($expireTs <= 0) {
        return [false, '过期时间不正确'];
    }
    if ($amount < 1) {
        $amount = 1;
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM present WHERE present_id = :id');
        $stmt->execute([':id' => $presentId]);
        if ($stmt->fetch()) {
            return [false, '奖励已存在'];
        }

        $stmt = $db->prepare('SELECT 1 FROM item WHERE item_id = :item_id AND type = :type');
        $stmt->execute([':item_id' => $itemId, ':type' => $type]);
        if (!$stmt->fetch()) {
            return [false, '物品不存在'];
        }

        $db->beginTransaction();
        $db->prepare('INSERT INTO present (present_id, expire_ts, description) VALUES (:id, :expire, :desc)')
            ->execute([':id' => $presentId, ':expire' => $expireTs, ':desc' => $description]);
        $db->prepare(
            'INSERT INTO present_item (present_id, item_id, type, amount) VALUES (:id, :item_id, :type, :amount)'
        )->execute([':id' => $presentId, ':item_id' => $itemId, ':type' => $type, ':amount' => $amount]);
        $db->commit();

        return [true, '奖励添加成功'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '奖励添加失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_present_delete(string $presentId): array
{
    $presentId = trim($presentId);
    if ($presentId === '') {
        return [false, '请输入奖励 ID'];
    }

    try {
        $db = app_db();
        $db->beginTransaction();
        $stmt = $db->prepare('DELETE FROM present WHERE present_id = :id');
        $stmt->execute([':id' => $presentId]);
        $deleted = $stmt->rowCount();
        $db->prepare('DELETE FROM user_present WHERE present_id = :id')->execute([':id' => $presentId]);
        $db->prepare('DELETE FROM present_item WHERE present_id = :id')->execute([':id' => $presentId]);
        $db->commit();

        return $deleted > 0 ? [true, '奖励删除成功'] : [false, '奖励不存在'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '奖励删除失败，请稍后重试'];
    }
}

/**
 * 分发奖励：userId 为 null 时发给全部玩家。
 *
 * @return array{0: bool, 1: string}
 */
function admin_present_deliver(?int $userId, string $presentId): array
{
    $presentId = trim($presentId);
    if ($presentId === '') {
        return [false, '请输入奖励 ID'];
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM present WHERE present_id = :id');
        $stmt->execute([':id' => $presentId]);
        if (!$stmt->fetch()) {
            return [false, '奖励不存在'];
        }

        $db->beginTransaction();
        if ($userId === null) {
            $db->prepare('DELETE FROM user_present WHERE present_id = :id')->execute([':id' => $presentId]);
            $stmt = $db->prepare(
                'INSERT IGNORE INTO user_present (user_id, present_id)
                 SELECT user_id, :id FROM user'
            );
            $stmt->execute([':id' => $presentId]);
            $count = $stmt->rowCount();
            $db->commit();
            return [true, '已向 ' . $count . ' 位玩家分发奖励'];
        }

        $stmt = $db->prepare('INSERT IGNORE INTO user_present (user_id, present_id) VALUES (:uid, :id)');
        $stmt->execute([':uid' => $userId, ':id' => $presentId]);
        $db->commit();
        return [true, '奖励分发成功'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '奖励分发失败，请稍后重试'];
    }
}

/* ============================ 兑换码 ============================ */

/** @return list<array<string, mixed>> */
function admin_redeem_list(): array
{
    try {
        $db = app_db();
        $redeems = $db->query('SELECT * FROM redeem ORDER BY code')->fetchAll();
        $itemsStmt = $db->prepare('SELECT * FROM redeem_item WHERE code = :code');

        foreach ($redeems as &$redeem) {
            $itemsStmt->execute([':code' => $redeem['code']]);
            $redeem['items'] = $itemsStmt->fetchAll();
        }
        unset($redeem);

        return $redeems;
    } catch (Throwable $e) {
        return [];
    }
}

/** @return list<array<string, mixed>> */
function admin_redeem_users(string $code): array
{
    try {
        $stmt = app_db()->prepare(
            'SELECT user_id, name, user_code
             FROM user
             WHERE user_id IN (SELECT user_id FROM user_redeem WHERE code = :code)
             ORDER BY user_id'
        );
        $stmt->execute([':code' => $code]);
        return $stmt->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
}

function admin_random_code(int $length = 10): string
{
    $chars = 'AaBbCcDdEeFfGgHhIiJjKkLlMmNnOoPpQqRrSsTtUuVvWwXxYyZz0123456789';
    $max = strlen($chars) - 1;
    $code = '';
    for ($i = 0; $i < $length; $i++) {
        $code .= $chars[random_int(0, $max)];
    }
    return $code;
}

/**
 * 添加兑换码：指定 code 或批量随机生成。
 *
 * @return array{0: bool, 1: string}
 */
function admin_redeem_add(
    string $code,
    int $amount,
    int $redeemType,
    string $itemId,
    string $itemType,
    int $itemAmount
): array {
    $code = trim($code);
    $itemId = trim($itemId);
    $itemType = trim($itemType);
    $redeemType = $redeemType === 1 ? 1 : 0;
    if ($itemAmount < 1) {
        $itemAmount = 1;
    }
    if ($itemId === '' || $itemType === '') {
        return [false, '物品 ID 和类型不能为空'];
    }
    if ($code !== '' && $amount > 0) {
        return [false, '只能使用一种添加方式'];
    }
    if ($code === '' && $amount <= 0) {
        return [false, '请输入兑换码或生成数量'];
    }
    if ($code !== '') {
        $len = strlen($code);
        if ($len < 10 || $len > 20) {
            return [false, '兑换码长度需为 10-20 个字符'];
        }
    }
    if ($amount > 1000) {
        return [false, '批量生成数量不能超过 1000'];
    }

    try {
        $db = app_db();
        $stmt = $db->prepare('SELECT 1 FROM item WHERE item_id = :item_id AND type = :type');
        $stmt->execute([':item_id' => $itemId, ':type' => $itemType]);
        if (!$stmt->fetch()) {
            return [false, '物品不存在'];
        }

        $db->beginTransaction();
        $insertRedeem = $db->prepare('INSERT INTO redeem (code, type) VALUES (:code, :type)');
        $insertItem = $db->prepare(
            'INSERT INTO redeem_item (code, item_id, type, amount) VALUES (:code, :item_id, :type, :amount)'
        );

        if ($code !== '') {
            $stmt = $db->prepare('SELECT 1 FROM redeem WHERE code = :code');
            $stmt->execute([':code' => $code]);
            if ($stmt->fetch()) {
                $db->rollBack();
                return [false, '兑换码已存在'];
            }
            $insertRedeem->execute([':code' => $code, ':type' => $redeemType]);
            $insertItem->execute([
                ':code' => $code, ':item_id' => $itemId, ':type' => $itemType, ':amount' => $itemAmount,
            ]);
            $db->commit();
            return [true, '兑换码添加成功'];
        }

        $created = 0;
        $attempts = 0;
        $check = $db->prepare('SELECT 1 FROM redeem WHERE code = :code');
        while ($created < $amount && $attempts < $amount * 30 + 100) {
            $attempts++;
            $newCode = admin_random_code(10);
            $check->execute([':code' => $newCode]);
            if ($check->fetch()) {
                continue;
            }
            $insertRedeem->execute([':code' => $newCode, ':type' => $redeemType]);
            $insertItem->execute([
                ':code' => $newCode, ':item_id' => $itemId, ':type' => $itemType, ':amount' => $itemAmount,
            ]);
            $created++;
        }
        $db->commit();

        return $created > 0
            ? [true, '成功生成 ' . $created . ' 个兑换码']
            : [false, '生成失败，请重试'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '兑换码添加失败，请稍后重试'];
    }
}

/** @return array{0: bool, 1: string} */
function admin_redeem_delete(string $code): array
{
    $code = trim($code);
    if ($code === '') {
        return [false, '请输入兑换码'];
    }

    try {
        $db = app_db();
        $db->beginTransaction();
        $stmt = $db->prepare('DELETE FROM redeem WHERE code = :code');
        $stmt->execute([':code' => $code]);
        $deleted = $stmt->rowCount();
        $db->prepare('DELETE FROM user_redeem WHERE code = :code')->execute([':code' => $code]);
        $db->prepare('DELETE FROM redeem_item WHERE code = :code')->execute([':code' => $code]);
        $db->commit();

        return $deleted > 0 ? [true, '兑换码删除成功'] : [false, '兑换码不存在'];
    } catch (Throwable $e) {
        if (isset($db) && $db instanceof PDO && $db->inTransaction()) {
            $db->rollBack();
        }
        return [false, '兑换码删除失败，请稍后重试'];
    }
}

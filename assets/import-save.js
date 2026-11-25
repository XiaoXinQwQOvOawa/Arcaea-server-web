/* Arcaea Server · 官服数据导入（st3 / un 本地解析） */
(function () {
    'use strict';

    var app = document.getElementById('import-app');
    if (!app) {
        return;
    }

    var endpoint = app.getAttribute('data-endpoint') || '';
    var csrf = app.getAttribute('data-csrf') || '';
    var wasmUrl = app.getAttribute('data-wasm-url') || '';

    var st3Input = document.getElementById('st3-file');
    var unInput = document.getElementById('un-file');
    var st3Name = document.getElementById('st3-file-name');
    var unName = document.getElementById('un-file-name');
    var statusBox = document.getElementById('import-parse-status');
    var dataCard = document.getElementById('import-data-card');
    var sectionsBox = document.getElementById('import-sections');
    var totalCount = document.getElementById('import-total-count');
    var previewBtn = document.getElementById('import-preview');
    var selectAllBox = document.getElementById('import-select-all');
    var conflictCard = document.getElementById('import-conflict-card');
    var conflictCount = document.getElementById('import-conflict-count');
    var conflictsBox = document.getElementById('import-conflicts');
    var confirmBtn = document.getElementById('import-confirm');
    var backBtn = document.getElementById('import-back');
    var resultCard = document.getElementById('import-result-card');
    var resultBox = document.getElementById('import-result');

    var state = {
        sqlPromise: null,
        scores: [],
        clearlamps: [],
        unlocklist: [],
        pending: null,
        conflicts: []
    };

    var difficultyNames = ['PST', 'PRS', 'FTR', 'BYD', 'ETR'];
    var clearNames = ['Track Lost', 'Normal Clear', 'Full Recall', 'Pure Memory', 'Easy Clear', 'Hard Clear', 'Unknown'];

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined && text !== null) {
            node.textContent = String(text);
        }
        return node;
    }

    function setStatus(message, type) {
        statusBox.className = 'import-status' + (type ? ' is-' + type : '');
        statusBox.textContent = message || '';
    }

    function setBusy(button, busy, label) {
        if (!button) {
            return;
        }
        if (busy) {
            button.dataset.original = button.textContent;
            button.disabled = true;
            button.textContent = label || '处理中…';
        } else {
            button.disabled = false;
            button.textContent = button.dataset.original || label || button.textContent;
        }
    }

    function number(value, fallback) {
        var n = Number(value);
        return Number.isFinite(n) ? n : (fallback || 0);
    }

    function normalizeTime(value) {
        var n = Math.trunc(number(value, 0));
        if (n < 0) {
            return 0;
        }
        // 少数版本会把毫秒写进 date 字段
        if (n > 100000000000) {
            n = Math.floor(n / 1000);
        }
        return n;
    }

    function formatTime(seconds) {
        if (!seconds || seconds <= 0) {
            return '—';
        }
        try {
            return new Date(seconds * 1000).toLocaleString();
        } catch (e) {
            return String(seconds);
        }
    }

    function difficultyName(value) {
        return difficultyNames[value] || ('D' + value);
    }

    function difficultyClass(value) {
        return ['is-pst', 'is-prs', 'is-ftr', 'is-byd', 'is-etr'][value] || '';
    }

    function clearName(value) {
        return clearNames[value] || ('Clear ' + value);
    }

    function scoreKey(item) {
        return 'score:' + item.song_id + '|' + item.difficulty;
    }

    function lampKey(item) {
        return 'lamp:' + item.song_id + '|' + item.difficulty;
    }

    function unlockKey(item) {
        return 'unlock:' + item.unlock_key;
    }

    function validScore(item) {
        if (!item.song_id || item.difficulty < 0 || item.difficulty > 4) {
            return false;
        }
        if (item.score < 0 || item.score > 20000000) {
            return false;
        }
        var counts = [item.shiny_perfect_count, item.perfect_count, item.near_count, item.miss_count];
        for (var i = 0; i < counts.length; i++) {
            if (counts[i] < 0 || counts[i] > 1000000) {
                return false;
            }
        }
        if (item.shiny_perfect_count > item.perfect_count) {
            return false;
        }
        var notes = item.perfect_count + item.near_count + item.miss_count;
        if (notes <= 0) {
            return false;
        }
        var expected = 10000000 / notes * (item.perfect_count + item.near_count / 2) + item.shiny_perfect_count;
        return Math.abs(expected - item.score) < 5;
    }

    /* ============================ st3 ============================ */

    function loadSql() {
        if (!state.sqlPromise) {
            if (typeof window.initSqlJs !== 'function') {
                return Promise.reject(new Error('sql.js 未加载'));
            }
            state.sqlPromise = window.initSqlJs({
                locateFile: function () {
                    return wasmUrl;
                }
            });
        }
        return state.sqlPromise;
    }

    async function parseSt3(file) {
        var buffer = await file.arrayBuffer();
        var head = new Uint8Array(buffer, 0, Math.min(16, buffer.byteLength));
        var header = '';
        for (var i = 0; i < head.length; i++) {
            header += String.fromCharCode(head[i]);
        }
        if (header !== 'SQLite format 3\u0000') {
            throw new Error('不是有效的 st3 SQLite 数据库');
        }

        var SQL = await loadSql();
        var db = new SQL.Database(new Uint8Array(buffer));
        var scores = [];
        var lamps = [];
        var invalidScores = 0;
        var duplicateScores = 0;

        try {
            var scoreRes = db.exec("SELECT songId, songDifficulty, score, shinyPerfectCount, perfectCount, nearCount, missCount, modifier, health, date FROM scores");
            var rows = scoreRes.length ? scoreRes[0].values : [];
            var scoreMap = {};

            for (var r = 0; r < rows.length; r++) {
                var row = rows[r];
                var item = {
                    song_id: String(row[0] || '').trim(),
                    difficulty: Math.trunc(number(row[1], -1)),
                    score: Math.trunc(number(row[2], -1)),
                    shiny_perfect_count: Math.trunc(number(row[3], 0)),
                    perfect_count: Math.trunc(number(row[4], 0)),
                    near_count: Math.trunc(number(row[5], 0)),
                    miss_count: Math.trunc(number(row[6], 0)),
                    modifier: Math.trunc(number(row[7], 0)),
                    health: Math.trunc(number(row[8], 0)),
                    time_played: normalizeTime(row[9])
                };
                if (!validScore(item)) {
                    invalidScores++;
                    continue;
                }
                var key = scoreKey(item);
                if (scoreMap[key]) {
                    duplicateScores++;
                    if (item.score <= scoreMap[key].score) {
                        continue;
                    }
                }
                scoreMap[key] = item;
            }

            scores = Object.keys(scoreMap).map(function (key) {
                return scoreMap[key];
            });

            var lampRes = [];
            try {
                lampRes = db.exec("SELECT songId, songDifficulty, clearType FROM cleartypes");
            } catch (ignore) {
                lampRes = [];
            }
            var lampRows = lampRes.length ? lampRes[0].values : [];
            var lampMap = {};
            for (var l = 0; l < lampRows.length; l++) {
                var lampRow = lampRows[l];
                var lamp = {
                    song_id: String(lampRow[0] || '').trim(),
                    difficulty: Math.trunc(number(lampRow[1], -1)),
                    clear_type: Math.trunc(number(lampRow[2], -1))
                };
                if (!lamp.song_id || lamp.difficulty < 0 || lamp.difficulty > 4 || lamp.clear_type < 0 || lamp.clear_type > 6) {
                    continue;
                }
                var lampKeyValue = lampKey(lamp);
                if (!lampMap[lampKeyValue] || lamp.clear_type > lampMap[lampKeyValue].clear_type) {
                    lampMap[lampKeyValue] = lamp;
                }
            }
            lamps = Object.keys(lampMap).map(function (key) {
                return lampMap[key];
            });
        } finally {
            db.close();
        }

        scores.sort(function (a, b) {
            return a.song_id === b.song_id ? a.difficulty - b.difficulty : (a.song_id < b.song_id ? -1 : 1);
        });
        lamps.sort(function (a, b) {
            return a.song_id === b.song_id ? a.difficulty - b.difficulty : (a.song_id < b.song_id ? -1 : 1);
        });

        state.scores = scores;
        state.clearlamps = lamps;

        var message = 'st3 解析完成：' + scores.length + ' 条成绩，' + lamps.length + ' 条 Clear';
        if (duplicateScores > 0) {
            message += '，合并了 ' + duplicateScores + ' 条重复成绩';
        }
        if (invalidScores > 0) {
            message += '，跳过 ' + invalidScores + ' 条格式异常成绩';
        }
        return message;
    }

    /* ============================ un ============================ */

    function addUnlock(map, key, value) {
        key = String(key || '').trim();
        if (!key || key.length > 200) {
            return;
        }
        var complete = Math.trunc(number(value, -1));
        if (complete < 0 || complete > 1000000) {
            return;
        }
        if (!map[key] || complete > map[key].complete) {
            map[key] = { unlock_key: key, complete: complete };
        }
    }

    function parseUnlockData(data) {
        var map = {};
        if (Array.isArray(data)) {
            for (var i = 0; i < data.length; i++) {
                var row = data[i];
                if (typeof row === 'string') {
                    addUnlock(map, row, 1);
                } else if (row && typeof row === 'object') {
                    addUnlock(map, row.unlock_key || row.key || '', row.complete !== undefined ? row.complete : 1);
                }
            }
        } else if (data && typeof data === 'object') {
            if (Array.isArray(data[''])) {
                return parseUnlockData(data['']);
            }
            Object.keys(data).forEach(function (key) {
                addUnlock(map, key, data[key]);
            });
        }
        return Object.keys(map).map(function (key) {
            return map[key];
        });
    }

    function parseUnlockJson(text) {
        return parseUnlockData(JSON.parse(text));
    }

    function parseUnlockPlist(text) {
        var cleaned = text.replace(/<!DOCTYPE[\s\S]*?>/i, '');
        var doc = new DOMParser().parseFromString(cleaned, 'application/xml');
        if (doc.getElementsByTagName('parsererror').length > 0) {
            throw new Error('un 文件 XML 格式错误');
        }
        var dict = doc.querySelector('plist > dict');
        if (!dict) {
            throw new Error('un 文件中没有找到 plist dict');
        }

        var children = Array.prototype.slice.call(dict.children);
        var map = {};
        for (var i = 0; i + 1 < children.length; i += 2) {
            var keyEl = children[i];
            var valueEl = children[i + 1];
            if (keyEl.tagName !== 'key') {
                continue;
            }
            var value = 0;
            if (valueEl.tagName === 'integer' || valueEl.tagName === 'real') {
                value = valueEl.textContent;
            } else if (valueEl.tagName === 'true') {
                value = 1;
            } else if (valueEl.tagName === 'false') {
                value = 0;
            } else if (valueEl.tagName === 'string') {
                value = valueEl.textContent;
            } else {
                continue;
            }
            addUnlock(map, keyEl.textContent, value);
        }

        return Object.keys(map).map(function (key) {
            return map[key];
        });
    }

    async function parseUn(file) {
        var text = await file.text();
        var trimmed = text.trim();
        if (trimmed === '') {
            throw new Error('un 文件为空');
        }

        var unlocklist;
        if (trimmed.charAt(0) === '{' || trimmed.charAt(0) === '[') {
            unlocklist = parseUnlockJson(trimmed);
        } else {
            unlocklist = parseUnlockPlist(text);
        }

        unlocklist.sort(function (a, b) {
            return a.unlock_key < b.unlock_key ? -1 : (a.unlock_key > b.unlock_key ? 1 : 0);
        });
        state.unlocklist = unlocklist;
        return 'un 解析完成：' + unlocklist.length + ' 条解锁进度';
    }

    /* ============================ 渲染 ============================ */

    function renderSection(type, title, rows, buildRow) {
        var section = el('div', 'import-section');
        section.dataset.type = type;

        var head = el('div', 'import-section-head');
        var label = el('label', 'import-section-all');
        var allBox = document.createElement('input');
        allBox.type = 'checkbox';
        allBox.checked = true;
        allBox.dataset.sectionAll = type;
        label.appendChild(allBox);
        label.appendChild(el('span', null, '全选 ' + title));
        head.appendChild(label);
        head.appendChild(el('span', 'pill', rows.length + ' 条'));
        section.appendChild(head);

        var wrap = el('div', 'table-wrap import-table-wrap');
        var table = el('table', 'table table-compact');
        var thead = document.createElement('thead');
        var headRow = document.createElement('tr');
        headRow.appendChild(el('th', null, ''));
        buildRow.header.forEach(function (labelText) {
            headRow.appendChild(el('th', null, labelText));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        var tbody = document.createElement('tbody');
        rows.forEach(function (item) {
            var tr = document.createElement('tr');
            var checkCell = document.createElement('td');
            var check = document.createElement('input');
            check.type = 'checkbox';
            check.checked = true;
            check.dataset.rowType = type;
            check.dataset.rowKey = buildRow.key(item);
            checkCell.appendChild(check);
            tr.appendChild(checkCell);
            buildRow.cells(item).forEach(function (cell) {
                var td = el('td', cell.className || '', cell.text);
                td.textContent = cell.text;
                tr.appendChild(td);
            });
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        wrap.appendChild(table);
        section.appendChild(wrap);
        return section;
    }

    function renderAll() {
        sectionsBox.innerHTML = '';
        var count = 0;

        if (state.scores.length > 0) {
            count += state.scores.length;
            sectionsBox.appendChild(renderSection('scores', '成绩', state.scores, {
                header: ['歌曲', '难度', 'Score', 'PURE', 'FAR', 'LOST', '时间'],
                key: scoreKey,
                cells: function (item) {
                    return [
                        { text: item.song_id, className: 'mono' },
                        { text: difficultyName(item.difficulty), className: 'diff-tag ' + difficultyClass(item.difficulty) },
                        { text: item.score, className: 'mono' },
                        { text: item.perfect_count + ' (' + item.shiny_perfect_count + ')', className: 'mono' },
                        { text: item.near_count, className: 'mono' },
                        { text: item.miss_count, className: 'mono' },
                        { text: formatTime(item.time_played), className: 'muted-cell' }
                    ];
                }
            }));
        }

        if (state.clearlamps.length > 0) {
            count += state.clearlamps.length;
            sectionsBox.appendChild(renderSection('clearlamps', 'Clear', state.clearlamps, {
                header: ['歌曲', '难度', 'Clear'],
                key: lampKey,
                cells: function (item) {
                    return [
                        { text: item.song_id, className: 'mono' },
                        { text: difficultyName(item.difficulty), className: 'diff-tag ' + difficultyClass(item.difficulty) },
                        { text: clearName(item.clear_type) }
                    ];
                }
            }));
        }

        if (state.unlocklist.length > 0) {
            count += state.unlocklist.length;
            sectionsBox.appendChild(renderSection('unlocklist', '解锁进度', state.unlocklist, {
                header: ['unlock_key', 'complete'],
                key: unlockKey,
                cells: function (item) {
                    return [
                        { text: item.unlock_key, className: 'mono' },
                        { text: item.complete, className: 'mono' }
                    ];
                }
            }));
        }

        dataCard.hidden = count === 0;
        totalCount.textContent = count + ' 条';
        selectAllBox.checked = true;
        updatePreviewState();
    }

    function updatePreviewState() {
        var selected = selectedSets();
        var total = selected.scores.size + selected.clearlamps.size + selected.unlocklist.size;
        previewBtn.disabled = total === 0;
        previewBtn.textContent = total > 0 ? '下一步：检查冲突（' + total + ' 条）' : '下一步：检查冲突';
    }

    function selectedSets() {
        var sets = { scores: new Set(), clearlamps: new Set(), unlocklist: new Set() };
        sectionsBox.querySelectorAll('input[data-row-type]').forEach(function (box) {
            if (box.checked) {
                sets[box.dataset.rowType].add(box.dataset.rowKey);
            }
        });
        return sets;
    }

    function collectSelected() {
        var sets = selectedSets();
        return {
            scores: state.scores.filter(function (item) { return sets.scores.has(scoreKey(item)); }),
            clearlamps: state.clearlamps.filter(function (item) { return sets.clearlamps.has(lampKey(item)); }),
            unlocklist: state.unlocklist.filter(function (item) { return sets.unlocklist.has(unlockKey(item)); })
        };
    }

    /* ============================ 冲突 ============================ */

    function renderConflicts(conflicts) {
        conflictsBox.innerHTML = '';
        conflictCount.textContent = conflicts.length + ' 项';
        conflictCard.hidden = false;
        dataCard.hidden = true;

        if (conflicts.length === 0) {
            conflictsBox.appendChild(el('p', 'muted-cell', '没有冲突，可以直接导入。'));
            return;
        }

        var wrap = el('div', 'table-wrap import-table-wrap');
        var table = el('table', 'table table-compact');
        var thead = document.createElement('thead');
        var headRow = document.createElement('tr');
        ['类型', '项目', '当前进度', '导入进度', '处理方式'].forEach(function (text) {
            headRow.appendChild(el('th', null, text));
        });
        thead.appendChild(headRow);
        table.appendChild(thead);

        var tbody = document.createElement('tbody');
        conflicts.forEach(function (conflict) {
            var tr = document.createElement('tr');
            tr.appendChild(el('td', null, conflict.type === 'score' ? '成绩' : (conflict.type === 'lamp' ? 'Clear' : '解锁')));
            var itemText = conflict.type === 'unlock'
                ? conflict.unlock_key
                : (conflict.song_id + ' · ' + difficultyName(conflict.difficulty));
            tr.appendChild(el('td', 'mono', itemText));

            var currentText = '';
            var incomingText = '';
            if (conflict.type === 'score') {
                currentText = conflict.current.score + '（' + formatTime(conflict.current.time_played) + '）';
                incomingText = conflict.incoming.score + '（' + formatTime(conflict.incoming.time_played) + '）';
            } else if (conflict.type === 'lamp') {
                currentText = clearName(conflict.current.clear_type);
                incomingText = clearName(conflict.incoming.clear_type);
            } else {
                currentText = String(conflict.current.complete);
                incomingText = String(conflict.incoming.complete);
            }
            tr.appendChild(el('td', 'muted-cell', currentText));
            tr.appendChild(el('td', null, incomingText));

            var actionCell = document.createElement('td');
            var select = document.createElement('select');
            select.className = 'select import-conflict-select';
            select.dataset.conflictKey = conflict.key;
            var skip = document.createElement('option');
            skip.value = '0';
            skip.textContent = '放弃';
            var overwrite = document.createElement('option');
            overwrite.value = '1';
            overwrite.textContent = '覆盖';
            select.appendChild(skip);
            select.appendChild(overwrite);
            actionCell.appendChild(select);
            tr.appendChild(actionCell);
            tbody.appendChild(tr);
        });
        table.appendChild(tbody);
        wrap.appendChild(table);
        conflictsBox.appendChild(wrap);
    }

    function setAllConflictChoices(value) {
        conflictsBox.querySelectorAll('select[data-conflict-key]').forEach(function (select) {
            select.value = value ? '1' : '0';
        });
    }

    function collectOverwriteKeys() {
        var keys = [];
        conflictsBox.querySelectorAll('select[data-conflict-key]').forEach(function (select) {
            if (select.value === '1') {
                keys.push(select.dataset.conflictKey);
            }
        });
        return keys;
    }

    /* ============================ 请求 ============================ */

    async function postJson(payload) {
        var response = await fetch(endpoint, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload)
        });
        var text = await response.text();
        var data = null;
        try {
            data = JSON.parse(text);
        } catch (e) {
            throw new Error('服务器返回异常（HTTP ' + response.status + '）');
        }
        if (!data || !data.ok) {
            throw new Error((data && data.message) || '请求失败');
        }
        return data;
    }

    async function doPreview() {
        var selected = collectSelected();
        var total = selected.scores.length + selected.clearlamps.length + selected.unlocklist.length;
        if (total === 0) {
            setStatus('请至少选择一条数据', 'error');
            return;
        }

        setBusy(previewBtn, true);
        resultCard.hidden = true;
        try {
            var data = await postJson(Object.assign({
                csrf: csrf,
                action: 'preview'
            }, selected));
            state.pending = selected;
            state.conflicts = data.conflicts || [];
            renderConflicts(state.conflicts);
            setStatus('冲突检查完成：' + state.conflicts.length + ' 项冲突', 'ok');
        } catch (error) {
            setStatus(error.message, 'error');
        } finally {
            setBusy(previewBtn, false);
        }
    }

    async function doCommit() {
        if (!state.pending) {
            setStatus('请先检查冲突', 'error');
            return;
        }

        setBusy(confirmBtn, true);
        try {
            var data = await postJson(Object.assign({
                csrf: csrf,
                action: 'commit',
                overwrite: collectOverwriteKeys()
            }, state.pending));
            conflictCard.hidden = true;

            resultBox.innerHTML = '';
            resultBox.appendChild(el('p', null,
                '导入完成：新增 ' + data.added + ' 条，覆盖 ' + data.overwritten + ' 条，跳过 ' + data.skipped + ' 条。'));
            if (data.sync) {
                resultBox.appendChild(el('p', null,
                    '云存档同步到成绩：' + data.sync.scores + ' 条成绩（' + data.sync.users + ' 位玩家），已重算 ' + data.sync.ptt_updated + ' 位玩家的 PTT。'));
            }
            if (data.skipped > 0) {
                resultBox.appendChild(el('p', 'muted-cell',
                    '有 ' + data.skipped + ' 条因冲突被跳过；如需覆盖，请返回重新检查并选择覆盖。'));
            }
            resultBox.appendChild(el('p', 'muted-cell',
                '数据已写入 user_save 并同步到 best_score。进入游戏同步云存档后，客户端会读取新的成绩与解锁进度。'));
            resultCard.hidden = false;
            resultCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (error) {
            setStatus(error.message, 'error');
        } finally {
            setBusy(confirmBtn, false);
        }
    }

    /* ============================ 事件 ============================ */

    st3Input.addEventListener('change', async function () {
        var file = st3Input.files && st3Input.files[0];
        if (!file) {
            return;
        }
        st3Name.textContent = file.name + ' · ' + (file.size / 1024).toFixed(1) + ' KB';
        setStatus('正在本地解析 st3…', 'busy');
        try {
            var message = await parseSt3(file);
            renderAll();
            setStatus(message, 'ok');
        } catch (error) {
            state.scores = [];
            state.clearlamps = [];
            renderAll();
            setStatus(error.message, 'error');
        }
    });

    unInput.addEventListener('change', async function () {
        var file = unInput.files && unInput.files[0];
        if (!file) {
            return;
        }
        unName.textContent = file.name + ' · ' + (file.size / 1024).toFixed(1) + ' KB';
        setStatus('正在本地解析 un…', 'busy');
        try {
            var message = await parseUn(file);
            renderAll();
            setStatus(message, 'ok');
        } catch (error) {
            state.unlocklist = [];
            renderAll();
            setStatus(error.message, 'error');
        }
    });

    sectionsBox.addEventListener('change', function (event) {
        var target = event.target;
        if (target && target.dataset && target.dataset.sectionAll) {
            var type = target.dataset.sectionAll;
            sectionsBox.querySelectorAll('input[data-row-type="' + type + '"]').forEach(function (box) {
                box.checked = target.checked;
            });
        }
        if (target && target.id === 'import-select-all') {
            // 不会走到这里，保留分支便于调试
        }
        updatePreviewState();
        conflictCard.hidden = true;
        state.pending = null;
        state.conflicts = [];
    });

    selectAllBox.addEventListener('change', function () {
        sectionsBox.querySelectorAll('input[data-row-type]').forEach(function (box) {
            box.checked = selectAllBox.checked;
        });
        sectionsBox.querySelectorAll('input[data-section-all]').forEach(function (box) {
            box.checked = selectAllBox.checked;
        });
        updatePreviewState();
        conflictCard.hidden = true;
        state.pending = null;
        state.conflicts = [];
    });

    previewBtn.addEventListener('click', doPreview);
    confirmBtn.addEventListener('click', doCommit);
    document.getElementById('conflict-all-overwrite').addEventListener('click', function () {
        setAllConflictChoices(true);
    });
    document.getElementById('conflict-all-skip').addEventListener('click', function () {
        setAllConflictChoices(false);
    });
    backBtn.addEventListener('click', function () {
        conflictCard.hidden = true;
        dataCard.hidden = false;
        resultCard.hidden = true;
    });
})();

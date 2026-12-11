<?php
require_once __DIR__ . '/../../portal/views/_admin_layout.php';
admin_layout_header('打卡任务详情', '教务', \App\Tenant\TenantResolver::url('mc'));
/** @var array $task @var array $dates @var array $members @var array $records @var array $stats @var string $ajaxUrl @var string $csrf */
$today = date('Y-m-d');
$rest = \Plugin\mc\McService::restDates($task);
$required = \Plugin\mc\McService::requiredDays($task);
$statusOn = (int)($task['status'] ?? 1) === 1;
$dayScoreDisplay = rtrim(rtrim((string)$task['day_score'], '0'), '.');
$doneTodayCount = 0;
foreach ($members as $m) {
    if (isset($records[(int)$m['id']][$today])) {
        $doneTodayCount++;
    }
}
$weekday = static function (string $d): string {
    return ['日', '一', '二', '三', '四', '五', '六'][(int)date('w', strtotime($d))];
};
$num = static function ($v): string {
    return rtrim(rtrim((string)$v, '0'), '.');
};
?>
<div class="mc-page">
    <div class="page-title-box"><div class="page-title">打卡任务详情</div></div>

    <div class="mc-card mc-task-head">
        <div class="mc-card-head">
            <div class="mc-card-name"><?= e($task['name']) ?></div>
            <span class="mc-badge <?= $statusOn ? 'on' : 'off' ?>"><?= $statusOn ? '进行中' : '已结束' ?></span>
        </div>
        <div class="mc-card-dates"><?= e($task['start_date']) ?> ~ <?= e($task['end_date']) ?></div>
        <?php if ($rest !== []): ?>
            <div class="mc-rest-line">休息日：<?= e(implode('、', $rest)) ?></div>
        <?php endif; ?>
        <div class="mc-card-stats">
            <div class="mc-mini"><b><?= $required ?></b><span>应打卡天</span></div>
            <div class="mc-mini"><b><?= count($members) ?></b><span>成员</span></div>
            <div class="mc-mini"><b><?= e($dayScoreDisplay) ?></b><span>每日分值</span></div>
        </div>
        <?php if (trim((string)$task['remark']) !== ''): ?>
            <div class="mc-remark"><?= e($task['remark']) ?></div>
        <?php endif; ?>
        <div class="mc-card-actions">
            <label class="xk-switch">
                <input type="checkbox" id="notifySwitch" <?= (int)($task['notify_student'] ?? 1) === 1 ? 'checked' : '' ?>>
                <span class="xk-switch-slider"></span>
                <span>记分发消息给学生</span>
            </label>
            <a href="<?= e(\App\Tenant\TenantResolver::url('mc/edit/' . $task['id'])) ?>" class="mc-btn-plain">编辑任务</a>
        </div>
    </div>

    <div class="mc-card">
        <div class="mc-card-head"><div class="mc-card-name">今日记录（<?= $today ?> 周<?= $weekday($today) ?>）</div></div>
        <?php if ($members === []): ?>
            <div class="mc-rest-tip">还没有成员，请先「编辑任务」添加</div>
        <?php else: ?>
            <div class="mc-quick" id="quickBar">
                <?php foreach ($members as $m): $mid = (int)$m['id']; $done = isset($records[$mid][$today]); ?>
                    <span class="mc-quick-chip <?= $done ? 'on' : '' ?>" data-mid="<?= $mid ?>" data-name="<?= e($m['name']) ?>">
                        <?= e($m['name']) ?>
                        <small><?= $done ? '+' . $num($records[$mid][$today]['score']) : '未记' ?></small>
                    </span>
                <?php endforeach; ?>
            </div>
            <div class="mc-rest-tip">点姓名弹出记分面板，选好分值保存；已记的可在面板里清除</div>
        <?php endif; ?>
    </div>

    <div class="mc-card">
        <div class="mc-card-head">
            <div class="mc-card-name">打卡记录表</div>
            <span class="mc-plain">点格子记分</span>
        </div>
        <?php if ($members === []): ?>
            <div class="mc-rest-tip">还没有成员</div>
        <?php else: ?>
            <div class="mc-chips" id="gridChips">
                <span class="mc-chip on" data-f="all">全部 <b><?= count($members) ?></b></span>
                <span class="mc-chip" data-f="done">已打卡 <b><?= $doneTodayCount ?></b></span>
                <span class="mc-chip" data-f="undone">未打卡 <b><?= count($members) - $doneTodayCount ?></b></span>
            </div>
            <div class="mc-grid-wrap">
                <table class="mc-grid">
                    <thead>
                    <tr>
                        <th class="mc-grid-name">学员</th>
                        <?php foreach ($dates as $d): ?>
                            <th class="<?= in_array($d, $rest, true) ? 'mc-col-rest' : '' ?><?= $d === $today ? ' mc-col-today' : '' ?>">
                                <?= date('m/d', strtotime($d)) ?><small><?= $weekday($d) ?></small>
                            </th>
                        <?php endforeach; ?>
                        <th class="mc-grid-total">合计</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($members as $m): $mid = (int)$m['id']; ?>
                        <tr data-done="<?= isset($records[$mid][$today]) ? '1' : '0' ?>">
                            <td class="mc-grid-name"><?= e($m['name']) ?></td>
                            <?php foreach ($dates as $d):
                                $isRest = in_array($d, $rest, true);
                                $isToday = $d === $today;
                                $rec = $records[$mid][$d] ?? null;
                                if ($rec !== null) {
                                    $cls = ' has' . ((int)$rec['is_makeup'] === 1 ? ' makeup' : '');
                                    $txt = $num($rec['score']);
                                } else {
                                    $cls = $isRest ? ' rest' : ($isToday ? ' today' : '');
                                    $txt = '';
                                }
                            ?>
                                <td class="mc-cell<?= $cls ?><?= $isRest ? '' : ' editable' ?>" <?= $isRest ? '' : ' data-mid="' . $mid . '" data-date="' . $d . '"' ?>><?= e($txt) ?></td>
                            <?php endforeach; ?>
                            <td class="mc-grid-total"><?= $num($stats[$mid]['total'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mc-grid-legend">
                <span><i class="mc-dot dot-ok"></i> 已记分</span>
                <span><i class="mc-dot dot-makeup"></i> 补记</span>
                <span><i class="mc-dot dot-rest"></i> 休息日</span>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 记分弹层 -->
<div class="mc-sheet-mask" id="sheetMask">
    <div class="mc-sheet">
        <div class="mc-sheet-title" id="sheetTitle">记分</div>
        <label class="mc-label">分值</label>
        <input type="number" class="mc-input" id="sheetScore" step="1" min="0" value="<?= e($dayScoreDisplay) ?>">
        <label class="mc-makeup-row"><input type="checkbox" id="sheetMakeup"> 计为补卡</label>
        <div class="mc-sheet-btns">
            <button type="button" class="mc-btn-danger" onclick="mcClearRecord()">清除该日</button>
            <button type="button" class="mc-btn-primary" onclick="mcSaveRecord()">保存</button>
        </div>
    </div>
</div>

<script>
(function () {
    var today = '<?= $today ?>';
    var dayScore = '<?= $dayScoreDisplay ?>';
    var taskId = '<?= (int)$task['id'] ?>';
    var ajaxUrl = <?= json_encode($ajaxUrl) ?>;
    var csrf = <?= json_encode($csrf) ?>;
    var mask = document.getElementById('sheetMask');
    var scoreEl = document.getElementById('sheetScore');
    var makeupEl = document.getElementById('sheetMakeup');
    var titleEl = document.getElementById('sheetTitle');
    var cur = {mid: 0, date: ''};

    // 旧 mc_view.php:190-210 的 post() 逐字移植
    function post(data, cb) {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', ajaxUrl, true);
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        xhr.setRequestHeader('X-CSRF-Token', csrf);
        xhr.timeout = 15000;
        xhr.onload = function () {
            var res = null;
            try { res = JSON.parse(xhr.responseText || '{}'); } catch (e) {}
            if (xhr.status !== 200 || !res || !res.success) {
                alert((res && res.message) || '操作失败，请重试');
                return;
            }
            cb && cb(res);
        };
        xhr.ontimeout = function () { alert('网络较慢，请重试'); };
        xhr.onerror = function () { alert('网络异常，请重试'); };
        var body = [];
        for (var k in data) { body.push(encodeURIComponent(k) + '=' + encodeURIComponent(data[k])); }
        xhr.send(body.join('&'));
    }

    window.mcOpenSheet = function (mid, date, currentScore, isMakeup) {
        cur = {mid: mid, date: date};
        titleEl.textContent = '记分 · ' + date.slice(5).replace('-', '/') + '（' + (date === today ? '今天' : date < today ? '补记' : '') + '）';
        scoreEl.value = currentScore !== null ? currentScore : dayScore;
        makeupEl.checked = !!isMakeup || date < today;
        mask.style.display = 'flex';
    };
    window.mcCloseSheet = function (ev) {
        if (ev && ev.target !== mask) return;
        mask.style.display = 'none';
    };

    function findCell(mid, date) {
        return document.querySelector('.mc-cell[data-mid="' + mid + '"][data-date="' + date + '"]');
    }

    // 旧 mc_view.php:228-282 refreshCell 逐字移植
    function refreshCell(mid, date, rec) {
        var cell = findCell(mid, date);
        if (!cell) return;
        if (rec) {
            var s = String(rec.score);
            s = s.replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
            cell.textContent = s;
            cell.classList.add('has');
            if (parseInt(rec.is_makeup, 10) === 1) { cell.classList.add('makeup'); } else { cell.classList.remove('makeup'); }
        } else {
            cell.textContent = '';
            cell.classList.remove('has', 'makeup');
        }
        var row = cell.closest ? cell.closest('tr') : null;
        if (row) {
            var sum = 0;
            row.querySelectorAll('.mc-cell.has').forEach(function (c) {
                var v = parseFloat(c.textContent);
                if (!isNaN(v)) { sum += v; }
            });
            var totalTd = row.querySelector('.mc-grid-total');
            if (totalTd) {
                var ts = String(sum);
                ts = ts.replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
                totalTd.textContent = ts;
            }
        }
        if (date === today) {
            if (row) { row.setAttribute('data-done', rec ? '1' : '0'); }
            var allRows = document.querySelectorAll('.mc-grid tbody tr');
            var doneRows = document.querySelectorAll('.mc-grid tbody tr[data-done="1"]');
            var chipAll = document.querySelector('#gridChips .mc-chip[data-f="all"] b');
            var chipDone = document.querySelector('#gridChips .mc-chip[data-f="done"] b');
            var chipUndone = document.querySelector('#gridChips .mc-chip[data-f="undone"] b');
            if (chipAll) chipAll.textContent = allRows.length;
            if (chipDone) chipDone.textContent = doneRows.length;
            if (chipUndone) chipUndone.textContent = allRows.length - doneRows.length;
            var chip = document.querySelector('.mc-quick-chip[data-mid="' + mid + '"]');
            if (chip) {
                if (rec) {
                    chip.classList.add('on');
                    var s2 = String(rec.score);
                    s2 = s2.replace(/\.0+$/, '').replace(/(\.\d*?)0+$/, '$1');
                    chip.querySelector('small').textContent = '+' + s2;
                } else {
                    chip.classList.remove('on');
                    chip.querySelector('small').textContent = '未记';
                }
            }
        }
    }

    // 旧 mcSaveRecord / mcClearRecord / toggle_notify 逐字移植
    window.mcSaveRecord = function () {
        if (!cur.mid) return;
        var score = parseFloat(scoreEl.value);
        if (isNaN(score) || score < 0) { alert('请输入正确的分值'); return; }
        post({
            act: 'save_record', task_id: taskId, member_id: cur.mid,
            date: cur.date, score: score, makeup: makeupEl.checked ? 1 : 0
        }, function (res) {
            refreshCell(cur.mid, cur.date, res.record);
            mask.style.display = 'none';
        });
    };
    window.mcClearRecord = function () {
        if (!cur.mid) return;
        post({act: 'clear_record', task_id: taskId, member_id: cur.mid, date: cur.date}, function () {
            refreshCell(cur.mid, cur.date, null);
            mask.style.display = 'none';
        });
    };
    var notifySwitch = document.getElementById('notifySwitch');
    if (notifySwitch) {
        notifySwitch.addEventListener('change', function () {
            post({act: 'toggle_notify', task_id: taskId, notify: notifySwitch.checked ? 1 : 0}, function () {});
        });
    }

    // 网格格子点击 / 筛选 / 今日快捷条（逐字移植）
    document.querySelectorAll('.mc-cell.editable').forEach(function (cell) {
        cell.addEventListener('click', function () {
            var rec = cell.classList.contains('has');
            window.mcOpenSheet(
                cell.getAttribute('data-mid'), cell.getAttribute('data-date'),
                rec ? cell.textContent : null, cell.classList.contains('makeup')
            );
        });
    });
    document.querySelectorAll('#gridChips .mc-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            document.querySelectorAll('#gridChips .mc-chip').forEach(function (c) { c.classList.remove('on'); });
            chip.classList.add('on');
            var f = chip.getAttribute('data-f');
            document.querySelectorAll('.mc-grid tbody tr').forEach(function (tr) {
                tr.style.display = (f === 'all' || tr.getAttribute('data-done') === (f === 'done' ? '1' : '0')) ? '' : 'none';
            });
        });
    });
    document.querySelectorAll('.mc-quick-chip').forEach(function (chip) {
        chip.addEventListener('click', function () {
            var mid = chip.getAttribute('data-mid');
            var name = chip.getAttribute('data-name') || chip.textContent.replace(/未记|\+\d+(\.\d+)?/, '').trim();
            var on = chip.classList.contains('on');
            var scoreText = on ? chip.querySelector('small').textContent.replace(/^\+/, '') : null;
            titleEl.textContent = '记分 · ' + name + ' · 今天';
            scoreEl.value = scoreText !== null ? scoreText : dayScore;
            makeupEl.checked = false;
            cur = {mid: mid, date: today, chip: chip};
            mask.style.display = 'flex';
        });
    });
    mask.addEventListener('click', window.mcCloseSheet);
})();
</script>

<style>
.mc-page{max-width:1180px;margin:0 auto;padding:10px 0}
.page-title{font-size:20px;font-weight:700;margin-bottom:12px}
.mc-card{background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:16px;margin-bottom:14px}
.mc-card-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:10px}
.mc-card-name{font-size:16px;font-weight:700}
.mc-card-dates{color:#64748b;font-size:13px}
.mc-badge{padding:3px 9px;border-radius:12px;font-size:12px}
.mc-badge.on{background:#dcfce7;color:#166534}
.mc-badge.off{background:#f1f5f9;color:#64748b}
.mc-card-stats{display:flex;gap:28px;margin-top:10px}
.mc-mini b{display:block;font-size:20px}
.mc-mini span{font-size:12px;color:#64748b}
.mc-rest-line,.mc-remark{color:#64748b;font-size:13px;margin-top:6px}
.mc-card-actions{display:flex;justify-content:space-between;align-items:center;margin-top:12px;border-top:1px solid #f1f5f9;padding-top:10px}
.mc-notify-toggle{font-size:13px;display:flex;align-items:center;gap:6px}
.mc-btn-plain{padding:6px 12px;border:1px solid #d1d5db;border-radius:6px;text-decoration:none;color:#334155}
.mc-quick{display:flex;flex-wrap:wrap;gap:8px}
.mc-quick-chip{padding:6px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:16px;font-size:13px;cursor:pointer}
.mc-quick-chip.on{background:#dcfce7;border-color:#86efac}
.mc-quick-chip small{color:#64748b;margin-left:5px}
.mc-chips{display:flex;gap:8px;margin-bottom:10px}
.mc-chip{padding:4px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;font-size:12px;cursor:pointer}
.mc-chip.on{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}
.mc-grid-wrap{overflow-x:auto}
.mc-grid{width:100%;border-collapse:collapse;font-size:12px}
.mc-grid th,.mc-grid td{border:1px solid #eef0f3;padding:6px 4px;text-align:center;min-width:44px}
.mc-grid .mc-grid-name{text-align:left;min-width:90px;position:sticky;left:0;background:#fff}
.mc-grid th.mc-grid-name{background:#f8fafc}
.mc-col-today{background:#eff6ff}
.mc-col-rest{background:#f1f5f9;color:#94a3b8}
.mc-cell.editable{cursor:pointer}
.mc-cell.has{background:#dcfce7;color:#166534;font-weight:700}
.mc-cell.makeup{background:#fef3c7;color:#b45309}
.mc-cell.rest{background:#f1f5f9}
.mc-cell.today:not(.has){background:#eff6ff}
.mc-grid-total{font-weight:700;background:#f8fafc}
.mc-grid-legend{display:flex;gap:16px;margin-top:10px;color:#64748b;font-size:12px}
.mc-dot{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:4px}
.dot-ok{background:#86efac}.dot-makeup{background:#fcd34d}.dot-rest{background:#cbd5e1}
.mc-rest-tip{color:#94a3b8;font-size:13px;padding:8px 0}
.mc-sheet-mask{display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);align-items:center;justify-content:center;z-index:9999}
.mc-sheet{background:#fff;border-radius:10px;padding:22px;width:340px}
.mc-sheet-title{font-size:17px;font-weight:700;margin-bottom:14px}
.mc-label{display:block;font-size:13px;color:#475569;margin-bottom:5px}
.mc-input{width:100%;padding:9px 10px;border:1px solid #d1d5db;border-radius:6px}
.mc-makeup-row{display:flex;align-items:center;gap:6px;font-size:13px;margin-top:10px}
.mc-sheet-btns{display:flex;gap:10px;justify-content:flex-end;margin-top:18px}
.mc-btn-danger,.mc-btn-primary{padding:8px 14px;border:none;border-radius:6px;cursor:pointer}
.mc-btn-danger{background:#fee2e2;color:#b91c1c}
.mc-btn-primary{background:var(--xk-link-blue);color:#fff}
.mc-plain{color:#94a3b8;font-size:12px}
</style>
<?php admin_layout_footer(); ?>

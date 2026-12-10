<?php
/**
 * 打卡任务创建/编辑（R3-4c 视觉还原 · 旧 pages/checkin_task_add.php:217-545 白卡片 cta-* 结构）。
 * 契约不变：POST action=新路由 create/edit/{id} + CSRF、participants[] 勾选、
 * title/description/days/start_date/end_date 字段名不变。
 * 差异备案：①封面/示例视频新控制器只收路径文本（无 FILES 中转），保持文本输入框；
 * ②rest_dates[] 日历 UI 按旧版还原（POST 字段兼容，是否落库由 CheckinController::save 口径决定）；
 * ③学员列表新控制器为全量在读学员（role=1 status=1），无老师 student_courses 过滤。
 *
 * @var ?array $task @var array $errors @var array $values @var array $students @var string $action
 */
use App\Tenant\TenantResolver;

require_once __DIR__ . '/../../portal/views/_admin_layout.php';
/* 页级 CSS：旧 css/checkin_task_add.css 拷贝至 pages/（品牌色 token 化） */
admin_layout_header($task === null ? '创建打卡任务' : '编辑打卡任务', '教务', '', false, '/assets/portal/css/pages/checkin_task_add.css?v=pages-1');
$e = 'htmlspecialchars';

/* 中文姓名拼音首字母（GBK 区间法，旧 checkin_task_add.php:134-175 逐字移植） */
if (!function_exists('ctaPinyinInitial')) {
    function ctaPinyinInitial($name)
    {
        $name = trim((string)$name);
        if ($name === '') {
            return '#';
        }
        $first = mb_substr($name, 0, 1, 'UTF-8');
        if (preg_match('/[a-zA-Z]/', $first)) {
            return strtoupper($first);
        }
        static $supplement = [
            '单' => 'S', '仇' => 'Q', '解' => 'X', '区' => 'O', '查' => 'Z', '翟' => 'Z',
            '褚' => 'C', '靳' => 'J', '瞿' => 'Q', '闫' => 'Y', '亓' => 'Q', '佟' => 'T',
            '邰' => 'T', '芮' => 'R', '岑' => 'C', '谌' => 'C', '冼' => 'X', '逯' => 'L',
            '郜' => 'G', '邝' => 'K', '邬' => 'W', '郦' => 'L', '覃' => 'Q', '宓' => 'M',
            '蒯' => 'K', '郏' => 'J', '逄' => 'P', '荀' => 'X', '雯' => 'W', '鑫' => 'X',
            '淼' => 'M', '曦' => 'X', '昊' => 'H', '黛' => 'D',
        ];
        if (isset($supplement[$first])) {
            return $supplement[$first];
        }
        $gbk = @iconv('UTF-8', 'GBK//IGNORE', $first);
        if ($gbk === false || strlen($gbk) < 2) {
            return '#';
        }
        $code = ord($gbk[0]) * 256 + ord($gbk[1]);
        $ranges = [
            [45217, 45252, 'A'], [45253, 45760, 'B'], [45761, 46317, 'C'], [46318, 46825, 'D'],
            [46826, 47009, 'E'], [47010, 47296, 'F'], [47297, 47613, 'G'], [47614, 48118, 'H'],
            [48119, 49061, 'J'], [49062, 49323, 'K'], [49324, 49895, 'L'], [49896, 50370, 'M'],
            [50371, 50613, 'N'], [50614, 50621, 'O'], [50622, 50905, 'P'], [50906, 51386, 'Q'],
            [51387, 51445, 'R'], [51446, 52217, 'S'], [52218, 52697, 'T'], [52698, 52975, 'W'],
            [52976, 53640, 'X'], [53641, 54480, 'Y'], [54481, 55289, 'Z'],
        ];
        foreach ($ranges as $r) {
            if ($code >= $r[0] && $code <= $r[1]) {
                return $r[2];
            }
        }
        return '#';
    }
}

$selected = array_map('intval', explode(',', (string)$values['participants']));
$studentsView = [];
foreach ($students as $s) {
    $studentsView[] = [
        'id' => (int)$s['id'],
        'name' => (string)($s['real_name'] ?: $s['username']),
        'initial' => ctaPinyinInitial((string)($s['real_name'] ?: $s['username'])),
    ];
}
usort($studentsView, static function ($a, $b) {
    $va = $a['initial'] === '#' ? 91 : ord($a['initial']);
    $vb = $b['initial'] === '#' ? 91 : ord($b['initial']);
    if ($va !== $vb) {
        return $va - $vb;
    }
    return strcmp($a['name'], $b['name']);
});
$letterGroups = [];
foreach ($studentsView as $s) {
    $letterGroups[$s['initial']][] = $s;
}
ksort($letterGroups);
if (isset($letterGroups['#'])) {
    $hash = $letterGroups['#'];
    unset($letterGroups['#']);
    $letterGroups['#'] = $hash;
}
?>
<div class="cta-page">
    <div class="page-title-box">
        <div class="page-title-row">
            <div class="page-title">
                <i class="fa-solid fa-<?= $task === null ? 'plus' : 'pen' ?>"></i><?= $task === null ? '创建打卡任务' : '编辑打卡任务' ?>
            </div>
            <div class="page-title-actions">
                <a href="<?= $e(TenantResolver::url('checkin')) ?>" class="page-title-btn">
                    <i class="fa-solid fa-arrow-left"></i> 返回
                </a>
            </div>
        </div>
    </div>

    <?php if ($errors !== []): ?>
    <div class="cta-alert"><?php foreach ($errors as $x): ?><div><?= $e($x) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="POST" action="<?= $e($action) ?>" id="taskForm">
        <?= \App\Core\Csrf::field() ?>
        <div class="cta-card">
            <div class="cta-card-title">任务信息</div>

            <div class="cta-field">
                <label class="cta-label" for="cta_title">任务标题 *</label>
                <input type="text" class="cta-input" id="cta_title" name="title" value="<?= $e($values['title']) ?>" placeholder="请输入任务标题" required>
            </div>

            <div class="cta-field">
                <label class="cta-label" for="cta_desc">任务描述</label>
                <textarea class="cta-textarea" id="cta_desc" name="description" placeholder="请输入任务描述"><?= $e($values['description']) ?></textarea>
            </div>

            <div class="cta-field">
                <label class="cta-label" for="cta_days">打卡天数</label>
                <input type="number" class="cta-input" id="cta_days" name="days" min="1" max="365" value="<?= $e((string)$values['days']) ?>" placeholder="请输入打卡天数">
            </div>

            <div class="cta-row">
                <div class="cta-field">
                    <label class="cta-label" for="cta_start">开始日期 *</label>
                    <input type="date" class="cta-input" id="cta_start" name="start_date" value="<?= $e($values['start_date']) ?>" required>
                </div>
                <div class="cta-field">
                    <label class="cta-label" for="cta_end">结束日期 *</label>
                    <input type="date" class="cta-input" id="cta_end" name="end_date" value="<?= $e($values['end_date']) ?>" required>
                </div>
            </div>

            <div class="cta-field">
                <label class="cta-label">休息日（选填）</label>
                <div class="cta-rest-row">
                    <button type="button" class="cta-chip cta-rest-toggle" id="cta_rest_btn" onclick="toggleRestCal()"><i class="fa-solid fa-calendar-plus"></i> 添加休息日</button>
                </div>
                <div class="cta-rest-cal" id="rest_calendar" style="display:none;">
                    <div class="cta-rc-head">
                        <button type="button" onclick="rcShift(-1)" aria-label="上个月">‹</button>
                        <span id="rc_month"></span>
                        <button type="button" onclick="rcShift(1)" aria-label="下个月">›</button>
                    </div>
                    <div class="cta-rc-week">
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(1)">+周一</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(2)">+周二</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(3)">+周三</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(4)">+周四</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(5)">+周五</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(6)">+周六</button>
                        <button type="button" class="cta-rc-week-btn" onclick="rcWeek(0)">+周日</button>
                    </div>
                    <div class="cta-rc-grid">
                        <div class="cta-rc-dow">一</div><div class="cta-rc-dow">二</div><div class="cta-rc-dow">三</div>
                        <div class="cta-rc-dow">四</div><div class="cta-rc-dow">五</div><div class="cta-rc-dow">六</div><div class="cta-rc-dow">日</div>
                        <div id="rc_days" style="display:contents;"></div>
                    </div>
                    <div class="cta-rc-foot">
                        <span class="cta-rc-count" id="rc_count">已设 0 天</span>
                    </div>
                    <p class="cta-hint cta-rc-hint">直接点击日期即可设为休息日（蓝色），再点一次取消；「+周六 / +周日」可一键勾选当月所有周六或周日</p>
                </div>
                <div class="cta-rest-list" id="rest_dates_list"></div>
                <p class="cta-hint">设置为休息日的当天学生无需打卡，也不会被列入补卡提醒</p>
            </div>
        </div>

        <div class="cta-card">
            <div class="cta-card-title">封面与示例</div>

            <div class="cta-field">
                <label class="cta-label" for="cta_cover">封面图片路径（选填）</label>
                <?php if ($values['cover_image'] !== ''): ?>
                <div class="cta-preview">
                    <img src="<?= $e($values['cover_image']) ?>" alt="封面">
                </div>
                <?php endif; ?>
                <input type="text" class="cta-input" id="cta_cover" name="cover_image" value="<?= $e($values['cover_image']) ?>" placeholder="/uploads/checkin/xxx.jpg">
            </div>

            <div class="cta-field">
                <label class="cta-label" for="cta_video">示例视频路径（选填）</label>
                <?php if ($values['example_video'] !== ''): ?>
                <div class="cta-preview">
                    <video src="<?= $e($values['example_video']) ?>" controls></video>
                </div>
                <?php endif; ?>
                <input type="text" class="cta-input" id="cta_video" name="example_video" value="<?= $e($values['example_video']) ?>" placeholder="/uploads/checkin/xxx.mp4">
            </div>
        </div>

        <div class="cta-card">
            <div class="cta-card-title">参与学生 *</div>
            <div class="cta-batch">
                <button type="button" class="cta-chip" onclick="selectAllStudents()">全选</button>
                <button type="button" class="cta-chip" onclick="deselectAllStudents()">取消全选</button>
                <span class="cta-selected-count" id="selected_count">已选 <?= count($selected) ?> 人</span>
            </div>
            <div class="cta-student-wrap">
                <div class="cta-students cta-student-list" id="student_list">
                <?php foreach ($letterGroups as $letter => $groupStudents): ?>
                    <div class="cta-letter-group" id="letter_group_<?= $e($letter) ?>" data-letter="<?= $e($letter) ?>">
                        <div class="cta-letter-head"><?= $e($letter) ?></div>
                        <?php foreach ($groupStudents as $s): ?>
                        <label class="cta-student">
                            <input type="checkbox" name="participants[]" value="<?= (int)$s['id'] ?>" <?= in_array($s['id'], $selected, true) ? 'checked' : '' ?> onchange="updateSelectedCount()">
                            <span><?= $e($s['name']) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
                </div>
                <?php if (count($letterGroups) > 1): ?>
                <div class="cta-letter-index" id="letter_index">
                    <?php foreach (array_keys($letterGroups) as $letter): ?>
                    <span class="cta-letter-btn" data-letter="<?= $e($letter) ?>" onclick="scrollToLetter('<?= $e($letter) ?>')"><?= $e($letter) ?></span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($studentsView === []): ?>
            <p class="cta-empty-hint">暂无可选学生</p>
            <?php endif; ?>
        </div>

        <div class="cta-footer">
            <a href="<?= $e(TenantResolver::url('checkin')) ?>" class="cta-btn-back">返回</a>
            <button type="submit" class="cta-btn-save">
                <i class="fa-solid fa-check"></i> <?= $task === null ? '创建任务' : '保存修改' ?>
            </button>
        </div>
    </form>
</div>

<script>
function updateSelectedCount() {
    var n = document.querySelectorAll('input[name="participants[]"]:checked').length;
    var el = document.getElementById('selected_count');
    if (el) {
        el.textContent = '已选 ' + n + ' 人';
    }
}
function scrollToLetter(letter) {
    var list = document.getElementById('student_list');
    var group = document.getElementById('letter_group_' + letter);
    if (list && group) {
        list.scrollTop = group.offsetTop;
    }
}
function selectAllStudents() {
    document.querySelectorAll('input[name="participants[]"]').forEach(function(cb) {
        cb.checked = true;
    });
    updateSelectedCount();
}
function deselectAllStudents() {
    document.querySelectorAll('input[name="participants[]"]').forEach(function(cb) {
        cb.checked = false;
    });
    updateSelectedCount();
}

var restDates = <?= json_encode([], JSON_UNESCAPED_UNICODE) ?>;

function renderRestDates() {
    var box = document.getElementById('rest_dates_list');
    if (!box) return;
    var html = '';
    for (var i = 0; i < restDates.length; i++) {
        html += '<span class="cta-rest-chip">' + restDates[i] +
            '<button type="button" onclick="removeRestDate(' + i + ')" aria-label="删除">&times;</button>' +
            '<input type="hidden" name="rest_dates[]" value="' + restDates[i] + '"></span>';
    }
    box.innerHTML = html;
}

function removeRestDate(i) {
    restDates.splice(i, 1);
    renderRestDates();
    rcRender();
}

/* ===== 休息日日历（点击即设为休息日；旧 checkin_task_add.php:427-544 移植） ===== */
var rcY = null, rcM = null;

function rcRange() {
    return {
        s: document.getElementById('cta_start').value,
        e: document.getElementById('cta_end').value
    };
}

function rcPad(n) { return (n < 10 ? '0' : '') + n; }

function toggleRestCal() {
    var cal = document.getElementById('rest_calendar');
    var btn = document.getElementById('cta_rest_btn');
    if (!cal) return;
    var show = cal.style.display === 'none';
    if (!show) {
        cal.style.display = 'none';
        if (btn) btn.classList.remove('is-open');
        return;
    }
    cal.style.display = '';
    if (btn) btn.classList.add('is-open');
    if (rcY === null) {
        var r = rcRange();
        var base = (r.s && /^\d{4}-\d{2}/.test(r.s)) ? r.s : (new Date().toISOString().slice(0, 10));
        if (restDates.length) base = restDates[0];
        rcY = parseInt(base.slice(0, 4), 10);
        rcM = parseInt(base.slice(5, 7), 10) - 1;
    }
    rcRender();
}

function rcShift(delta) {
    if (rcY === null) return;
    var r = rcRange();
    var y = rcY, m = rcM + delta;
    if (m < 0) { m = 11; y--; }
    if (m > 11) { m = 0; y++; }
    var mk = y + '-' + rcPad(m + 1);
    if (r.s && mk < r.s.slice(0, 7)) return;
    if (r.e && mk > r.e.slice(0, 7)) return;
    rcY = y; rcM = m;
    rcRender();
}

function rcToggle(ds) {
    var r = rcRange();
    if ((r.s && ds < r.s) || (r.e && ds > r.e)) return;
    var i = restDates.indexOf(ds);
    if (i >= 0) { restDates.splice(i, 1); } else { restDates.push(ds); }
    restDates.sort();
    renderRestDates();
    rcRender();
}

function rcWeek(w) {
    if (rcY === null) return;
    var r = rcRange();
    var days = new Date(rcY, rcM + 1, 0).getDate();
    var all = [];
    for (var d = 1; d <= days; d++) {
        if (new Date(rcY, rcM, d).getDay() !== w) continue;
        var ds = rcY + '-' + rcPad(rcM + 1) + '-' + rcPad(d);
        if ((r.s && ds < r.s) || (r.e && ds > r.e)) continue;
        all.push(ds);
    }
    if (!all.length) return;
    var allAdded = true;
    for (var j = 0; j < all.length; j++) {
        if (restDates.indexOf(all[j]) < 0) { allAdded = false; break; }
    }
    if (allAdded) {
        for (var k = 0; k < all.length; k++) {
            var idx = restDates.indexOf(all[k]);
            if (idx >= 0) restDates.splice(idx, 1);
        }
    } else {
        for (var k2 = 0; k2 < all.length; k2++) {
            if (restDates.indexOf(all[k2]) < 0) restDates.push(all[k2]);
        }
    }
    restDates.sort();
    renderRestDates();
    rcRender();
}

function rcRender() {
    var box = document.getElementById('rc_days');
    var head = document.getElementById('rc_month');
    var count = document.getElementById('rc_count');
    if (!box) return;
    if (rcY === null) return;
    var r = rcRange();
    head.textContent = rcY + '年' + (rcM + 1) + '月';
    var lead = (new Date(rcY, rcM, 1).getDay() + 6) % 7;
    var days = new Date(rcY, rcM + 1, 0).getDate();
    var html = '';
    for (var i = 0; i < lead; i++) html += '<div class="cta-rc-day is-empty"></div>';
    for (var d = 1; d <= days; d++) {
        var ds = rcY + '-' + rcPad(rcM + 1) + '-' + rcPad(d);
        var out = (r.s && ds < r.s) || (r.e && ds > r.e);
        var added = restDates.indexOf(ds) >= 0;
        var cls = 'cta-rc-day';
        var tip = '';
        if (out) {
            html += '<div class="' + cls + ' is-out">' + d + '</div>';
            continue;
        }
        if (added) { cls += ' is-added'; tip = ' title="点击取消该休息日"'; }
        html += '<div class="' + cls + '"' + tip + ' onclick="rcToggle(\'' + ds + '\')">' + d + '</div>';
    }
    box.innerHTML = html;
    count.textContent = '已设 ' + restDates.length + ' 天';
}

renderRestDates();
</script>

<?php admin_layout_footer(); ?>

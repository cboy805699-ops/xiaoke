<?php
/**
 * 消课录入（R3-4k 视觉还原 · 旧 pages/course_record_add.php:406-752 cra-* 三卡表单 + 拼音分组索引条）。
 * 功能契约不变：AJAX 契约逐字段等价（ajax_get_students / ajax_check_duplicate）、
 * POST 字段（student_ids[]/course_id/hours/remark/selected_teacher_id/student_points[]/class_date）+ CSRF 不变。
 * 代课模式（2026-12-16 用户要求复刻旧版）：复选框 substitute + 课程下拉后同款文案；勾选后 AJAX
 * 带 substitute=1 放开老师限制显示全部学生，POST 带 substitute=1 把消课记录/站内通知记为实际代课老师，
 * 学生归属 sc.teacher_id 不变。
 * 补录（2026-12-11）：管理员「上课日期 class_date」字段按旧版原样渲染；留空=现在，选过去日期=补录
 * （记录挂到该日 23:59、备注自动加【补录MM-DD】前缀、>3天不推微信）。
 *
 * @var string $error
 * @var array $pointsPresets
 * @var bool $isAdmin
 * @var int $uid
 * @var string $classDate @var string $classDatePrefill
 */
use App\Core\Csrf;

require_once __DIR__ . '/../../student/views/_layout.php';
/* 页级 CSS：旧 css/course_record_add.css 拷贝至 pages/（品牌色 token 化）；自带 cra-* 页头，关内置页头 */
admin_layout_header('消课录入', '教务', '', false, '/assets/portal/css/pages/course_record_add.css?v=pages-1');
student_admin_flash(\Plugin\course\CourseStudentService::flashGet());
// 2026-12-17 防御：option[hidden] 必须真正隐藏（防样式覆盖导致类别外老师仍出现在下拉）
echo '<style>#filter_teacher_id option[hidden]{display:none!important;}</style>';
$e = 'htmlspecialchars';
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-pen-to-square"></i>消课录入
        </div>
    </div>
</div>

<div class="cra-page">
    <?php if ($error): ?>
    <div class="cra-alert"><i class="fa-solid fa-exclamation-circle"></i> <?= $e($error) ?></div>
    <?php endif; ?>

    <form method="POST" class="cra-form" id="deductForm" action="<?= $e($actionUrl) ?>">
        <?= Csrf::field() ?>
        <div class="cra-card">
            <div class="cra-section-title"><i class="fa-solid fa-book"></i>选择课程</div>
            <?php if ($isAdmin): ?>
            <div class="cra-field">
                <label for="filter_teacher_id">授课老师</label>
                <select name="selected_teacher_id" id="filter_teacher_id">
                    <?php foreach ($teachers as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" data-cat="<?= (int)($t['category_id'] ?? 0) ?>" <?= $selectedTeacherId === (int)$t['id'] ? 'selected' : '' ?>><?= $e($t['real_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php else: ?>
            <input type="hidden" name="selected_teacher_id" id="filter_teacher_id" value="<?= (int)$uid ?>">
            <?php endif; ?>
            <div class="cra-field">
                <label for="course_id">课程 <span class="req">*</span></label>
                <select name="course_id" id="course_id" required>
                    <option value="">请选择课程</option>
                    <?php foreach ($courses as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" data-teacher-id="<?= (int)($c['teacher_id'] ?? 0) ?>" data-category-id="<?= (int)($c['category_id'] ?? 0) ?>" <?= $selectedCourseId === (int)$c['id'] ? 'selected' : '' ?>>
                        <?= $e($c['name']) ?> · ¥<?= $e(number_format((float)$c['price'])) ?>/节<?= !empty($c['teacher_name']) ? ' · ' . $e($c['teacher_name']) : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="cra-field">
                <label for="substitute_mode" style="font-weight:normal;display:flex;align-items:center;gap:8px;">
                    <input type="checkbox" name="substitute" id="substitute_mode" value="1" style="width:auto;">
                    代课模式（显示本课程全部学生，不改变学生归属）
                </label>
            </div>
        </div>

        <div class="cra-card">
            <div class="cra-section-title"><i class="fa-solid fa-users"></i>选择学生</div>
            <div class="cra-student-box" id="student_container">
                <div class="cra-empty">
                    <i class="fa-solid fa-user-group"></i>
                    <p>请先选择课程</p>
                </div>
            </div>
        </div>

        <div class="cra-card">
            <div class="cra-section-title"><i class="fa-solid fa-sliders"></i>消课设置</div>
            <?php if ($isAdmin): ?>
            <div class="cra-field">
                <label for="class_date">上课日期 <span style="font-weight:normal;color:#999;">（留空=现在；仅补录过去的课才选日期）</span></label>
                <input type="date" name="class_date" id="class_date"
                       value="<?= $e(($classDate ?? '') !== '' ? $classDate : ($classDatePrefill ?? '')) ?>"
                       max="<?= $e(date('Y-m-d')) ?>"
                       min="<?= $e(date('Y-m-d', strtotime('-180 days'))) ?>">
            </div>
            <?php endif; ?>
            <div class="cra-field">
                <label for="hours">节课数</label>
                <input type="number" name="hours" id="hours" step="1" min="1" value="1" required>
            </div>
            <div class="cra-field">
                <label for="remark">备注</label>
                <textarea name="remark" id="remark" rows="2" placeholder="选填，可记录上课情况"></textarea>
            </div>
        </div>

        <button type="submit" class="cra-submit" id="submitBtn">
            <i class="fa-solid fa-check"></i> 确认消课
        </button>
    </form>
</div>

<script>
var currentCourseId = 0;
var showAllStudents = 0;
var XK_POINTS_PRESETS = <?= json_encode($pointsPresets, JSON_UNESCAPED_UNICODE) ?>;

function pointsSelectHtml(studentId) {
    var html = '<div class="cra-points" onclick="event.stopPropagation();">';
    html += '<select class="cra-points-select" name="student_points[' + studentId + ']" data-sid="' + studentId + '">';
    html += '<option value="0" selected>0 积分</option>';
    XK_POINTS_PRESETS.forEach(function (p) {
        html += '<option value="' + p + '">' + p + ' 积分</option>';
    });
    html += '</select>';
    html += '</div>';
    return html;
}

function loadStudents() {
    var courseId = document.getElementById('course_id').value;
    var teacherId = document.getElementById('filter_teacher_id').value;

    if (!courseId) {
        document.getElementById('student_container').innerHTML = '<div class="cra-empty"><i class="fa-solid fa-user-group"></i><p>请先选择课程</p></div>';
        return;
    }

    currentCourseId = courseId;
    document.getElementById('student_container').innerHTML = '<div class="cra-empty"><i class="fa-solid fa-spinner fa-spin"></i><p>加载中...</p></div>';

    var url = <?= json_encode($ajaxStudentsUrl, JSON_UNESCAPED_UNICODE) ?>;
    url += (url.indexOf('?') >= 0 ? '&' : '?') + 'course_id=' + encodeURIComponent(courseId) + '&show_all=' + showAllStudents;
    if (teacherId) {
        url += '&teacher_id=' + encodeURIComponent(teacherId);
    }
    var subEl = document.getElementById('substitute_mode');
    if (subEl && subEl.checked) {
        url += '&substitute=1';
    }
    var classDateEl = document.getElementById('class_date');
    if (classDateEl && classDateEl.value) {
        url += '&class_date=' + encodeURIComponent(classDateEl.value);
    }

    fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (response) {
            renderStudents(response.students || [], response.today_count || 0, response.other_count || 0);
        });
}

// 2026-12-17 老师下拉按课程类别实时过滤（同课程管理页口径）：
// 初楷(书法52)只显示书法老师，英语类朱老师(215)不出现；未分类课程(category 0)显示全部。
// 代课仍可用：同课程的授课老师同类别，切换后在可见集合内手改即可。
function syncTeacherByCourse() {
    var tsel = document.getElementById('filter_teacher_id');
    if (!tsel || tsel.tagName !== 'SELECT') { return; }
    var csel = document.getElementById('course_id');
    var copt = csel && csel.options[csel.selectedIndex];
    var cat = copt ? (copt.getAttribute('data-category-id') || '0') : '0';
    var firstVisible = '';
    var curVal = String(tsel.value || '');
    var curVisible = false;
    for (var i = 0; i < tsel.options.length; i++) {
        var o = tsel.options[i];
        var tcat = o.getAttribute('data-cat') || '0';
        var show = (cat === '0') || (tcat === cat);
        o.hidden = !show;
        o.disabled = !show;
        if (show && !firstVisible) { firstVisible = o.value; }
        if (show && o.value === curVal) { curVisible = true; }
    }
    // 当前选中老师不在可见集合，自动切到第一位可见老师（防隐藏老师被提交）
    if (curVal && !curVisible && firstVisible) { tsel.value = firstVisible; }
}
document.getElementById('course_id').addEventListener('change', function () {
    // 切换课程时先按类别筛老师，再带出该课程的归属老师（须在可见集合内，可手改或勾代课覆盖）
    syncTeacherByCourse();
    var opt = this.options[this.selectedIndex];
    var tid = opt ? opt.getAttribute('data-teacher-id') : '';
    var tsel = document.getElementById('filter_teacher_id');
    if (tsel && tsel.tagName === 'SELECT' && tid) {
        for (var i = 0; i < tsel.options.length; i++) {
            if (tsel.options[i].value === String(tid) && !tsel.options[i].hidden) { tsel.value = String(tid); break; }
        }
    }
    if (this.value) { loadStudents(); }
});
// 初始加载/浏览器返回时按初始选中课程过滤（URL 带 course_id 进入的场景）
window.addEventListener('pageshow', syncTeacherByCourse);
document.getElementById('filter_teacher_id').addEventListener('change', function () {
    if (document.getElementById('course_id').value) { loadStudents(); }
});
document.getElementById('substitute_mode').addEventListener('change', function () {
    if (document.getElementById('course_id').value) { loadStudents(); }
});
<?php if ($isAdmin): ?>
document.getElementById('class_date').addEventListener('change', function () {
    if (document.getElementById('course_id').value) { loadStudents(); }
});
<?php endif; ?>

function renderStudents(students, todayCount, otherCount) {
    var container = document.getElementById('student_container');

    if (students.length === 0 && otherCount === 0) {
        container.innerHTML = '<div class="cra-empty"><i class="fa-solid fa-user-slash"></i><p>该课程暂无学生</p></div>';
        return;
    }

    if (students.length === 0 && otherCount > 0) {
        container.innerHTML = '<div class="cra-empty"><i class="fa-solid fa-calendar-xmark"></i><p>今天没有该课程的学生</p><p style="font-size:12px;color:#bbb;">勾选下方显示全部学生</p></div>' +
            '<div class="cra-toggle-row">' +
            '<label class="cra-toggle"><input type="checkbox" id="show_all_toggle" onchange="toggleShowAll()" ' + (showAllStudents ? 'checked' : '') + '><span>显示全部学生</span></label>' +
            '</div>';
        return;
    }

    window.currentStudents = students;

    // 按首字母分组（PHP 已按 A-Z 排序，'#' 排最后）
    var groups = {};
    var order = [];
    students.forEach(function (s) {
        var letter = s.initial || '#';
        if (!groups[letter]) {
            groups[letter] = [];
            order.push(letter);
        }
        groups[letter].push(s);
    });

    var html = '<div class="cra-student-toolbar">';
    html += '<div class="cra-search"><input type="text" id="student_search" placeholder="搜索学生姓名" oninput="filterStudents()"></div>';
    html += '<div class="cra-toolbar-row">';
    html += '<label class="cra-toggle"><input type="checkbox" id="show_all_toggle" onchange="toggleShowAll()" ' + (showAllStudents ? 'checked' : '') + '><span>全部（今日' + todayCount + '，其他' + otherCount + '）</span></label>';
    html += '<span class="cra-selected-count" id="selected_count">已选 0 人</span>';
    html += '<div class="cra-mini-btns"><button type="button" class="cra-mini-btn" onclick="selectAll()">全选</button><button type="button" class="cra-mini-btn" onclick="deselectAll()">取消</button></div>';
    html += '</div></div>';
    html += '<div class="cra-student-wrap">';
    html += '<div class="cra-student-list" id="student_list">';

    order.forEach(function (letter) {
        html += '<div class="cra-letter-group" id="letter_group_' + letter + '" data-letter="' + letter + '">';
        html += '<div class="cra-letter-head">' + letter + '</div>';
        groups[letter].forEach(function (s) {
            html += '<div class="cra-student-item" data-name="' + s.real_name + '" data-letter="' + letter + '">';
            html += '<input type="checkbox" name="student_ids[]" value="' + s.id + '" id="stu_' + s.id + '">';
            html += '<label class="cra-student-info" for="stu_' + s.id + '">';
            html += '<div class="cra-student-name">' + s.real_name;
            if (!s.has_class_today) {
                html += ' <span class="cra-tag-extra">加课</span>';
            }
            html += '</div>';
            html += '<div class="cra-student-meta">';
            html += '<span class="remaining">剩余 ' + s.remaining + ' 节</span>';
            if (s.class_time) {
                html += '<span class="class-time">' + s.class_time + '</span>';
            }
            html += '</div></label>';
            html += pointsSelectHtml(s.id);
            html += '</div>';
        });
        html += '</div>';
    });

    html += '</div>';
    // 右侧字母索引：只显示有学生的字母
    if (order.length > 1) {
        html += '<div class="cra-letter-index" id="letter_index">';
        order.forEach(function (letter) {
            html += '<span class="cra-letter-btn" data-letter="' + letter + '" onclick="scrollToLetter(\'' + letter + '\')">' + letter + '</span>';
        });
        html += '</div>';
    }
    html += '</div>';
    container.innerHTML = html;
}

function updateSelectedCount() {
    var n = document.querySelectorAll('input[name="student_ids[]"]:checked').length;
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

function toggleShowAll() {
    showAllStudents = document.getElementById('show_all_toggle').checked ? 1 : 0;
    loadStudents();
}

function filterStudents() {
    var keyword = document.getElementById('student_search').value.toLowerCase();
    var visibleLetters = {};
    document.querySelectorAll('.cra-student-item').forEach(function (item) {
        var name = item.getAttribute('data-name').toLowerCase();
        var show = name.indexOf(keyword) > -1;
        item.style.display = show ? '' : 'none';
        if (show) {
            visibleLetters[item.getAttribute('data-letter')] = true;
        }
    });
    // 隐藏没有可见学生的分组和对应索引字母
    document.querySelectorAll('.cra-letter-group').forEach(function (g) {
        g.style.display = visibleLetters[g.getAttribute('data-letter')] ? '' : 'none';
    });
    document.querySelectorAll('.cra-letter-btn').forEach(function (b) {
        b.style.display = visibleLetters[b.getAttribute('data-letter')] ? '' : 'none';
    });
}

function selectAll() {
    document.querySelectorAll('.cra-student-item input[name="student_ids[]"]').forEach(function (cb) {
        if (cb.closest('.cra-student-item').offsetParent === null) return; // 跳过被隐藏的
        cb.checked = true;
        cb.closest('.cra-student-item').classList.add('selected');
    });
    updateSelectedCount();
}

function deselectAll() {
    document.querySelectorAll('.cra-student-item input[name="student_ids[]"]').forEach(function (cb) {
        if (cb.closest('.cra-student-item').offsetParent === null) return;
        cb.checked = false;
        cb.closest('.cra-student-item').classList.remove('selected');
    });
    updateSelectedCount();
}

document.getElementById('student_container').addEventListener('change', function (e) {
    if (e.target.name === 'student_ids[]') {
        e.target.closest('.cra-student-item').classList.toggle('selected', e.target.checked);
        updateSelectedCount();
    }
});

document.getElementById('deductForm').addEventListener('submit', function (e) {
    var form = this;
    var checkedBoxes = form.querySelectorAll('input[name="student_ids[]"]:checked');

    if (checkedBoxes.length === 0) {
        return;
    }

    var courseId = document.getElementById('course_id').value;
    var hours = document.getElementById('hours').value;

    if (!courseId || hours <= 0) {
        return;
    }

    e.preventDefault();

    var studentIds = [];
    checkedBoxes.forEach(function (cb) {
        studentIds.push(cb.value);
    });

    var url = <?= json_encode($ajaxDuplicateUrl, JSON_UNESCAPED_UNICODE) ?>;
    url += (url.indexOf('?') >= 0 ? '&' : '?') + 'course_id=' + encodeURIComponent(courseId) + '&student_ids=' + encodeURIComponent(studentIds.join(','));
    var classDateEl = document.getElementById('class_date');
    var dayText = '今日';
    if (classDateEl && classDateEl.value) {
        url += '&class_date=' + encodeURIComponent(classDateEl.value);
        dayText = classDateEl.value;
    }
    fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (response) {
            if (response.has_duplicate) {
                var studentNames = response.students.join('、');
                alert('以下学生 ' + dayText + ' 已在该课程销过课：' + studentNames + '\n\n请选择其他学生。');
            } else {
                form.submit();
            }
        });
});

<?php if ($selectedCourseId > 0): ?>
document.addEventListener('DOMContentLoaded', function () { loadStudents(); });
<?php endif; ?>
</script>

<?php student_admin_footer(); ?>

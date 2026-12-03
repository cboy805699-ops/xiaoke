<?php
/** 消课录入（迁移自旧 pages/course_record_add.php，P11c；AJAX 契约逐字段等价） */
/** @var string $error */
/** @var array $pointsPresets */
/** @var bool $isAdmin */
/** @var int $uid */
use App\Core\Csrf;

require_once __DIR__ . '/../../student/views/_layout.php';

student_admin_header('消课录入', \App\Tenant\TenantResolver::url('course/records'));
student_admin_flash(\Plugin\course\CourseStudentService::flashGet());
?>
<?php if ($error): ?>
<div class="flash error"><?= e($error) ?></div>
<?php endif; ?>

<form method="POST" id="deductForm" action="<?= e($actionUrl) ?>">
  <?= Csrf::field() ?>
  <div class="panel">
    <strong>选择课程</strong><br><br>
    <?php if ($isAdmin): ?>
    <label>授课老师
      <select name="selected_teacher_id" id="filter_teacher_id">
        <option value="">全部老师</option>
        <?php foreach ($teachers as $t): ?>
        <option value="<?= (int)$t['id'] ?>"><?= e($t['real_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <?php else: ?>
    <input type="hidden" name="selected_teacher_id" id="filter_teacher_id" value="<?= (int)$uid ?>">
    <?php endif; ?>
    <br><br>
    <label>课程 *
      <select name="course_id" id="course_id" required>
        <option value="">请选择课程</option>
        <?php foreach ($courses as $c): ?>
        <option value="<?= (int)$c['id'] ?>" data-teacher-id="<?= (int)($c['teacher_id'] ?? 0) ?>" <?= $selectedCourseId === (int)$c['id'] ? 'selected' : '' ?>>
          <?= e($c['name']) ?> · ¥<?= e(number_format((float)$c['price'], 2)) ?>/节<?= !empty($c['teacher_name']) ? ' · ' . e($c['teacher_name']) : '' ?>
        </option>
        <?php endforeach; ?>
      </select>
    </label>
  </div>

  <div class="panel">
    <strong>选择学生</strong>
    <div id="student_container">
      <p class="muted">请先选择课程</p>
    </div>
  </div>

  <div class="panel">
    <strong>消课设置</strong><br><br>
    <label>节课数 <input type="number" name="hours" id="hours" step="1" min="1" value="1" required></label><br><br>
    <label>备注 <textarea name="remark" id="remark" rows="2" placeholder="选填，可记录上课情况" style="vertical-align:top"></textarea></label>
  </div>

  <button type="submit">确认消课</button>
</form>

<script>
var currentCourseId = 0;
var showAllStudents = 0;
var XK_POINTS_PRESETS = <?= json_encode($pointsPresets, JSON_UNESCAPED_UNICODE) ?>;

function pointsSelectHtml(studentId) {
    var html = '<span style="margin-left:8px" onclick="event.stopPropagation();">';
    html += '<select name="student_points[' + studentId + ']" data-sid="' + studentId + '">';
    html += '<option value="0" selected>0 积分</option>';
    XK_POINTS_PRESETS.forEach(function (p) {
        html += '<option value="' + p + '">' + p + ' 积分</option>';
    });
    html += '</select></span>';
    return html;
}

function loadStudents() {
    var courseId = document.getElementById('course_id').value;
    var teacherId = document.getElementById('filter_teacher_id').value;

    if (!courseId) {
        document.getElementById('student_container').innerHTML = '<p class="muted">请先选择课程</p>';
        return;
    }

    currentCourseId = courseId;
    document.getElementById('student_container').innerHTML = '<p class="muted">加载中...</p>';

    var url = <?= json_encode($ajaxStudentsUrl, JSON_UNESCAPED_UNICODE) ?>;
    url += (url.indexOf('?') >= 0 ? '&' : '?') + 'course_id=' + encodeURIComponent(courseId) + '&show_all=' + showAllStudents;
    if (teacherId) {
        url += '&teacher_id=' + encodeURIComponent(teacherId);
    }

    fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (response) {
            renderStudents(response.students || [], response.today_count || 0, response.other_count || 0);
        });
}

document.getElementById('course_id').addEventListener('change', function () { loadStudents(); });
document.getElementById('filter_teacher_id').addEventListener('change', function () {
    if (document.getElementById('course_id').value) { loadStudents(); }
});

function renderStudents(students, todayCount, otherCount) {
    var container = document.getElementById('student_container');

    if (students.length === 0 && otherCount === 0) {
        container.innerHTML = '<p class="muted">该课程暂无学生</p>';
        return;
    }
    if (students.length === 0 && otherCount > 0) {
        container.innerHTML = '<p class="muted">今天没有该课程的学生</p>' +
            '<label><input type="checkbox" id="show_all_toggle" onchange="toggleShowAll()" ' + (showAllStudents ? 'checked' : '') + '> 显示全部学生</label>';
        return;
    }

    window.currentStudents = students;

    // 按首字母分组（PHP 已按 A-Z 排序，'#' 排最后）
    var groups = {};
    var order = [];
    students.forEach(function (s) {
        var letter = s.initial || '#';
        if (!groups[letter]) { groups[letter] = []; order.push(letter); }
        groups[letter].push(s);
    });

    var html = '<div style="margin:8px 0">';
    html += '<input type="text" id="student_search" placeholder="搜索学生姓名" oninput="filterStudents()"> ';
    html += '<label><input type="checkbox" id="show_all_toggle" onchange="toggleShowAll()" ' + (showAllStudents ? 'checked' : '') + '> 全部（今日' + todayCount + '，其他' + otherCount + '）</label> ';
    html += '<span id="selected_count">已选 0 人</span> ';
    html += '<button type="button" class="gray" onclick="selectAll()">全选</button> ';
    html += '<button type="button" class="gray" onclick="deselectAll()">取消</button>';
    html += '</div>';

    order.forEach(function (letter) {
        html += '<div class="cra-letter-group" data-letter="' + letter + '" style="margin-bottom:6px">';
        html += '<strong style="font-size:12px;color:#888">' + letter + '</strong>';
        groups[letter].forEach(function (s) {
            html += '<div class="cra-student-item" data-name="' + s.real_name + '" data-letter="' + letter + '" style="padding:4px 0;border-bottom:1px dashed #eee">';
            html += '<label><input type="checkbox" name="student_ids[]" value="' + s.id + '"> ';
            html += s.real_name;
            if (!s.has_class_today) {
                html += ' <span class="tag">加课</span>';
            }
            html += ' — 剩余 ' + s.remaining + ' 节';
            if (s.class_time) {
                html += ' <span class="muted" style="font-size:12px">' + s.class_time + '</span>';
            }
            html += '</label>';
            html += pointsSelectHtml(s.id);
            html += '</div>';
        });
        html += '</div>';
    });

    container.innerHTML = html;
}

function updateSelectedCount() {
    var n = document.querySelectorAll('input[name="student_ids[]"]:checked').length;
    var el = document.getElementById('selected_count');
    if (el) { el.textContent = '已选 ' + n + ' 人'; }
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
        if (show) { visibleLetters[item.getAttribute('data-letter')] = true; }
    });
    document.querySelectorAll('.cra-letter-group').forEach(function (g) {
        g.style.display = visibleLetters[g.getAttribute('data-letter')] ? '' : 'none';
    });
}

function selectAll() {
    document.querySelectorAll('.cra-student-item input[name="student_ids[]"]').forEach(function (cb) {
        if (cb.closest('.cra-student-item').offsetParent === null) return;
        cb.checked = true;
    });
    updateSelectedCount();
}

function deselectAll() {
    document.querySelectorAll('.cra-student-item input[name="student_ids[]"]').forEach(function (cb) {
        if (cb.closest('.cra-student-item').offsetParent === null) return;
        cb.checked = false;
    });
    updateSelectedCount();
}

document.getElementById('student_container').addEventListener('change', function (e) {
    if (e.target.name === 'student_ids[]') { updateSelectedCount(); }
});

document.getElementById('deductForm').addEventListener('submit', function (e) {
    var form = this;
    var checkedBoxes = form.querySelectorAll('input[name="student_ids[]"]:checked');
    if (checkedBoxes.length === 0) { return; }
    var courseId = document.getElementById('course_id').value;
    var hours = document.getElementById('hours').value;
    if (!courseId || hours <= 0) { return; }

    e.preventDefault();

    var studentIds = [];
    checkedBoxes.forEach(function (cb) { studentIds.push(cb.value); });

    var url = <?= json_encode($ajaxDuplicateUrl, JSON_UNESCAPED_UNICODE) ?>;
    url += (url.indexOf('?') >= 0 ? '&' : '?') + 'course_id=' + encodeURIComponent(courseId) + '&student_ids=' + encodeURIComponent(studentIds.join(','));
    fetch(url, { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (response) {
            if (response.has_duplicate) {
                var studentNames = response.students.join('、');
                alert('以下学生今日已在该课程销过课：' + studentNames + '\n\n请选择其他学生。');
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

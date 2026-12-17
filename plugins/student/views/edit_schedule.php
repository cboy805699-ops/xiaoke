<?php
/**
 * 修改排课（R3-3 视觉还原 · 旧 pages/student_edit_schedule.php:188-399 + css/pages/student_edit_schedule.css?v=pages-2）。
 * 功能契约不变：POST student/edit-schedule（course_id/teacher_id/class_time[]）+
 * AJAX ?ajax_get_schedule=1（StudentScheduleController:77-103 返回 teacher_id/class_time/slot_capacity，
 * 容量键 used/max/full 与旧 ajax_get_schedule 同构）。
 *
 * @var array $student @var array $courses @var array $times @var array $days @var array $teachers @var string $error @var string $success @var string $csrfField @var string $ajaxUrl @var string $backUrl
 */
use App\Tenant\TenantResolver;

require __DIR__ . '/_layout.php';
student_admin_header('修改排课', $backUrl, '/assets/portal/css/pages/student_edit_schedule.css?v=pages-2');
if ($error !== '') {
    echo '<div class="alert alert-danger"><i class="fa-solid fa-exclamation-circle"></i> ' . e($error) . '</div>';
}
if ($success !== '') {
    echo '<div class="alert alert-success"><i class="fa-solid fa-check-circle"></i> ' . e($success) . '</div>';
}
$groupedTimes = [];
$classTimeMap = [];
foreach ($times as $t) {
    $groupedTimes[(int)$t['day_of_week']][] = $t;
    $classTimeMap[(int)$t['id']] = $t;
}
?>
<!-- 页面标题区域 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-calendar"></i>编辑排课
        </div>
    </div>
</div>

<div class="container">
    <!-- 学生信息卡片 -->
    <div class="student-profile-card">
        <div class="profile-avatar"><?= e(mb_substr((string)$student['real_name'], 0, 1)) ?></div>
        <h2 class="profile-name"><?= e((string)$student['real_name']) ?></h2>
        <p class="profile-phone"><i class="fa-solid fa-phone"></i> <?= e((string)($student['phone'] ?: '未绑定手机')) ?></p>
    </div>

    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-calendar-edit" style="color: #4e73df; margin-right: 6px;"></i> 修改上课时间
        </div>

        <form method="POST" action="<?= e(TenantResolver::url('student/edit-schedule', ['student_id' => $student['id']])) ?>" id="scheduleForm">
            <?= $csrfField ?>
            <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
            <div class="form-group">
                <label for="course_id"><i class="fa-solid fa-book"></i> 选择课程 <span class="required">*</span></label>
                <select name="course_id" id="course_id" class="form-control" required>
                    <option value="">请选择课程</option>
                    <?php foreach ($courses as $sc): ?>
                    <option value="<?= (int)$sc['course_id'] ?>">
                        <?= e((string)($sc['course_name'] ?: '#' . $sc['course_id'])) ?>
                        (<?= e((string)($sc['teacher_name'] ?: '未分配老师')) ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="teacher_id"><i class="fa-solid fa-user-tie"></i> 分配老师</label>
                <select name="teacher_id" id="teacher_id" class="form-control">
                    <option value="">请选择老师</option>
                    <?php foreach ($teachers as $t): ?>
                    <option value="<?= (int)$t['id'] ?>"><?= e((string)$t['real_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label><i class="fa-solid fa-clock"></i> 上课时间</label>
            </div>

            <?php if ($groupedTimes === []): ?>
            <div class="empty-state">
                <i class="fa-solid fa-calendar-xmark"></i>
                <p>暂无可选的上课时间</p>
            </div>
            <?php else: ?>
            <div class="class-time-section">
                <?php foreach ($days as $dayNum => $dayName): ?>
                <?php if (!empty($groupedTimes[$dayNum])): ?>
                <div class="day-section">
                    <div class="day-header-small"><?= e((string)$dayName) ?></div>
                    <div class="time-slot-grid-small">
                        <?php foreach ($groupedTimes[$dayNum] as $ct): ?>
                        <label class="time-slot-item-small">
                            <input type="checkbox" name="class_time[]" value="<?= (int)$ct['id'] ?>">
<?php $slotText = trim((string)($ct['label'] ?? '')) . ' ' . substr((string)$ct['start_time'], 0, 5) . '-' . substr((string)$ct['end_time'], 0, 5); ?>
                            <span><?= e(trim($slotText)) ?><span class="slot-capacity" data-slot-id="<?= (int)$ct['id'] ?>"></span></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <div class="form-actions">
                <a href="<?= e($backUrl) ?>" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 返回</a>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> 保存修改</button>
            </div>
        </form>
    </div>

    <?php if ($courses !== []): ?>
    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-book-open" style="color: #4e73df; margin-right: 6px;"></i> 当前课程安排
        </div>
        <?php foreach ($courses as $sc): ?>
        <div class="course-time-section">
            <div class="course-name-row">
                <strong><i class="fa-solid fa-graduation-cap"></i> <?= e((string)($sc['course_name'] ?: '#' . $sc['course_id'])) ?></strong>
                <?php if (!empty($sc['teacher_name'])): ?>
                <span class="text-muted">（<?= e((string)$sc['teacher_name']) ?>）</span>
                <?php endif; ?>
            </div>
            <?php
            $courseTimeIds = !empty($sc['class_time']) ? json_decode((string)$sc['class_time'], true) : [];
            $courseTimes = [];
            if (is_array($courseTimeIds)) {
                foreach ($courseTimeIds as $tid2) {
                    if (isset($classTimeMap[(int)$tid2])) {
                        $courseTimes[] = $classTimeMap[(int)$tid2];
                    }
                }
            }
            ?>
            <?php if ($courseTimes !== []): ?>
            <div class="course-time-tags">
                <?php foreach ($courseTimes as $ct): ?>
                <span class="class-time-tag"><?= e(trim((trim((string)($ct['label'] ?? '')) !== '' ? trim((string)$ct['label']) . ' ' : '') . (string)($days[(int)$ct['day_of_week']] ?? '') . ' ' . substr((string)$ct['start_time'], 0, 5) . '-' . substr((string)$ct['end_time'], 0, 5))) ?></span>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <div class="text-muted" style="font-size: 12px; margin-top: 8px;"><i class="fa-solid fa-clock"></i> 暂未设置上课时间</div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<script>
// 应用时段容量（报名人数/限定人数），已满且未勾选的时段禁用
function applySlotCapacity(capMap) {
    document.querySelectorAll('input[name="class_time[]"]').forEach(function(cb) {
        var slotId = cb.value;
        var capSpan = document.querySelector('.slot-capacity[data-slot-id="' + slotId + '"]');
        var label = cb.closest('.time-slot-item-small');
        var cap = capMap && capMap[slotId] ? capMap[slotId] : null;
        var full = !!(cap && cap.full && !cb.checked);
        var text = '';
        if (cap && parseInt(cap.max, 10) > 0) {
            text = full ? ' · 已满' : ' · ' + cap.used + '/' + cap.max;
        }
        if (capSpan) capSpan.textContent = text;
        if (label) label.classList.toggle('is-full', full);
        cb.disabled = full;
    });
}

// 清空容量显示（未选择课程时）
function clearSlotCapacity() {
    document.querySelectorAll('.slot-capacity').forEach(function(sp) {
        sp.textContent = '';
    });
    document.querySelectorAll('input[name="class_time[]"]').forEach(function(cb) {
        cb.disabled = false;
        var label = cb.closest('.time-slot-item-small');
        if (label) label.classList.remove('is-full');
    });
}

document.getElementById('course_id').addEventListener('change', function() {
    var courseId = this.value;
    if (!courseId) {
        clearSlotCapacity();
        return;
    }

    // 通过 AJAX 获取该课程的当前设置（新框架 ajaxUrl 等价旧 ajax_get_schedule=1）
    var xhr = new XMLHttpRequest();
    xhr.open('GET', <?= json_encode($ajaxUrl, JSON_UNESCAPED_UNICODE) ?> + '&course_id=' + courseId, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            if (res.teacher_id) {
                document.getElementById('teacher_id').value = res.teacher_id;
            }
            // 重置所有 checkbox
            document.querySelectorAll('input[name="class_time[]"]').forEach(function(cb) {
                cb.checked = false;
            });
            // 选中已有的上课时间
            if (res.class_time && Array.isArray(res.class_time)) {
                res.class_time.forEach(function(id) {
                    var cb = document.querySelector('input[name="class_time[]"][value="' + id + '"]');
                    if (cb) cb.checked = true;
                });
            }
            // 显示各时段报名人数/限定人数
            applySlotCapacity(res.slot_capacity || {});
        }
    };
    xhr.send();
});

// 切换老师后按新老师刷新时段容量
document.getElementById('teacher_id').addEventListener('change', function() {
    var courseId = document.getElementById('course_id').value;
    if (!courseId || !this.value) return;
    var xhr = new XMLHttpRequest();
    xhr.open('GET', <?= json_encode($ajaxUrl, JSON_UNESCAPED_UNICODE) ?> + '&course_id=' + courseId + '&cap_teacher_id=' + this.value, true);
    xhr.onreadystatechange = function() {
        if (xhr.readyState === 4 && xhr.status === 200) {
            var res = JSON.parse(xhr.responseText);
            applySlotCapacity(res.slot_capacity || {});
        }
    };
    xhr.send();
});
</script>

<?php student_admin_footer(); ?>

<?php
/**
 * 按课程设置上课时间（R3-3 视觉还原 · 旧 pages/student_course_time.php:126-250 + css/pages/student_course_time.css?v=pages-2）。
 * 功能契约不变：POST student/course-time（course_id/teacher_id/class_time[]，仅 UPDATE 不 INSERT）。
 * 差异备案：容量文案用 slotCapacityMap 的 used/max/full（CourseStudentService:266-271，
 * 与旧 ajax 同构；旧视图实读 used，旧 in-place 版误读 enrolled 已一并修正）。
 *
 * @var array $student @var array $courses @var int $courseId @var ?array $selected @var array $slotCapacityMap @var array $times @var array $days @var array $teachers @var string $csrfField @var string $backUrl
 */
use App\Tenant\TenantResolver;
use Plugin\student\StudentHourService;

require __DIR__ . '/_layout.php';
student_admin_header('设置上课时间', $backUrl, '/assets/portal/css/pages/student_course_time.css?v=pages-2');
student_admin_flash(StudentHourService::flashGet());
$groupedTimes = [];
foreach ($times as $t) {
    $groupedTimes[(int)$t['day_of_week']][] = $t;
}
?>
<!-- 页面标题区域 -->
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-clock"></i>设置上课时间
        </div>
        <?php if ($selected !== null): ?>
        <div class="page-title-actions">
            <button class="page-title-btn" type="submit" form="scheduleForm">保存</button>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="container">
    <!-- 学生信息卡片 -->
    <div class="student-profile-card">
        <div class="profile-avatar">
            <?= e(mb_substr((string)$student['real_name'], 0, 1)) ?>
        </div>
        <h2 class="profile-name"><?= e((string)$student['real_name']) ?></h2>
        <p class="profile-info"><i class="fa-solid fa-user"></i> 设置上课时间</p>
    </div>

    <?php if ($courses === []): ?>
    <div class="card">
        <div class="empty-state">
            <i class="fa-solid fa-book-open"></i>
            <p>该学生暂无购买课程，请先购买课程</p>
        </div>
    </div>
    <?php else: ?>
    <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
        <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
            <i class="fa-solid fa-book" style="color: #4e73df; margin-right: 6px;"></i> 选择课程
        </div>
        <div class="course-btn-list">
            <?php foreach ($courses as $cid => $cdata): ?>
            <a href="<?= e(TenantResolver::url('student/course-time', ['student_id' => $student['id'], 'course_id' => $cid])) ?>"
               class="course-btn <?= $courseId === (int)$cid ? 'active' : '' ?>">
                <i class="fa-solid fa-graduation-cap"></i> <?= e((string)$cdata['name']) ?>
                <?php if (!empty($cdata['times'])): ?>
                <span class="has-time"><i class="fa-solid fa-check"></i></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>

    <?php if ($selected !== null): ?>
    <form method="POST" class="form" id="scheduleForm"
          action="<?= e(TenantResolver::url('student/course-time', ['student_id' => $student['id']])) ?>">
        <?= $csrfField ?>
        <input type="hidden" name="student_id" value="<?= (int)$student['id'] ?>">
        <input type="hidden" name="course_id" value="<?= (int)$courseId ?>">
        <div class="card" style="background: white; border-radius: 10px; padding: 15px;">
            <div style="font-size: 16px; font-weight: 600; color: #333; padding-bottom: 10px; border-bottom: 1px solid #f0f0f0;">
                <i class="fa-solid fa-clock" style="color: #4e73df; margin-right: 6px;"></i> <?= e((string)$selected['name']) ?>
            </div>
            <div class="course-time-section">
                <div class="form-group">
                    <label for="teacher_id"><i class="fa-solid fa-user-tie"></i> 授课老师</label>
                    <select name="teacher_id" id="teacher_id" class="form-control" required>
                        <option value="">请选择老师</option>
                        <?php foreach ($teachers as $teacher): ?>
                        <option value="<?= (int)$teacher['id'] ?>" <?= (int)$selected['teacher_id'] === (int)$teacher['id'] ? 'selected' : '' ?>>
                            <?= e((string)$teacher['real_name']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label><i class="fa-solid fa-calendar"></i> 上课时间</label>
                </div>

                <?php if ($groupedTimes === []): ?>
                <div class="empty-state">
                    <i class="fa-solid fa-calendar-xmark"></i>
                    <p>暂无可选的上课时间</p>
                </div>
                <?php else: ?>
                <?php foreach ($days as $dayNum => $dayName): ?>
                <?php if (!empty($groupedTimes[$dayNum])): ?>
                <div class="day-section">
                    <div class="day-header-small"><?= e((string)$dayName) ?></div>
                    <div class="time-slot-grid-small">
                        <?php foreach ($groupedTimes[$dayNum] as $ct): ?>
                        <?php
                        $ctId = (int)$ct['id'];
                        $isChecked = in_array($ctId, array_map('intval', (array)$selected['times']), true);
                        $cap = $slotCapacityMap[$ctId] ?? null;
                        $isFull = $cap && !empty($cap['full']) && !$isChecked;
                        $capText = '';
                        if ($cap && (int)$cap['max'] > 0) {
                            $capText = $isFull
                                ? '已满'
                                : ((int)$cap['used'] . '/' . (int)$cap['max']);
                        }
                        ?>
                        <label class="time-slot-item-small<?= $isFull ? ' is-full' : '' ?>">
                            <input type="checkbox" name="class_time[]" value="<?= $ctId ?>"
                                   <?= $isChecked ? 'checked' : '' ?>
                                   <?= $isFull ? 'disabled' : '' ?>>
                            <span><?= e(substr((string)$ct['start_time'], 0, 5)) ?>-<?= e(substr((string)$ct['end_time'], 0, 5)) ?><?= $capText !== '' ? ' · ' . $capText : '' ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> 保存</button>
            <a href="<?= e($backUrl) ?>" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> 返回学生编辑</a>
        </div>
    </form>
    <?php else: ?>
    <div class="card">
        <div class="empty-state">
            <i class="fa-solid fa-hand-pointer"></i>
            <p>请点击上方课程按钮设置上课时间</p>
        </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<?php student_admin_footer(); ?>

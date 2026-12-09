<?php
/** 重新选择上课时间（迁移自旧 pages/edit_class_time.php，P10b） */
require_once __DIR__ . '/../../portal/views/_layout.php';
use App\Core\Csrf;

portal_layout_header('重新选择上课时间', '', '/assets/portal/css/pages/edit_class_time.css?v=pages-4');
?>

<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-clock"></i>重新选择上课时间</div>
        <div class="page-title-actions">
            <button class="page-title-btn" type="submit" form="scheduleForm"><?= $needApproval ? '提交' : '保存' ?></button>
        </div>
    </div>
</div>

<div class="container">
    <div class="card">
        <div class="welcome-header">
            <h2><i class="fa-solid fa-calendar-edit"></i> <?= e($course['name']) ?></h2>
            <?php if (!empty($course['teacher_name'])): ?>
            <p class="course-info-text"><i class="fa-solid fa-user"></i> <?= e($course['teacher_name']) ?></p>
            <?php endif; ?>
            <p class="course-info-text" style="margin-top:6px;color:#64748b;font-size:13px;">
                请从校区已开放的时段中选择上课时间，<?= $needApproval ? '提交后需管理员确认才生效' : '保存后立即生效' ?>
            </p>
        </div>
    </div>

    <?php if ($pendingAt !== ''): ?>
    <div class="card" style="border-left:4px solid var(--xk-link-blue,#2563eb);">
        <div style="font-size:13px;line-height:1.8;color:#334155;">
            <div style="font-weight:600;color:var(--xk-link-blue,#2563eb);"><i class="fa-solid fa-hourglass-half"></i> 调课申请审核中</div>
            <div>原时间：<?= e($oldLabel) ?></div>
            <div>申请时间：<?= e(\Plugin\course\CourseStudentService::timeLabel($pendingIds)) ?></div>
            <div style="color:#64748b;font-size:12px;margin-top:2px;">提交于 <?= e($pendingAt) ?>，管理员确认后生效</div>
        </div>
    </div>
    <?php endif; ?>

    <form method="POST" class="form" id="scheduleForm" action="<?= e($actionUrl) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="course_id" value="<?= (int)$course['id'] ?>">
        <div class="day-selector">
            <?php
            $dayIndex = 0;
            foreach ($days as $dayNum => $dayName):
                if (empty($grouped[$dayNum])) continue;
                $dayIndex++;
            ?>
            <?php if ($dayIndex === 1): ?><div class="day-row"><?php endif; ?>
                <div class="day-btn<?= !empty($selectedDays[$dayNum]) ? ' active' : '' ?>" onclick="toggleDay(<?= (int)$dayNum ?>)" id="btn-<?= (int)$dayNum ?>">
                    <span class="day-name"><?= e($dayName) ?></span>
                    <span class="day-arrow" id="arrow-<?= (int)$dayNum ?>">
                        <i class="fa-solid fa-chevron-<?= !empty($selectedDays[$dayNum]) ? 'up' : 'down' ?>"></i>
                    </span>
                </div>
            <?php if ($dayIndex === 3): ?>
            </div>
            <?php $dayIndex = 0; ?>
            <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($dayIndex > 0 && $dayIndex < 3): ?></div><?php endif; ?>
        </div>

        <?php foreach ($days as $dayNum => $dayName): ?>
        <?php if (!empty($grouped[$dayNum])): ?>
        <div class="time-panel" id="panel-<?= (int)$dayNum ?>" style="display: <?= !empty($selectedDays[$dayNum]) ? 'block' : 'none' ?>;">
            <div class="time-panel-header"><i class="fa-solid fa-clock"></i> <?= e($dayName) ?> 可选时间</div>
            <div class="time-slot-grid">
                <?php foreach ($grouped[$dayNum] as $ct): ?>
                <?php
                $ctId = (int)$ct['id'];
                $isChecked = in_array($ctId, $selected, true);
                $cap = $capacity[$ctId] ?? null;
                $isFull = $cap && !empty($cap['full']) && !$isChecked;
                $capText = '';
                if ($cap && (int)$cap['max'] > 0) {
                    $capText = $isFull ? '已满' : ((int)$cap['used'] . '/' . (int)$cap['max']);
                }
                ?>
                <label class="time-slot-item<?= $isFull ? ' is-full' : '' ?>">
                    <input type="checkbox" name="class_time[]" value="<?= $ctId ?>"
                           <?= $isChecked ? 'checked' : '' ?>
                           <?= $isFull ? 'disabled' : '' ?>
                           onclick="event.stopPropagation();">
                    <span class="slot-time"><?= substr((string)$ct['start_time'], 0, 5) ?> - <?= substr((string)$ct['end_time'], 0, 5) ?><?= $capText !== '' ? ' · ' . e($capText) : '' ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($grouped === []): ?>
        <div class="card">
            <div class="empty-state">
                <i class="fa-solid fa-calendar-xmark"></i>
                <p>暂无可选的上课时间，请联系管理员</p>
            </div>
        </div>
        <?php else: ?>
        <button type="submit" class="btn btn-primary btn-block"><i class="fa-solid fa-<?= $needApproval ? 'paper-plane' : 'save' ?>"></i> <?= $needApproval ? '提交调课申请' : '保存选择' ?></button>
        <a href="<?= e($cancelUrl) ?>" class="btn btn-secondary btn-block" style="margin-top: 10px;"><i class="fa-solid fa-times"></i> 取消</a>
        <?php endif; ?>
    </form>
</div>

<script>
function toggleDay(dayNum) {
    var btn = document.getElementById('btn-' + dayNum);
    var panel = document.getElementById('panel-' + dayNum);
    var arrow = document.getElementById('arrow-' + dayNum);
    if (panel.style.display === 'none') {
        panel.style.display = 'block';
        arrow.innerHTML = '<i class="fa-solid fa-chevron-up"></i>';
        btn.classList.add('active');
    } else {
        panel.style.display = 'none';
        arrow.innerHTML = '<i class="fa-solid fa-chevron-down"></i>';
        btn.classList.remove('active');
    }
}
</script>

<?php portal_layout_footer(); ?>

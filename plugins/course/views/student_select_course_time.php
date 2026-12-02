<?php
/** 选择课程（迁移自旧 pages/select_course_time.php，P10b） */
require_once __DIR__ . '/../../portal/views/_layout.php';
use App\Tenant\TenantResolver;

portal_layout_header('选择课程', '', '/assets/portal/css/pages/select_course_time.css?v=pages-1');
?>

<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-clock"></i>选择上课时间</div>
        <div class="page-title-actions"></div>
    </div>
</div>

<div class="container">
    <div class="card">
        <div class="welcome-header">
            <h2><i class="fa-solid fa-clock"></i> 请选择要修改上课时间的课程</h2>
            <p>点击课程卡片进入时间选择</p>
        </div>
    </div>

    <div class="course-list">
        <?php foreach ($courses as $course): ?>
        <a href="<?= e(TenantResolver::url('course/time/edit/' . (int)$course['course_id'])) ?>" class="course-card">
            <div class="course-cover course-cover-default"><i class="fa-solid fa-book"></i></div>
            <div class="course-info">
                <div class="course-name"><?= e($course['course_name']) ?></div>
                <?php if ($course['teacher_name'] !== ''): ?>
                <div class="course-teacher"><i class="fa-solid fa-user"></i> <?= e($course['teacher_name']) ?></div>
                <?php endif; ?>
                <div class="course-meta">
                    <span class="course-hours"><i class="fa-solid fa-clock"></i> 已购 <?= (int)$course['total_purchased'] ?> 节</span>
                </div>
            </div>
            <div class="course-arrow"><i class="fa-solid fa-chevron-right"></i></div>
        </a>
        <?php endforeach; ?>
    </div>

    <div style="margin-top: 15px;">
        <a href="<?= e($backUrl) ?>" class="btn btn-secondary btn-block"><i class="fa-solid fa-arrow-left"></i> 返回</a>
    </div>
</div>

<?php portal_layout_footer('my_courses'); ?>

<?php
/** 课程详情（迁移自旧 pages/my_course_detail.php，P10b） */
require_once __DIR__ . '/../../portal/views/_layout.php';
use Plugin\course\CourseStudentService as S;

portal_layout_header('课程详情', 'page-student', '/assets/portal/css/pages/my_course_detail.css?v=pages-6');
?>

<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title"><i class="fa-solid fa-info-circle"></i>课程详情</div>
    </div>
</div>

<div class="container">
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'error' ? 'danger' : e($flash['type']) ?>">
        <i class="fa-solid fa-<?= $flash['type'] === 'error' ? 'exclamation-circle' : 'check-circle' ?>"></i>
        <?= e($flash['message']) ?>
    </div>
    <?php endif; ?>

    <div class="card course-header-card">
        <div class="course-cover-large course-cover-default"><i class="fa-solid fa-book-open"></i></div>
        <div class="course-detail-info">
            <h2 class="course-title"><?= e($course['name']) ?></h2>
            <?php if (!empty($course['teacher_name'])): ?>
            <div class="course-teacher-info"><i class="fa-solid fa-user-tie"></i> 授课老师：<?= e($course['teacher_name']) ?></div>
            <?php endif; ?>
            <div class="course-time-block">
                <div class="course-time-info<?= $timeDisplay !== '' ? '' : ' no-time' ?>">
                    <i class="fa-solid fa-clock"></i>
                    <span>上课时间：<?= $timeDisplay !== '' ? e($timeDisplay) : '未设置' ?></span>
                </div>
                <a href="<?= e($editTimeUrl) ?>" class="course-time-action">
                    <i class="fa-solid fa-calendar-days"></i>
                    <?= $timeDisplay !== '' ? '修改上课时间' : '设置上课时间' ?>
                </a>
                <p class="course-time-hint">可选时间为校区已开放的上课时段</p>
                <?php if ($pendingDisplay !== ''): ?>
                <p class="course-time-hint" style="color:var(--xk-link-blue,#2563eb);">
                    <i class="fa-solid fa-hourglass-half"></i> 调课申请审核中：<?= e($pendingDisplay) ?>
                </p>
                <?php endif; ?>
            </div>
            <?php if (!empty($course['description'])): ?>
            <div class="course-desc"><?= e($course['description']) ?></div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="section-title"><i class="fa-solid fa-chart-pie"></i> 课时统计</div>
        <div class="stats-grid">
            <div class="stat-item"><div class="stat-value"><?= (int)$totalPurchased ?></div><div class="stat-label">已购课时</div></div>
            <div class="stat-item"><div class="stat-value"><?= (int)$totalDeducted ?></div><div class="stat-label">已消课时</div></div>
            <div class="stat-item highlight"><div class="stat-value"><?= (int)$remaining ?></div><div class="stat-label">剩余课时</div></div>
        </div>
        <div class="total-amount"><i class="fa-solid fa-wallet"></i> 累计消费：<span class="amount">¥<?= e(S::money($totalAmount)) ?></span></div>
    </div>

    <div id="courseRecords">
    <?php if ($purchaseRows !== []): ?>
    <div class="card">
        <div class="section-title"><i class="fa-solid fa-shopping-cart"></i> 购买记录</div>
        <div class="record-list">
            <?php foreach ($purchaseRows as $pr): ?>
            <div class="record-item">
                <div class="record-main">
                    <div class="record-title"><i class="fa-solid fa-plus-circle"></i> 购买 <strong><?= (int)$pr['hours'] ?></strong> 节课</div>
                    <div class="record-amount"><i class="fa-solid fa-yen-sign"></i> <?= e(S::money($pr['amount'])) ?></div>
                </div>
                <div class="record-meta">
                    <span><i class="fa-solid fa-calendar"></i> <?= e((string)$pr['created_at']) ?></span>
                    <?php if (!empty($pr['operator_name'])): ?><span><i class="fa-solid fa-user"></i> <?= e($pr['operator_name']) ?></span><?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($deductRows !== []): ?>
    <div class="card">
        <div class="section-title"><i class="fa-solid fa-minus-circle"></i> 销课记录</div>
        <div class="record-list">
            <?php foreach ($deductRows as $dr): ?>
            <div class="record-item deduct">
                <div class="record-main">
                    <div class="record-title"><i class="fa-solid fa-minus-circle"></i> 销课 <strong><?= (int)$dr['hours'] ?></strong> 节</div>
                    <div class="record-amount deduct">-<?= (int)$dr['hours'] ?> 节</div>
                </div>
                <div class="record-meta">
                    <span><i class="fa-solid fa-calendar"></i> <?= e((string)$dr['created_at']) ?></span>
                    <?php if (!empty($dr['operator_name'])): ?><span><i class="fa-solid fa-user"></i> <?= e($dr['operator_name']) ?></span><?php endif; ?>
                    <?php if (!empty($dr['remark'])): ?><span><i class="fa-solid fa-comment"></i> <?= e($dr['remark']) ?></span><?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($purchaseRows === [] && $deductRows === []): ?>
    <div class="card">
        <div class="section-title"><i class="fa-solid fa-list"></i> 课程记录</div>
        <div class="empty-records">暂无购买或销课记录</div>
    </div>
    <?php endif; ?>
    </div>
</div>

<div class="bottom-bar">
    <a href="javascript:void(0)" class="btn-bottom btn-outline" id="btnViewRecords" role="button"><i class="fa-solid fa-list"></i>&nbsp;查看记录</a>
    <a href="<?= e($messageUrl) ?>" class="btn-bottom btn-primary"><i class="fa-solid fa-comment-dots"></i>&nbsp;联系老师</a>
</div>

<script>
(function () {
    var btn = document.getElementById('btnViewRecords');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var el = document.getElementById('courseRecords');
        if (!el) return;
        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
})();
</script>

<?php portal_layout_footer('my_courses'); ?>

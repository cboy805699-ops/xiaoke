<?php
/**
 * 课程展示 — P10d 迁移自旧 pages/course_show.php。
 * courses 表没有 cover_image 字段：封面固定用默认图标，不查询该列。
 */
require __DIR__ . '/_layout.php';

portal_layout_header('课程展示', '', '/assets/portal/css/pages/course_show.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-book"></i>课程展示
        </div>
    </div>
</div>

<div class="course-list">
    <?php if (empty($courses)): ?>
    <div class="empty-state">
        <i class="fa-solid fa-book-open"></i>
        <p>暂无课程</p>
    </div>
    <?php else: ?>
    <div class="course-grid">
        <?php foreach ($courses as $c): ?>
        <div class="course-card">
            <div class="course-cover">
                <i class="fa-solid fa-book-open default-icon"></i>
            </div>
            <div class="course-info">
                <div class="course-name"><?= e($c['name']) ?></div>
                <div class="course-desc"><?= e($c['description'] ?: '暂无简介') ?></div>
                <div class="course-meta">
                    <span class="course-price">
                        ¥<?= e($formatMoney($c['price'] ?? 0)) ?>/课时
                    </span>
                    <?php if (!empty($c['teacher_name'])): ?>
                    <span class="course-teacher"><?= e($c['teacher_name']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?= $pagination($total, $page, 'portal/public/course-show') ?>
    <?php endif; ?>
</div>

<?php portal_layout_footer($activePage); ?>

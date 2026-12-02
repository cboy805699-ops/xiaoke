<?php
/**
 * 师资力量 — P10d 迁移自旧 pages/teacher_show.php。
 * 头像统一走 P10dService::avatarHtml（由控制器以闭包传入），兼容 preset/http/uploads/首字母。
 */
require __DIR__ . '/_layout.php';

portal_layout_header('师资力量', '', '/assets/portal/css/pages/teacher_show.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-users"></i>师资力量
        </div>
    </div>
</div>

<div class="teacher-list">
    <?php if (empty($teachers)): ?>
    <div class="empty-state">
        <i class="fa-solid fa-user-tie"></i>
        <p>暂无老师信息</p>
    </div>
    <?php else: ?>
    <div class="teacher-grid">
        <?php foreach ($teachers as $t): ?>
        <div class="teacher-card">
            <div class="teacher-avatar">
                <?= $avatarHtml($t['avatar'] ?? null, (string)$t['real_name'], 64) ?>
            </div>
            <div class="teacher-info">
                <div class="teacher-name"><?= e($t['real_name']) ?></div>
                <div class="teacher-bio">资深教师，教学经验丰富</div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?= $pagination($total, $page, 'portal/public/teacher-show') ?>
    <?php endif; ?>
</div>

<?php portal_layout_footer($activePage); ?>

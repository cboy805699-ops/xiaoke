<?php
/**
 * 课程视频列表（P10d 迁移自旧 pages/video_list.php）：
 * 标题栏、视频卡片（封面/时长/课程/个人进度）、上一页-下一页分页。
 */
use Plugin\portal\P10dService;

require __DIR__ . '/_layout.php';

portal_layout_header('视频学习', '', '/assets/portal/css/pages/video_list.css?v=pages-2');

$isStudentView = P10dService::isStudent();
$totalPages = (int)ceil((int)$total / max(1, (int)$perPage));
$buildPageUrl = static fn(int $p): string => $menuUrl('index.php?action=video_list&page=' . $p);
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-video"></i>视频学习
        </div>
    </div>
</div>

<div class="video-list">
    <?php if (empty($videos)): ?>
    <div class="empty-state">
        <i class="fa-solid fa-video"></i>
        <p>暂无视频</p>
    </div>
    <?php else: ?>
    <?php foreach ($videos as $video): ?>
        <?php
        $playHref = $menuUrl('index.php?action=video_play&id=' . (int)$video['id']);
        $duration = (int)($video['duration'] ?? 0);
        $progressSeconds = (int)($video['progress'] ?? 0);
        // 旧站直接相除；PHP 8 下 duration=0 会抛 DivisionByZeroError，这里补 0 保护
        $progressPct = $duration > 0 ? min(100, (int)round(($progressSeconds / $duration) * 100)) : 0;
        ?>
    <div class="video-card">
        <div class="video-cover" onclick="location.href='<?= e($playHref) ?>'">
            <div class="play-icon"><i class="fa-solid fa-play"></i></div>
            <?php if (!empty($video['cover_image'])): ?>
            <img src="<?= e($video['cover_image']) ?>" alt="<?= e($video['title']) ?>">
            <?php endif; ?>
            <div class="video-duration"><?= gmdate('i:s', $duration) ?></div>
        </div>
        <div class="video-info">
            <div class="video-title"><?= e($video['title']) ?></div>
            <div class="video-course"><i class="fa-solid fa-book"></i> <?= e(!empty($video['course_name']) ? $video['course_name'] : '未分类') ?></div>
            <?php if ($isStudentView && isset($video['progress']) && $video['progress'] !== null): ?>
            <div class="video-progress">
                <div class="progress-bar">
                    <div class="progress-fill" style="width: <?= $progressPct ?>%"></div>
                </div>
                <span class="progress-text <?= !empty($video['is_completed']) ? 'completed' : '' ?>">
                    <i class="fa-solid <?= !empty($video['is_completed']) ? 'fa-check-circle' : 'fa-spinner' ?>"></i>
                    <?= !empty($video['is_completed']) ? '已完成' : '学习中' ?>
                </span>
            </div>
            <?php endif; ?>
        </div>
        <a href="<?= e($playHref) ?>" class="video-btn">
            <i class="fa-solid <?= $progressSeconds > 0 ? 'fa-play' : 'fa-circle-play' ?>"></i>
            <?= $progressSeconds > 0 ? '继续' : '学习' ?>
        </a>
    </div>
    <?php endforeach; ?>

    <?php if ($totalPages > 1): ?>
    <div class="pagination">
        <?php if ($page > 1): ?>
        <a href="<?= e($buildPageUrl($page - 1)) ?>">上一页</a>
        <?php endif; ?>
        <span class="page-info">第 <?= (int)$page ?> / <?= $totalPages ?> 页</span>
        <?php if ($page < $totalPages): ?>
        <a href="<?= e($buildPageUrl($page + 1)) ?>">下一页</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<?php portal_layout_footer($activePage); ?>

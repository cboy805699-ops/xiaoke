<?php
/**
 * 公开视频播放 — P10d 迁移自旧 pages/public_video_play.php。
 * GET 即播放数 +1（服务层原子 UPDATE 后重读）；playsinline 必须保留（微信 iOS 需要）。
 */
require __DIR__ . '/_layout.php';

portal_layout_header('视频播放', '', '/assets/portal/css/pages/public_video_play.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-play"></i>视频播放
        </div>
    </div>
</div>

<div class="video-player-box">
    <video src="<?= e($video['video_path']) ?>"
           controls autoplay playsinline
           poster="<?= e($video['cover_image']) ?>"></video>
</div>

<div class="video-info-section">
    <h1 class="video-play-title"><?= e($video['title']) ?></h1>
    <div class="video-play-meta">
        <span><i class="fa-solid fa-eye"></i> <?= (int)$video['view_count'] ?>播放</span>
        <?php if (!empty($video['duration'])): ?>
        <span><i class="fa-solid fa-clock"></i> <?= e(gmdate('i:s', (int)$video['duration'])) ?></span>
        <?php endif; ?>
    </div>
    <?php if (!empty($video['description'])): ?>
    <div class="video-play-desc"><?= nl2br(e($video['description'])) ?></div>
    <?php endif; ?>
</div>

<?php portal_layout_footer($activePage); ?>

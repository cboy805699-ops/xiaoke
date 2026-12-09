<?php
/**
 * 公开课程（视频列表）— P10d 迁移自旧 pages/public_course_list.php。
 * 点击卡片只把 video_path 塞进弹窗 <video> 播放：不跳 public_video_play、不增 view_count。
 */
require __DIR__ . '/_layout.php';

portal_layout_header('公开课程', '', '/assets/portal/css/pages/public_course_list.css?v=pages-2');
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-video"></i>公开课程
        </div>
    </div>
</div>

<div class="video-list">
    <?php if (empty($videos)): ?>
    <div class="empty-state">
        <i class="fa-solid fa-video"></i>
        <p>暂无公开课程</p>
    </div>
    <?php else: ?>
    <div class="video-grid">
        <?php foreach ($videos as $v): ?>
        <div class="video-card"
             data-video-path="<?= e($v['video_path']) ?>"
             data-title="<?= e($v['title']) ?>"
             onclick="playVideo(this)">
            <div class="video-cover">
                <?php if (!empty($v['cover_image'])): ?>
                <img src="<?= e($v['cover_image']) ?>" alt="<?= e($v['title']) ?>">
                <?php else: ?>
                <i class="fa-solid fa-video" style="font-size: 30px; color: var(--xk-primary-hover,#4e73df);"></i>
                <?php endif; ?>
                <div class="play-icon">
                    <i class="fa-solid fa-play"></i>
                </div>
            </div>
            <div class="video-info">
                <div class="video-title"><?= e($v['title']) ?></div>
                <div class="video-meta">
                    <?php if (!empty($v['duration'])): ?>
                    <?= e(gmdate('i:s', (int)$v['duration'])) ?>
                    <?php endif; ?>
                    <?php if (!empty($v['view_count'])): ?>
                    | <?= (int)$v['view_count'] ?>次观看
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <?= $pagination($total, $page, 'portal/public/course-list') ?>
    <?php endif; ?>
</div>

<!-- 视频播放弹窗（不跳转播放页、不计播放数） -->
<div class="video-modal" id="videoModal">
    <div class="video-modal-content">
        <div class="video-modal-close" onclick="closeVideoModal()">
            <i class="fa-solid fa-times"></i>
        </div>
        <video id="videoPlayer" controls playsinline></video>
        <div class="video-modal-title" id="videoModalTitle"></div>
    </div>
</div>

<script>
function playVideo(el) {
    var modal = document.getElementById('videoModal');
    var player = document.getElementById('videoPlayer');
    var titleEl = document.getElementById('videoModalTitle');
    player.src = el.getAttribute('data-video-path');
    titleEl.textContent = el.getAttribute('data-title');
    modal.classList.add('active');
    player.play();
}

function closeVideoModal() {
    var modal = document.getElementById('videoModal');
    var player = document.getElementById('videoPlayer');
    player.pause();
    player.src = '';
    modal.classList.remove('active');
}

document.getElementById('videoModal').addEventListener('click', function (e) {
    if (e.target === this) {
        closeVideoModal();
    }
});
</script>

<?php portal_layout_footer($activePage); ?>

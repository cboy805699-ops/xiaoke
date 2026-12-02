<?php
/**
 * 视频播放（P10d 迁移自旧 pages/video_play.php）：
 * 播放器（续播/每 5 秒上报/播完标记完成）、视频信息、返回列表、隐藏进度表单。
 */
use App\Core\Csrf;

require __DIR__ . '/_layout.php';

portal_layout_header('视频播放', '', '/assets/portal/css/pages/video_play.css?v=pages-1');

$duration = (int)($video['duration'] ?? 0);
$lastTime = (int)($progress['progress'] ?? 0);
?>
<div class="page-title-box">
    <div class="page-title-row">
        <div class="page-title">
            <i class="fa-solid fa-play"></i>视频播放
        </div>
        <div class="page-title-actions">
        </div>
    </div>
</div>

<div class="video-player-card">
    <div class="video-player-container">
        <video id="videoPlayer" controls poster="<?= e($video['cover_image'] ?? '') ?>">
            <source src="<?= e($video['file_path'] ?? '') ?>" type="video/mp4">
            您的浏览器不支持视频播放
        </video>
    </div>
</div>

<div class="video-info-card">
    <div class="video-title"><i class="fa-solid fa-video"></i> <?= e($video['title']) ?></div>
    <div class="video-meta"><i class="fa-solid fa-book"></i> 课程: <?= e(!empty($video['course_name']) ? $video['course_name'] : '未分类') ?></div>
    <div class="video-meta"><i class="fa-solid fa-clock"></i> 时长: <?= gmdate('H:i:s', $duration) ?></div>
    <?php if (!empty($video['description'])): ?>
    <div class="video-desc">
        <strong><i class="fa-solid fa-info-circle"></i> 简介:</strong>
        <?= nl2br(e($video['description'])) ?>
    </div>
    <?php endif; ?>
</div>

<div class="back-card">
    <a href="<?= e($menuUrl('index.php?action=video_list')) ?>" class="back-link"><i class="fa-solid fa-arrow-left"></i> 返回列表</a>
</div>

<form id="progressForm" method="POST" action="<?= e($playUrl) ?>" style="display: none;">
    <?= Csrf::field() ?>
    <input type="hidden" name="current_time" id="currentTime">
    <input type="hidden" name="is_completed" id="isCompleted">
</form>

<script>
(function () {
    var video = document.getElementById('videoPlayer');
    var lastTime = <?= $lastTime ?>;
    var savedTime = 0;
    var playUrl = <?= json_encode($playUrl, JSON_UNESCAPED_SLASHES) ?>;
    var csrfToken = <?= json_encode($csrfToken) ?>;

    video.currentTime = lastTime;

    video.addEventListener('timeupdate', function () {
        var currentTime = Math.floor(video.currentTime);
        if (currentTime - savedTime >= 5) {
            savedTime = currentTime;
            saveProgress(currentTime, 0);
        }
    });

    video.addEventListener('ended', function () {
        saveProgress(Math.floor(video.duration), 1);
    });

    function saveProgress(time, completed) {
        document.getElementById('currentTime').value = time;
        document.getElementById('isCompleted').value = completed;
        var formData = new FormData(document.getElementById('progressForm'));
        if (!formData.has('_csrf')) {
            formData.append('_csrf', csrfToken);
        }
        fetch(playUrl, { method: 'POST', body: formData });
    }
})();
</script>

<?php portal_layout_footer(); ?>

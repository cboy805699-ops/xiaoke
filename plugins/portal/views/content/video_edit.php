<?php

/**
 * 公开课程编辑（P11e，等价旧 public_video_edit.php；含 ?ajax_upload=1 客户端回退端点）
 * @var int $videoId
 * @var array|null $video
 * @var string $error
 * @var string $listUrl
 * @var string $formUrl
 * @var string $uploadUrl
 */
require_once __DIR__ . '/../_admin_layout.php';
admin_layout_header($videoId > 0 ? '编辑公开课程' : '添加公开课程', '内容', $listUrl);
/* DF-011 页级 CSS 补齐（css-batch-dev 2026-12-09）：旧 css/pages/public_video_edit.css
   form-card/上传区/进度条 token 化等价实现（页内 scoped）；上传 JS 契约不动。 */
$e = 'htmlspecialchars';
?>
<style>
/* 旧 css/pages/public_video_edit.css token 化等价实现 */
#videoForm { background: var(--xk-surface); border-radius: 10px; padding: 20px; box-shadow: var(--xk-shadow); border: 1px solid var(--xk-border); }
#videoForm label { display: block; margin-bottom: 8px; font-size: 13px; color: var(--xk-text-2); font-weight: 500; }
#videoForm input[type="text"], #videoForm input[type="number"], #videoForm textarea { width: 100%; border: 1px solid var(--xk-border); border-radius: 8px; padding: 10px 12px; font-size: 14px; outline: none; background: var(--xk-surface); color: var(--xk-text); box-sizing: border-box; }
#videoForm textarea { min-height: 80px; resize: vertical; line-height: 1.6; }
#videoForm input:focus, #videoForm textarea:focus { border-color: var(--xk-primary); box-shadow: var(--xk-focus-ring); }
#videoForm .row { margin-bottom: 15px; }
.upload-trigger, button.upload-trigger { border: 2px dashed var(--xk-border); border-radius: 8px; padding: 20px 28px; text-align: center; cursor: pointer; transition: all 0.3s; background: var(--xk-surface); color: var(--xk-text-2); font-size: 13px; }
.upload-trigger:hover, button.upload-trigger:hover { border-color: var(--xk-primary); background: #f8f9fa; color: var(--xk-primary-hover); }
.progress-bar { height: 8px; background: #e9ecef; border-radius: 4px; overflow: hidden; flex: 1; }
.progress-fill { height: 100%; background: linear-gradient(135deg, var(--xk-primary-hover), var(--xk-brand-deep)); width: 0%; transition: width 0.3s; }
.progress-text { font-size: 12px; color: var(--xk-text-2); }
</style>
<?php if ($error !== ''): ?>
    <div class="flash error"><?= $e($error) ?></div>
<?php endif; ?>
<div class="panel">
    <form method="post" id="videoForm" action="<?= $e($formUrl) ?>">
        <input type="hidden" name="_csrf" value="<?= $e(\App\Core\Csrf::token()) ?>">
        <input type="hidden" name="uploaded_video_path" id="uploaded_video_path" value="">
        <input type="hidden" name="uploaded_cover_path" id="uploaded_cover_path" value="">

        <div class="row" style="flex-direction:column;align-items:stretch"><label>课程标题 *</label>
            <input type="text" name="title" value="<?= $e($video['title'] ?? '') ?>" placeholder="请输入课程标题" required></div>
        <div class="row" style="flex-direction:column;align-items:stretch"><label>课程描述</label>
            <textarea name="description" placeholder="请输入课程描述"><?= $e($video['description'] ?? '') ?></textarea></div>

        <div class="row" style="flex-direction:column;align-items:stretch"><label>封面图片</label>
            <?php if (!empty($video['cover_image'])): ?>
                <img id="previewCover" src="<?= $e($video['cover_image']) ?>" alt="" style="max-height:120px;border-radius:4px">
            <?php else: ?>
                <img id="previewCover" src="" alt="" style="display:none;max-height:120px;border-radius:4px">
            <?php endif; ?>
            <input type="file" id="cover_image" accept="image/*" style="display:none">
            <div><button type="button" class="gray upload-trigger" onclick="document.getElementById('cover_image').click()"><i class="fa-solid fa-image"></i> 点击上传封面图片</button></div>
            <div class="row" id="coverProgress" style="display:none"><span id="coverProgressText">0%</span></div>
        </div>

        <div class="row" style="flex-direction:column;align-items:stretch"><label>视频上传 *</label>
            <?php if (!empty($video['video_path'])): ?>
                <video id="previewVideo" src="<?= $e($video['video_path']) ?>" controls style="max-width:420px"></video>
            <?php else: ?>
                <video id="previewVideo" src="" controls style="display:none;max-width:420px"></video>
            <?php endif; ?>
            <input type="file" id="video_file" accept="video/*" style="display:none">
            <div><button type="button" class="gray upload-trigger" onclick="document.getElementById('video_file').click()"><i class="fa-solid fa-film"></i> 点击上传视频文件</button></div>
            <div class="row" id="videoProgress" style="display:none"><span id="videoProgressText">0%</span></div>
            <label class="muted" style="font-size:12px">或输入视频链接：</label>
            <input type="text" name="video_path" id="video_path_input" value="<?= $e($video['video_path'] ?? '') ?>" placeholder="视频链接">
        </div>

        <div class="row"><label>视频时长（秒）</label>
            <input type="number" name="duration" value="<?= (int)($video['duration'] ?? 0) ?>" min="0" placeholder="上传视频后自动获取"></div>
        <div class="row"><label>排序</label>
            <input type="number" name="sort_order" value="<?= (int)($video['sort_order'] ?? 0) ?>" min="0"></div>
        <input type="hidden" name="status" value="1">
        <div class="row"><button type="submit">保存</button></div>
    </form>
</div>

<script src="/assets/portal/js/upload-helper.js?v=5"></script>
<script>
var videoUploadUrl = <?= json_encode($uploadUrl, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
var csrfMeta = document.querySelector('meta[name="csrf-token"]');
window.xkCsrfToken = <?= json_encode(\App\Core\Csrf::token()) ?>;

function uploadFile(file, progressBarText, callback) {
    var xhr = new XMLHttpRequest();
    var formData = new FormData();
    formData.append('file', file);
    xhr.upload.onprogress = function (e) {
        if (e.lengthComputable) {
            progressBarText.textContent = Math.round((e.loaded / e.total) * 100) + '%';
        }
    };
    xhr.onload = function () {
        var response = null;
        try { response = JSON.parse(xhr.responseText || '{}'); } catch (err) {
            callback({ success: false, message: '上传返回异常，请刷新后重试' }); return;
        }
        if (xhr.status === 200) { callback(response); }
        else { callback({ success: false, message: (response && response.message) ? response.message : ('上传失败(' + xhr.status + ')') }); }
    };
    xhr.onerror = function () { callback({ success: false, message: '网络错误' }); };
    xhr.open('POST', videoUploadUrl);
    if (window.xkCsrfToken) { xhr.setRequestHeader('X-CSRF-Token', window.xkCsrfToken); }
    xhr.send(formData);
}

// 封面：优先七牛直传（XkUpload.uploadImage），失败回退服务器中转
document.getElementById('cover_image').addEventListener('change', function (e) {
    var file = e.target.files[0];
    if (!file) return;
    var t = document.getElementById('coverProgressText');
    var wrap = document.getElementById('coverProgress');
    wrap.style.display = 'flex'; t.textContent = '0%'; t.style.color = '#666';
    var apply = function (result) {
        if (result.success) {
            document.getElementById('uploaded_cover_path').value = result.path;
            t.textContent = '上传完成！'; t.style.color = 'var(--xk-success)';
            var img = document.getElementById('previewCover');
            img.src = result.path; img.style.display = 'inline-block';
        } else { t.textContent = result.message || '上传失败'; t.style.color = '#e74a3b'; }
    };
    if (window.XkUpload) {
        XkUpload.uploadImage(file, 'news', function (loaded, total) {
            t.textContent = Math.min(99, Math.round(loaded * 100 / Math.max(1, total))) + '%';
        }).then(function (url) { apply({ success: true, path: url }); })
          .catch(function (err) {
              if (err && err.fallback) { uploadFile(file, t, apply); }
              else { t.textContent = (err && err.message) || '上传失败'; t.style.color = '#e74a3b'; }
          });
    } else { uploadFile(file, t, apply); }
});

// 视频：优先七牛直传（XkUpload.uploadMedia），失败回退服务器中转；成功后自动检测时长
document.getElementById('video_file').addEventListener('change', function (e) {
    var file = e.target.files[0];
    if (!file) return;
    var t = document.getElementById('videoProgressText');
    var wrap = document.getElementById('videoProgress');
    wrap.style.display = 'flex'; t.textContent = '0%'; t.style.color = '#666';
    var apply = function (result) {
        if (result.success) {
            document.getElementById('uploaded_video_path').value = result.path;
            document.getElementById('video_path_input').value = result.path;
            t.textContent = '上传完成！'; t.style.color = 'var(--xk-success)';
            var video = document.getElementById('previewVideo');
            video.src = result.path; video.style.display = 'block';
            video.onloadedmetadata = function () {
                var d = document.querySelector('input[name="duration"]');
                if (d) d.value = Math.round(video.duration);
            };
        } else { t.textContent = result.message || '上传失败'; t.style.color = '#e74a3b'; }
    };
    if (window.XkUpload) {
        XkUpload.uploadMedia(file, 'videos', function (loaded, total) {
            t.textContent = Math.min(99, Math.round(loaded * 100 / Math.max(1, total))) + '%';
        }).then(function (url) { apply({ success: true, path: url }); })
          .catch(function (err) {
              if (err && err.fallback) { uploadFile(file, t, apply); }
              else { t.textContent = (err && err.message) || '上传失败'; t.style.color = '#e74a3b'; }
          });
    } else { uploadFile(file, t, apply); }
});
</script>
<?php admin_layout_footer(); ?>
